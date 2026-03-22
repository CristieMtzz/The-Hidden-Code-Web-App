<?php
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../models/Exercise.php';

$method = $_SERVER['REQUEST_METHOD'];
$action = $_POST['action'] ?? ($_GET['action'] ?? '');

if ($method === 'GET') {
    $list = Exercise::getAll();
    App::success($list);
}

if ($method === 'POST') {
    $user = App::authenticate();
    require_csrf_ajax();
    $input = raw_json();
    if ($action === 'saveTechnique' || $action === 'save_exercise') {
        if (!in_array($user['rol'], ['admin', 'coach'], true)) {
            App::error('No autorizado', 403);
        }
        $nombre = trim((string)($input['nombre'] ?? ''));
        $slug = trim((string)($input['slug'] ?? ($input['ejercicio'] ?? '')));
        $youtubeRaw = trim((string)($input['youtube_raw'] ?? ($input['youtube'] ?? ($input['youtube_id'] ?? ''))));
        $youtube = $youtubeRaw; // Default to raw input
        $videoTipo = 'video';
        if ($youtubeRaw !== '') {
            if (preg_match('/youtube\\.com\\/shorts\\/([A-Za-z0-9_-]{6,})/i', $youtubeRaw, $m)) {
                $youtube = $m[1];
                $videoTipo = 'short';
            } elseif (preg_match('/(?:youtube\\.com\\/watch\\?v=|youtu\\.be\\/|youtube\\.com\\/live\\/)([A-Za-z0-9_-]{6,})/i', $youtubeRaw, $m2)) {
                $youtube = $m2[1];
            } elseif (preg_match('/^[A-Za-z0-9_-]{6,}$/', $youtubeRaw)) {
                $youtube = $youtubeRaw;
            }
        }
        $descripcion = isset($input['descripcion']) ? trim((string)$input['descripcion']) : null;
        $puntos = isset($input['puntos_clave']) ? trim((string)$input['puntos_clave']) : null;
        $errores = isset($input['errores_comunes']) ? trim((string)$input['errores_comunes']) : null;
        if ($nombre === '' || $slug === '' || $youtube === '') {
            App::error('Campos obligatorios vacíos', 400);
        }
        $ok = Exercise::upsert($slug, $nombre, $youtube, $descripcion, $puntos, $errores, $videoTipo);
        if ($ok) {
            App::success();
        }
        $pdo = Database::getConnection();
        $err = $pdo && method_exists($pdo, 'errorInfo') ? ($pdo->errorInfo()[2] ?? '') : '';
        App::error($err !== '' ? ('Error al guardar: ' . $err) : 'Error al guardar', 500);
    } elseif ($action === 'deleteTechnique' || $action === 'delete_exercise') {
        if (!in_array($user['rol'], ['admin', 'coach'], true)) {
            App::error('No autorizado', 403);
        }
        $slug = trim((string)($input['slug'] ?? ($input['ejercicio'] ?? '')));
        $id = isset($input['id']) ? (int)$input['id'] : 0;
        if (!$id && isset($input['ejercicio_id'])) {
            $id = (int)$input['ejercicio_id'];
        }
        $ok = false;
        if ($slug !== '') {
            $ok = Exercise::deleteBySlug($slug);
        } elseif ($id > 0) {
            $ok = Exercise::deleteById($id);
        }
        if ($ok) {
            App::success();
        }
        $pdo = Database::getConnection();
        $err = $pdo && method_exists($pdo, 'errorInfo') ? ($pdo->errorInfo()[2] ?? '') : '';
        App::error($err !== '' ? ('Error al eliminar: ' . $err) : 'Error al eliminar', 500);
    } elseif ($action === 'log_view') {
        App::success();
    } else {
        App::error('Acción inválida', 400);
    }
}
