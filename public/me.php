<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../config/database.php';

try {
    $pdo = db();
    $user = App::authenticate();
    $userId = (int)($user['id_usuario'] ?? 0);
    
    // Check if admin/coach wants to view another user
    if (!empty($_GET['view_user_id'])) {
        // First verify requester is admin/coach
        $stmtMe = $pdo->prepare("SELECT rol FROM usuarios WHERE id_usuario = ?");
        $stmtMe->execute([$userId]);
        $me = $stmtMe->fetch();
        
        if ($me && ($me['rol'] === 'admin' || $me['rol'] === 'coach')) {
            $userId = $_GET['view_user_id'];
        }
    }

    // Get User Info
    $stmt = $pdo->prepare("SELECT id_usuario, nombre, email, fecha_creacion, rol, estado, access_key_status, access_key_code, user_status FROM usuarios WHERE id_usuario = ?");
    $stmt->execute([$userId]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$user) {
        json(['authenticated' => false], 401);
        exit;
    }

    // Ensure role is in session if needed later
    $_SESSION['user_role'] = $user['rol'] ?? 'user';

    // Get Active Subscription
    $stmtSub = $pdo->prepare("
        SELECT s.*, p.nombre as plan_nombre, p.precio 
        FROM suscripciones s 
        JOIN planes p ON s.id_plan = p.id_plan 
        WHERE s.id_usuario = ? AND s.estado = 'activa' 
        AND s.fecha_fin > NOW()
        ORDER BY s.id_suscripcion DESC 
        LIMIT 1
    ");
    try {
        $stmtSub->execute([$userId]);
        $sub = $stmtSub->fetch(PDO::FETCH_ASSOC);
    } catch (Throwable $e) {
        $sub = null;
    }

    $stmtRoutine = $pdo->prepare("
        SELECT nombre, fecha_creacion 
        FROM rutinas 
        WHERE id_usuario = ? 
        ORDER BY fecha_creacion DESC 
        LIMIT 1
    ");
    try {
        $stmtRoutine->execute([$userId]);
        $lastRoutine = $stmtRoutine->fetch(PDO::FETCH_ASSOC);
    } catch (Throwable $e) {
        $lastRoutine = null;
    }

    $stmtWeight = $pdo->prepare("
        SELECT peso, unidad, fecha 
        FROM peso_logs 
        WHERE id_usuario = ? 
        ORDER BY fecha DESC 
        LIMIT 1
    ");
    try {
        $stmtWeight->execute([$userId]);
        $lastWeight = $stmtWeight->fetch(PDO::FETCH_ASSOC);
    } catch (Throwable $e) {
        $lastWeight = null;
    }

    $stmtLog = $pdo->prepare("
        SELECT titulo, fecha 
        FROM bitacora_logs 
        WHERE id_usuario = ? 
        ORDER BY fecha DESC 
        LIMIT 1
    ");
    try {
        $stmtLog->execute([$userId]);
        $lastLog = $stmtLog->fetch(PDO::FETCH_ASSOC);
    } catch (Throwable $e) {
        $lastLog = null;
    }

    $hasSub = $sub ? true : false;
    $akStatus = strtolower((string)($user['access_key_status'] ?? 'pending'));
    $uStatus = strtolower((string)($user['user_status'] ?? ''));
    $roleUpper = strtoupper((string)($user['rol'] ?? 'user'));
    $accessGranted = ($roleUpper === 'ADMIN' || $roleUpper === 'COACH') || $hasSub || ($akStatus === 'active') || ($uStatus === 'active');
    $secure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (!empty($_SERVER['HTTP_X_FORWARDED_PROTO']) && strtolower($_SERVER['HTTP_X_FORWARDED_PROTO']) === 'https');
    setcookie('XSRF-TOKEN', csrf_token(), 0, '/', '', $secure, false);
    $requiresAccess = ($roleUpper === 'USER') && (!$accessGranted);
    // Reflect account state on login for regular users
    if ($roleUpper === 'USER') {
        try {
            if ($accessGranted) {
                $upd = $pdo->prepare("UPDATE usuarios SET user_status='active' WHERE id_usuario=? AND user_status <> 'active'");
                $upd->execute([$userId]);
            } else {
                $upd = $pdo->prepare("UPDATE usuarios SET user_status='pending_access' WHERE id_usuario=? AND user_status <> 'pending_access'");
                $upd->execute([$userId]);
            }
        } catch (Throwable $e) {
            // ignore
        }
    }
    json([
        'authenticated' => true,
        'csrf' => csrf_token(),
        'user' => [
            'id' => $user['id_usuario'],
            'name' => $user['nombre'],
            'email' => $user['email'],
            'role' => $user['rol'],
            'status' => $user['estado'],
            'access_key_status' => $user['access_key_status'] ?? 'pending',
            'access_key_code' => $user['access_key_code'] ?? null,
            'user_status' => $user['user_status'] ?? null,
            'joined_at' => $user['fecha_creacion'],
            'initials' => strtoupper(substr($user['nombre'], 0, 2))
        ],
        'access_key_status' => $user['access_key_status'] ?? 'pending',
        'access_granted' => $accessGranted,
        'requires_access' => $requiresAccess,
        'subscription' => $sub ? [
            'active' => true,
            'plan' => $sub['plan_nombre'],
            'price' => $sub['precio'],
            'ends_at' => $sub['fecha_fin']
        ] : [
            'active' => false
        ],
        'activity' => [
            'last_routine' => $lastRoutine ? [
                'name' => $lastRoutine['nombre'],
                'date' => $lastRoutine['fecha_creacion']
            ] : null,
            'last_weight' => $lastWeight ? [
                'value' => $lastWeight['peso'],
                'unit' => $lastWeight['unidad'],
                'date' => $lastWeight['fecha']
            ] : null,
            'last_log' => $lastLog ? [
                'title' => $lastLog['titulo'],
                'date' => $lastLog['fecha']
            ] : null
        ]
    ]);

} catch (Exception $e) {
    json(['error' => 'Server error'], 500);
}
