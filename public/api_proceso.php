<?php
require_once __DIR__ . '/../controllers/ProgressController.php';

$method = $_SERVER['REQUEST_METHOD'];
$action = $_GET['action'] ?? '';

switch ($method) {
    case 'GET':
        if ($action === 'peso') {
            ProgressController::getWeight();
        } elseif ($action === 'fotos') {
            ProgressController::getPhotos();
        }
        break;
    case 'POST':
        if ($action === 'peso') {
            ProgressController::addWeight();
        } elseif ($action === 'fotos') {
            ProgressController::uploadPhotos();
        }
        break;
    case 'DELETE':
        if ($action === 'fotos') {
            ProgressController::deletePhotos();
        } elseif ($action === 'peso') {
            ProgressController::deleteWeight();
        }
        break;
}
