<?php
require_once __DIR__ . '/../config/stripe_loader.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../models/Subscription.php';
require_once __DIR__ . '/../models/Payment.php';
require_once __DIR__ . '/../models/Statistic.php';
require_once __DIR__ . '/../models/Notification.php';

// Solo ejecutar en producción o si está configurado
if (getenv('APP_ENV') !== 'production') {
    http_response_code(404);
    exit;
}

$payload = @file_get_contents('php://input');
$sig_header = $_SERVER['HTTP_STRIPE_SIGNATURE'] ?? '';
$endpoint_secret = getenv('STRIPE_WEBHOOK_SECRET');

try {
    $event = \Stripe\Webhook::constructEvent(
        $payload, $sig_header, $endpoint_secret
    );
} catch(\UnexpectedValueException $e) {
    http_response_code(400); // Invalid payload
    exit();
} catch(\Stripe\Exception\SignatureVerificationException $e) {
    http_response_code(400); // Invalid signature
    exit();
}

// Handle the event
switch ($event->type) {
    case 'invoice.payment_succeeded':
        $invoice = $event->data->object;
        $subscriptionId = $invoice->subscription;
        $paymentIntentId = $invoice->payment_intent;
        
        // 1. Deduplicación: Verificar si ya procesamos este pago
        if (Payment::findByTransactionId($paymentIntentId)) {
            // Ya existe, ignoramos para evitar duplicados
            http_response_code(200);
            exit;
        }

        // 2. Buscar suscripción local
        $sub = Subscription::findByStripeId($subscriptionId);
        if ($sub) {
            $newEnd = date('Y-m-d H:i:s', $invoice->lines->data[0]->period->end);
            Subscription::updateEndDate($sub['id_suscripcion'], $newEnd);
            
            Subscription::updateStatus($sub['id_suscripcion'], 'activa');
            
            Payment::create(
                $sub['id_usuario'],
                $sub['id_suscripcion'],
                'Stripe',
                $paymentIntentId,
                $invoice->amount_paid / 100 // Stripe amounts are in cents
            );
            
            Statistic::log($sub['id_usuario'], 'pago', $sub['id_suscripcion']);

            $pdo = Database::getConnection();
            $stmtNotif = $pdo->prepare("INSERT INTO notificaciones (id_usuario, tipo, mensaje) VALUES (?, ?, ?)");
            $mensajeNotif = 'Se registró un pago de tu suscripción. Nueva fecha de fin: ' . $newEnd . '.';
            $stmtNotif->execute([$sub['id_usuario'], 'success', $mensajeNotif]);
            
            // Notify admin and coach with queue for asynchronous delivery
            try {
                $stmtInfo = $pdo->prepare("SELECT u.id_usuario, u.nombre, p.nombre AS plan_nombre
                                           FROM usuarios u 
                                           JOIN suscripciones s ON s.id_usuario = u.id_usuario
                                           JOIN planes p ON p.id_plan = s.id_plan
                                           WHERE s.id_suscripcion = ?");
                $stmtInfo->execute([$sub['id_suscripcion']]);
                $row = $stmtInfo->fetch(PDO::FETCH_ASSOC);
                if ($row) {
                    $payload = [
                        'user_id' => (int)$row['id_usuario'],
                        'user_name' => $row['nombre'] ?? ('Usuario #' . (int)$row['id_usuario']),
                        'plan_name' => $row['plan_nombre'] ?? 'Plan',
                        'date' => date('d/m/Y')
                    ];
                    Notification::enqueue([
                        'target_role' => 'admin',
                        'event_type' => 'plan_purchase',
                        'priority' => 'critical',
                        'payload' => $payload,
                        'channels' => ['in_app']
                    ]);
                    Notification::enqueue([
                        'target_role' => 'coach',
                        'event_type' => 'plan_purchase',
                        'priority' => 'critical',
                        'payload' => $payload,
                        'channels' => ['in_app']
                    ]);
                    Notification::processPending(10);
                }
            } catch (Throwable $e) {}
        }
        break;

    case 'invoice.payment_failed':
        // El pago falló (tarjeta rechazada, etc.)
        // No cancelamos inmediatamente, marcamos como past_due para dar gracia
        $invoice = $event->data->object;
        $subscriptionId = $invoice->subscription;
        $sub = Subscription::findByStripeId($subscriptionId);
        
        if ($sub) {
            Subscription::updateStatus($sub['id_suscripcion'], 'past_due');
            $pdo = Database::getConnection();
            $stmtNotif = $pdo->prepare("INSERT INTO notificaciones (id_usuario, tipo, mensaje) VALUES (?, ?, ?)");
            $mensajeNotif = 'No se pudo cobrar tu suscripción. Revisa tu método de pago.';
            $stmtNotif->execute([$sub['id_usuario'], 'warning', $mensajeNotif]);
        }
        break;

    case 'customer.subscription.deleted':
        // Cancelación definitiva (manual o por impago tras reintentos)
        $subscription = $event->data->object;
        $sub = Subscription::findByStripeId($subscription->id);
        
        if ($sub) {
            Subscription::updateStatus($sub['id_suscripcion'], 'cancelada');
            $pdo = Database::getConnection();
            $stmtNotif = $pdo->prepare("INSERT INTO notificaciones (id_usuario, tipo, mensaje) VALUES (?, ?, ?)");
            $mensajeNotif = 'Tu suscripción ha sido cancelada.';
            $stmtNotif->execute([$sub['id_usuario'], 'info', $mensajeNotif]);
        }
        break;

    case 'customer.subscription.updated':
        // Detectar si se programó cancelación al final del periodo
        $subscription = $event->data->object;
        $sub = Subscription::findByStripeId($subscription->id);
        
        if ($sub && $subscription->cancel_at_period_end) {
            $currentPeriodEnd = date('Y-m-d H:i:s', $subscription->current_period_end);
            Subscription::updateEndDate($sub['id_suscripcion'], $currentPeriodEnd);

            $pdo = Database::getConnection();
            $stmtNotif = $pdo->prepare("INSERT INTO notificaciones (id_usuario, tipo, mensaje) VALUES (?, ?, ?)");
            $mensajeNotif = 'Tu suscripción se cancelará al final del período actual.';
            $stmtNotif->execute([$sub['id_usuario'], 'info', $mensajeNotif]);
        }
        break;
        
    default:
        // Unexpected event type
}

http_response_code(200);
