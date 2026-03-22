<?php
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../models/Notification.php';

header('Content-Type: application/json; charset=utf-8');

try {
    $user = App::authenticateAndRequireAccess();
    $pdo = Database::getConnection();
    Notification::ensureSchema($pdo);
    $method = $_SERVER['REQUEST_METHOD'];
    if ($method === 'GET') {
        $stmt = $pdo->prepare("SELECT mute_info, channels, locale FROM notification_prefs WHERE user_id = ?");
        $stmt->execute([$user['id_usuario']]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$row) {
            $row = ['mute_info' => 0, 'channels' => json_encode(['in_app']), 'locale' => 'es'];
        }
        App::success([
            'mute_info' => (int)$row['mute_info'],
            'channels' => json_decode($row['channels'], true) ?: ['in_app'],
            'locale' => $row['locale']
        ]);
    } elseif ($method === 'POST') {
        require_csrf_ajax();
        $input = raw_json();
        if (!is_array($input)) $input = [];
        $mute = isset($input['mute_info']) ? (int)!!$input['mute_info'] : 0;
        $channels = isset($input['channels']) && is_array($input['channels']) ? array_values($input['channels']) : ['in_app'];
        $locale = isset($input['locale']) ? (string)$input['locale'] : 'es';
        $stmt = $pdo->prepare("
            INSERT INTO notification_prefs (user_id, mute_info, channels, locale)
            VALUES (?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE mute_info = VALUES(mute_info), channels = VALUES(channels), locale = VALUES(locale)
        ");
        $stmt->execute([$user['id_usuario'], $mute, json_encode($channels, JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES), $locale]);
        App::success();
    } else {
        App::error('Método no permitido', 405);
    }
} catch (Exception $e) {
    App::error($e->getMessage(), 500);
}
