<?php
require_once __DIR__ . '/../controllers/RoutineController.php';

// Simple Router
$method = $_SERVER['REQUEST_METHOD'];
$action = $_GET['action'] ?? 'index';

if ($action === 'search_users') {
    RoutineController::searchUsers();
    exit;
}

if ($action === 'toggle_exercise') {
    RoutineController::toggleExercise();
    exit;
}

if ($action === 'complete_exercises') {
    RoutineController::markCompleted();
    exit;
}
if ($action === 'update_metrics') {
    RoutineController::updateMetrics();
    exit;
}
if ($action === 'user_update') {
    RoutineController::userUpdate();
    exit;
}
if ($action === 'unassign') {
    RoutineController::unassign();
    exit;
}

switch ($method) {
    case 'GET':
        RoutineController::index();
        break;
    case 'POST':
        if ($action === 'delete') {
            RoutineController::destroy();
        } elseif ($action === 'bulk_delete') {
            RoutineController::bulkDestroy();
        } else {
            RoutineController::store();
        }
        break;
    case 'PUT':
        RoutineController::update();
        break;
    case 'DELETE':
        RoutineController::destroy();
        break;
    default:
        RoutineController::index();
        break;
}
