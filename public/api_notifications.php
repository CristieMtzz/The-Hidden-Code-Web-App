<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/app.php';

header('Content-Type: application/json');

try {
    $user = App::authenticateAndRequireAccess();
    $pdo = Database::getConnection();

    $action = $_GET['action'] ?? 'get';

    if ($action === 'get') {
        $history = isset($_GET['history']) && $_GET['history'] === '1';
        $limit = isset($_GET['limit']) ? max(1, min(500, (int)$_GET['limit'])) : 100;
        if ($history) {
            $days = isset($_GET['days']) ? max(1, min(30, (int)$_GET['days'])) : 7;
            // Cleanup retention for this user (older than $days)
            $del = $pdo->prepare("DELETE FROM notificaciones WHERE id_usuario = ? AND fecha_creacion < DATE_SUB(NOW(), INTERVAL ? DAY)");
            $del->execute([$user['id_usuario'], $days]);
            // Fetch last $days days
            $stmt = $pdo->prepare("SELECT * FROM notificaciones WHERE id_usuario = ? AND fecha_creacion >= DATE_SUB(NOW(), INTERVAL ? DAY) ORDER BY fecha_creacion DESC LIMIT $limit");
            $stmt->execute([$user['id_usuario'], $days]);
            $notifs = $stmt->fetchAll(PDO::FETCH_ASSOC);
        } else {
            $stmt = $pdo->prepare("SELECT * FROM notificaciones WHERE id_usuario = ? AND leido = 0 ORDER BY fecha_creacion DESC");
            $stmt->execute([$user['id_usuario']]);
            $notifs = $stmt->fetchAll(PDO::FETCH_ASSOC);
        }
        App::success($notifs);

    } elseif ($action === 'mark_read') {
        $id = $_GET['id'] ?? null;
        if ($id) {
            $stmt = $pdo->prepare("UPDATE notificaciones SET leido = 1 WHERE id_notificacion = ? AND id_usuario = ?");
            $stmt->execute([$id, $user['id_usuario']]);
        } else {
            $stmt = $pdo->prepare("UPDATE notificaciones SET leido = 1 WHERE id_usuario = ?");
            $stmt->execute([$user['id_usuario']]);
        }
        App::success();
    } elseif ($action === 'prefs') {
        require_once __DIR__ . '/../models/Notification.php';
        Notification::ensureSchema($pdo);
        if ($_SERVER['REQUEST_METHOD'] === 'GET') {
            $st = $pdo->prepare("SELECT mute_info, channels, locale FROM notification_prefs WHERE user_id = ?");
            $st->execute([$user['id_usuario']]);
            $row = $st->fetch(PDO::FETCH_ASSOC);
            if (!$row) $row = ['mute_info'=>0,'channels'=>json_encode(['in_app']),'locale'=>'es'];
            App::success([
                'mute_info' => (int)$row['mute_info'],
                'channels' => json_decode($row['channels'], true) ?: ['in_app'],
                'locale' => $row['locale']
            ]);
        } else {
            require_csrf_ajax();
            $input = raw_json();
            if (!is_array($input)) $input = [];
            $mute = isset($input['mute_info']) ? (int)!!$input['mute_info'] : 0;
            $channels = isset($input['channels']) && is_array($input['channels']) ? array_values($input['channels']) : ['in_app'];
            $locale = isset($input['locale']) ? (string)$input['locale'] : 'es';
            $st = $pdo->prepare("
                INSERT INTO notification_prefs (user_id, mute_info, channels, locale)
                VALUES (?, ?, ?, ?)
                ON DUPLICATE KEY UPDATE mute_info = VALUES(mute_info), channels = VALUES(channels), locale = VALUES(locale)
            ");
            $st->execute([$user['id_usuario'], $mute, json_encode($channels, JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES), $locale]);
            App::success();
        }
    } elseif ($action === 'clear') {
        $stmt = $pdo->prepare("DELETE FROM notificaciones WHERE id_usuario = ?");
        $stmt->execute([$user['id_usuario']]);
        App::success();
    } elseif ($action === 'delete') {
        $id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
        if ($id > 0) {
            $stmt = $pdo->prepare("DELETE FROM notificaciones WHERE id_notificacion = ? AND id_usuario = ?");
            $stmt->execute([$id, $user['id_usuario']]);
        }
        App::success();
    }
} catch (Exception $e) {
    App::error($e->getMessage(), 401);
}
