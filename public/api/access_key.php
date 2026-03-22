<?php
declare(strict_types=1);
require_once __DIR__ . '/../../config/app.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../models/User.php';

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$user = App::authenticate();
App::ensureAccessControls();

if ($method === 'GET') {
    $status = $user['access_key_status'] ?? 'pending';
    App::success(['access_key_status' => $status, 'user_status' => $user['user_status'] ?? null]);
}

if ($method === 'POST') {
    App::error('Acción bloqueada. Solo un administrador puede otorgar acceso.', 403, ['admin_required' => true]);
}
