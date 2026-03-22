<?php
require_once __DIR__ . '/../models/Subscription.php';
require_once __DIR__ . '/../models/Plan.php';
require_once __DIR__ . '/../models/Payment.php';
require_once __DIR__ . '/../models/Statistic.php';
require_once __DIR__ . '/../models/User.php';
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../models/Notification.php';
require_once __DIR__ . '/../config/stripe_loader.php';

class PaymentController {
    public static function process() {
        $user = App::authenticate(); 
        
        require_csrf_ajax();
        $input = raw_json();
        if (!isset($input['plan_id']) || !isset($input['provider'])) {
            App::error('Datos incompletos', 400);
            return;
        }

        $planId = $input['plan_id'];
        $provider = $input['provider']; 
        // En producción usamos payment_method_id, en simulación transaction_id opcional
        $paymentMethodId = $input['payment_method_id'] ?? null; 
        $transactionId = $input['transaction_id'] ?? null;
        $flow = $input['flow'] ?? 'process'; // 'init' para preparar suscripción (Payment Element), 'finalize' para completar tras confirmación cliente
        
        try {
            $pdo = Database::getConnection();
            
            $activeSub = Subscription::getActiveByUserId($user['id_usuario']);
            if ($activeSub) {
                App::error('Ya tienes una suscripción activa. Cancélala antes de contratar otra.', 409);
                return;
            }

            $pdo->beginTransaction();

            $plan = Plan::getById($planId);
            if (!$plan || !$plan['activo']) {
                throw new Exception('Plan no encontrado o inactivo');
            }

            $isProduction = getenv('APP_ENV') === 'production';

            if ($isProduction) {
                \Stripe\Stripe::setApiKey(getenv('STRIPE_SECRET_KEY'));
                $customerId = $user['stripe_customer_id'];
                if (!$customerId) {
                    $customer = \Stripe\Customer::create([
                        'email' => $user['email'],
                        'name' => $user['nombre'],
                        'metadata' => ['user_id' => $user['id_usuario']]
                    ]);
                    $customerId = $customer->id;
                    User::updateStripeId((int)$user['id_usuario'], $customerId);
                }
                $priceId = $plan['stripe_price_id'] ?? self::getFallbackPriceId($plan['nombre']);
                $planSlug = $input['plan_slug'] ?? (($plan['nombre'] === 'CÓDIGO MAESTRO') ? 'maestro' : 'avanzado');
                $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
                $returnUrl = 'https://' . $host . '/public/pages/user/confirmar.html?plan=' . urlencode($planSlug) . '&session_id={CHECKOUT_SESSION_ID}';
                
                if ($flow === 'checkout_init') {
                    $session = \Stripe\Checkout\Session::create([
                        'ui_mode' => 'embedded',
                        'mode' => 'subscription',
                        'line_items' => [
                            ['price' => $priceId, 'quantity' => 1]
                        ],
                        'customer' => $customerId,
                        'return_url' => $returnUrl
                    ]);
                    $pdo->commit();
                    App::success(['client_secret' => $session->client_secret, 'session_id' => $session->id], 'Checkout preparado');
                    return;
                }
                
                if ($flow === 'init') {
                    // Payment Element flow: suscripción incompleta, cliente confirma PI en frontend
                    $subscription = \Stripe\Subscription::create([
                        'customer' => $customerId,
                        'items' => [['price' => $priceId]],
                        'payment_behavior' => 'default_incomplete',
                        'payment_settings' => ['save_default_payment_method' => 'on_subscription'],
                        'expand' => ['latest_invoice.payment_intent'],
                    ]);
                    $pi = $subscription->latest_invoice->payment_intent;
                    $stripeSubId = $subscription->id;
                    $clientSecret = $pi->client_secret;
                    $pdo->commit();
                    App::success(['client_secret' => $clientSecret, 'stripe_subscription_id' => $stripeSubId], 'Intento de pago preparado');
                    return;
                }
                
                if ($flow === 'finalize') {
                    // Confirmación hecha en frontend. Verificar estado y persistir en BD.
                    if (!isset($input['stripe_subscription_id'])) {
                        throw new Exception('Falta stripe_subscription_id para finalizar');
                    }
                    $stripeSubId = $input['stripe_subscription_id'];
                    $subscription = \Stripe\Subscription::retrieve($stripeSubId, ['expand' => ['latest_invoice.payment_intent']]);
                    $invoice = $subscription->latest_invoice;
                    $paymentIntent = $invoice->payment_intent;
                    if ($paymentIntent->status !== 'succeeded') {
                        throw new Exception('Pago no confirmado: ' . $paymentIntent->status);
                    }
                    $transactionId = $paymentIntent->id;
                    // Persistir suscripción y pago
                    $startDate = date('Y-m-d H:i:s');
                    $endDate = date('Y-m-d H:i:s', strtotime("+" . $plan['duracion_dias'] . " days"));
                    $subId = Subscription::create($user['id_usuario'], $planId, $startDate, $endDate);
                    $stmt = $pdo->prepare("UPDATE suscripciones SET stripe_subscription_id = ? WHERE id_suscripcion = ?");
                    $stmt->execute([$stripeSubId, $subId]);
                    Payment::create($user['id_usuario'], $subId, $provider, $transactionId ?? 'txn_unknown', $plan['precio']);
                    Statistic::log($user['id_usuario'], 'suscripcion', $subId);
                    Statistic::log($user['id_usuario'], 'pago', $subId);
                    $stmtNotif = $pdo->prepare("INSERT INTO notificaciones (id_usuario, tipo, mensaje) VALUES (?, ?, ?)");
                    $mensajeNotif = 'Tu suscripción al plan ' . $plan['nombre'] . ' está activa hasta ' . $endDate . '.';
                    $stmtNotif->execute([$user['id_usuario'], 'success', $mensajeNotif]);
                    $pdo->commit();
                    App::success(['mode' => 'production'], 'Suscripción activada exitosamente.');
                    return;
                }

                if ($flow === 'checkout_finalize') {
                    if (!isset($input['session_id'])) {
                        throw new Exception('Falta session_id');
                    }
                    $session = \Stripe\Checkout\Session::retrieve($input['session_id'], ['expand' => ['subscription.latest_invoice.payment_intent']]);
                    $subscriptionObj = $session->subscription;
                    $stripeSubId = is_string($subscriptionObj) ? $subscriptionObj : $subscriptionObj->id;
                    if (!is_string($subscriptionObj)) {
                        $invoice = $subscriptionObj->latest_invoice;
                        $paymentIntent = $invoice->payment_intent;
                        $transactionId = $paymentIntent->id ?? null;
                        $amount = ($paymentIntent->amount ?? 0) / 100;
                        $endTs = $subscriptionObj->current_period_end ?? time();
                        $startTs = $subscriptionObj->current_period_start ?? time();
                    } else {
                        $sub = \Stripe\Subscription::retrieve($stripeSubId, ['expand' => ['latest_invoice.payment_intent']]);
                        $invoice = $sub->latest_invoice;
                        $paymentIntent = $invoice->payment_intent;
                        $transactionId = $paymentIntent->id ?? null;
                        $amount = ($paymentIntent->amount ?? 0) / 100;
                        $endTs = $sub->current_period_end ?? time();
                        $startTs = $sub->current_period_start ?? time();
                    }
                    $startDate = date('Y-m-d H:i:s', $startTs);
                    $endDate = date('Y-m-d H:i:s', $endTs);
                    $subId = Subscription::create($user['id_usuario'], $planId, $startDate, $endDate);
                    $stmt = $pdo->prepare("UPDATE suscripciones SET stripe_subscription_id = ? WHERE id_suscripcion = ?");
                    $stmt->execute([$stripeSubId, $subId]);
                    if ($transactionId) {
                        Payment::create($user['id_usuario'], $subId, 'Stripe', $transactionId, $amount);
                    }
                    Statistic::log($user['id_usuario'], 'suscripcion', $subId);
                    Statistic::log($user['id_usuario'], 'pago', $subId);
                    $stmtNotif = $pdo->prepare("INSERT INTO notificaciones (id_usuario, tipo, mensaje) VALUES (?, ?, ?)");
                    $mensajeNotif = 'Tu suscripción al plan ' . $plan['nombre'] . ' está activa hasta ' . $endDate . '.';
                    $stmtNotif->execute([$user['id_usuario'], 'success', $mensajeNotif]);
                    $pdo->commit();
                    App::success(['stripe_subscription_id' => $stripeSubId], 'Suscripción activada exitosamente.');
                    return;
                }
                
                // Flujo anterior: requiere payment_method_id y que el PI sea succeeded en la creación
                if (!$paymentMethodId) throw new Exception('Falta el payment_method_id');
                $paymentMethod = \Stripe\PaymentMethod::retrieve($paymentMethodId);
                $paymentMethod->attach(['customer' => $customerId]);
                \Stripe\Customer::update($customerId, [
                    'invoice_settings' => ['default_payment_method' => $paymentMethodId]
                ]);
                $subscription = \Stripe\Subscription::create([
                    'customer' => $customerId,
                    'items' => [['price' => $priceId]],
                    'expand' => ['latest_invoice.payment_intent'],
                ]);
                $invoice = $subscription->latest_invoice;
                $paymentIntent = $invoice->payment_intent;
                if ($paymentIntent->status === 'succeeded') {
                    $transactionId = $paymentIntent->id;
                    $stripeSubId = $subscription->id;
                } else {
                    // Devuelve client_secret para que el frontend confirme con SCA
                    $clientSecret = $paymentIntent->client_secret;
                    $pdo->commit();
                    App::error('El pago requiere autenticación adicional', 402, ['client_secret' => $clientSecret, 'stripe_subscription_id' => $subscription->id]);
                    return;
                }
            } else {
                // Simulación (entorno de pruebas local sin SDK)
                if ($flow === 'init') {
                    $stripeSubId = 'sub_sim_' . uniqid();
                    $clientSecret = 'pi_sim_secret_' . uniqid();
                    $pdo->commit();
                    App::success(['client_secret' => $clientSecret, 'stripe_subscription_id' => $stripeSubId, 'mode' => 'simulation'], 'Intento simulado preparado');
                    return;
                }
                if (empty($transactionId) && empty($paymentMethodId)) {
                    $transactionId = 'txn_sim_' . uniqid();
                }
                $stripeSubId = 'sub_sim_' . uniqid();
                usleep(200000); 
            }

            $startDate = date('Y-m-d H:i:s');
            $endDate = date('Y-m-d H:i:s', strtotime("+" . $plan['duracion_dias'] . " days"));

            $subId = Subscription::create($user['id_usuario'], $planId, $startDate, $endDate);
            
            if (isset($stripeSubId)) {
                $stmt = $pdo->prepare("UPDATE suscripciones SET stripe_subscription_id = ? WHERE id_suscripcion = ?");
                $stmt->execute([$stripeSubId, $subId]);
            }
            
            Payment::create($user['id_usuario'], $subId, $provider, $transactionId ?? 'txn_unknown', $plan['precio']);

            Statistic::log($user['id_usuario'], 'suscripcion', $subId);
            Statistic::log($user['id_usuario'], 'pago', $subId);

            $stmtNotif = $pdo->prepare("INSERT INTO notificaciones (id_usuario, tipo, mensaje) VALUES (?, ?, ?)");
            $mensajeNotif = 'Tu suscripción al plan ' . $plan['nombre'] . ' está activa hasta ' . $endDate . '.';
            $stmtNotif->execute([$user['id_usuario'], 'success', $mensajeNotif]);
            // Encolar para coach y admin
            Notification::enqueue([
                'target_role' => 'coach',
                'event_type' => 'plan_purchase',
                'priority' => 'critical',
                'payload' => [
                    'user_id' => (int)$user['id_usuario'],
                    'user_name' => $user['nombre'] ?? ('Usuario #' . (int)$user['id_usuario']),
                    'plan_name' => $plan['nombre'],
                    'date' => date('d/m/Y')
                ],
                'channels' => ['in_app']
            ]);
            Notification::enqueue([
                'target_role' => 'admin',
                'event_type' => 'plan_purchase',
                'priority' => 'critical',
                'payload' => [
                    'user_id' => (int)$user['id_usuario'],
                    'user_name' => $user['nombre'] ?? ('Usuario #' . (int)$user['id_usuario']),
                    'plan_name' => $plan['nombre'],
                    'date' => date('d/m/Y')
                ],
                'channels' => ['in_app']
            ]);
            Notification::processPending(10);
            Notification::enqueue([
                'target_role' => 'coach',
                'event_type' => 'plan_purchase',
                'priority' => 'critical',
                'payload' => [
                    'user_id' => (int)$user['id_usuario'],
                    'user_name' => $user['nombre'] ?? ('Usuario #' . (int)$user['id_usuario']),
                    'plan_name' => $plan['nombre'],
                    'date' => date('d/m/Y')
                ],
                'channels' => ['in_app']
            ]);
            Notification::enqueue([
                'target_role' => 'admin',
                'event_type' => 'plan_purchase',
                'priority' => 'critical',
                'payload' => [
                    'user_id' => (int)$user['id_usuario'],
                    'user_name' => $user['nombre'] ?? ('Usuario #' . (int)$user['id_usuario']),
                    'plan_name' => $plan['nombre'],
                    'date' => date('d/m/Y')
                ],
                'channels' => ['in_app']
            ]);
            Notification::processPending(10);

            $pdo->commit();
            
            App::success(
                ['mode' => $isProduction ? 'production' : 'simulation'],
                'Suscripción activada exitosamente.'
            );

        } catch (Exception $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log("Payment Error: " . $e->getMessage());
            $isProduction = getenv('APP_ENV') === 'production';
            $message = 'No pudimos completar el pago. Revisa tu método de pago o inténtalo de nuevo en unos minutos.';
            $data = null;
            if (!$isProduction) {
                $data = ['details' => $e->getMessage()];
            }
            App::error($message, 500, $data);
        }
    }

    private static function getFallbackPriceId($planName) {
        // Fallback hardcodeado para pruebas si no está en BD
        // En producción DEBE estar en la tabla planes
        $map = [
            'CÓDIGO AVANZADO' => 'price_1Q...',
            'CÓDIGO MAESTRO' => 'price_1Q...'
        ];
        return $map[$planName] ?? 'price_unknown';
    }
}
