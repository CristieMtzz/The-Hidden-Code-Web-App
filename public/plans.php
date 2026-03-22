<?php
require_once __DIR__ . '/../controllers/PlanController.php';
header('Content-Type: application/json');
PlanController::index();
