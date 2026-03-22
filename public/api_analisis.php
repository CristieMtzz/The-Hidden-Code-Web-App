<?php
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../models/Analysis.php';

$user = App::authenticateAndRequireAccess();
$userId = $user['id_usuario'];

// Allow admin/coach to view others
if (isset($_GET['user_id']) && ($user['rol'] === 'admin' || $user['rol'] === 'coach')) {
    $userId = (int)$_GET['user_id'];
}

$method = $_SERVER['REQUEST_METHOD'];
$action = $_GET['action'] ?? 'get';

try {
    if ($method === 'GET') {
        $stats = Analysis::getStats($userId);
        App::success($stats);
    } 
    elseif ($method === 'POST') {
        require_csrf_ajax();
        $input = raw_json();
        
        if ($action === 'tracking') {
            $date = $input['fecha'] ?? date('Y-m-d');
            $rpe = (int)($input['rpe'] ?? 0);
            $volume = (float)($input['volumen'] ?? 0);
            
            if (Analysis::addTracking($userId, $date, $rpe, $volume)) {
                App::success();
            } else {
                App::error('Error saving tracking', 500);
            }
        } 
        elseif ($action === 'pr') {
            $exercise = $input['ejercicio'] ?? '';
            $weight = (float)($input['peso'] ?? 0);
            $date = $input['fecha'] ?? date('Y-m-d');
            
            if (empty($exercise) || $weight <= 0) {
                App::error('Invalid data', 400);
            }
            
            if (Analysis::addPR($userId, $exercise, $weight, $date)) {
                App::success();
            } else {
                App::error('Error saving PR', 500);
            }
        }
    }
    elseif ($method === 'DELETE') {
        require_csrf_ajax();
        $input = raw_json();
        if ($action === 'pr' && isset($input['id_pr'])) {
            if (Analysis::deletePR($userId, (int)$input['id_pr'])) {
                App::success();
            } else {
                App::error('Error deleting PR', 500);
            }
        }
    }
} catch (Exception $e) {
    App::error($e->getMessage(), 500);
}
