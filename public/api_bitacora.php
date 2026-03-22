<?php
require_once __DIR__ . '/../controllers/BitacoraController.php';

$method = $_SERVER['REQUEST_METHOD'];
$action = $_GET['action'] ?? 'index';

switch ($method) {
    case 'GET':
        if (isset($_GET['id']) && $action === 'delete') {
            BitacoraController::index(); // Fallback if someone tries delete via GET without proper setup, but let's stick to standard
        } else {
            BitacoraController::index();
        }
        break;
    case 'POST':
        if ($action === 'note') {
            BitacoraController::saveNote();
        } elseif ($action === 'bulk_delete') {
            BitacoraController::bulkDestroy();
        } else {
            BitacoraController::store();
        }
        break;
    case 'PUT':
        BitacoraController::update();
        break;
    case 'DELETE':
        BitacoraController::destroy();
        break;
    default:
        BitacoraController::index();
        break;
}
