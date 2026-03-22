<?php
require_once __DIR__ . '/../controllers/PaymentController.php';
header('Content-Type: application/json');
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    PaymentController::process();
}
