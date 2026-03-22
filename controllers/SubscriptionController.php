<?php
require_once __DIR__ . '/../models/Subscription.php';
require_once __DIR__ . '/../models/Plan.php';
require_once __DIR__ . '/../models/Payment.php';
require_once __DIR__ . '/../models/Statistic.php';
require_once __DIR__ . '/../config/app.php';

class SubscriptionController {
    public static function getUserSubscriptions($userId) {
        try {
            $subs = Subscription::getByUserId($userId);
            App::success($subs);
        } catch (Exception $e) {
            App::error('Error al obtener suscripciones', 500);
        }
    }
}
