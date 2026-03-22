<?php
require_once __DIR__ . '/../controllers/SubscriptionController.php';
require_once __DIR__ . '/../config/app.php';

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $user = App::authenticate();
    SubscriptionController::getUserSubscriptions($user['id_usuario']);
}
