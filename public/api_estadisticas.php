<?php
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../config/database.php';

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$pdo = Database::getConnection();
$user = App::authenticate();

function ensureUserStatsTable(PDO $pdo) {
  $pdo->exec("CREATE TABLE IF NOT EXISTS estadisticas_usuario (
    user_id INT UNSIGNED NOT NULL,
    nivel INT NOT NULL DEFAULT 1,
    xp INT NOT NULL DEFAULT 0,
    metricas TEXT NOT NULL,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (user_id),
    CONSTRAINT fk_stats_user FOREIGN KEY (user_id) REFERENCES usuarios(id_usuario) ON DELETE CASCADE ON UPDATE CASCADE
  ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
}
ensureUserStatsTable($pdo);

function targetUserId($user) {
  $viewUserId = isset($_GET['user_id']) ? (int)$_GET['user_id'] : null;
  if ($viewUserId && ($user['rol'] === 'admin' || $user['rol'] === 'coach')) return $viewUserId;
  return (int)$user['id_usuario'];
}

if ($method === 'GET') {
  $uid = targetUserId($user);
  $stmt = $pdo->prepare("SELECT user_id, nivel, xp, metricas, updated_at FROM estadisticas_usuario WHERE user_id = ? LIMIT 1");
  $stmt->execute([$uid]);
  $row = $stmt->fetch();
  if (!$row) {
    $metricas = ['routinesCompleted'=>0,'routinesStreak'=>0,'techniquesViewed'=>0];
    $ins = $pdo->prepare("INSERT INTO estadisticas_usuario (user_id, nivel, xp, metricas, updated_at) VALUES (?, ?, ?, ?, NOW())");
    $ins->execute([$uid, 1, 0, json_encode($metricas, JSON_UNESCAPED_UNICODE)]);
    $row = [
      'user_id' => $uid,
      'nivel' => 1,
      'xp' => 0,
      'metricas' => $metricas,
      'updated_at' => date('Y-m-d H:i:s')
    ];
  } else {
    $row['metricas'] = json_decode((string)$row['metricas'], true) ?: [];
  }
  App::success($row);
  exit;
}

if ($method === 'POST') {
  require_csrf_ajax();
  $uid = (int)$user['id_usuario'];
  $input = raw_json();
  if (!is_array($input)) {
    App::error('JSON inválido', 400);
  }
  if (!isset($input['nivel'], $input['xp'], $input['metricas'])) {
    App::error('Datos incompletos', 400);
  }
  $nivel = (int)$input['nivel'];
  $xp = (int)$input['xp'];
  if ($nivel < 1) $nivel = 1;
  if ($xp < 0) $xp = 0;
  $metricas = is_array($input['metricas']) ? $input['metricas'] : (is_object($input['metricas']) ? (array)$input['metricas'] : []);
  $payload = [
    'user_id' => $uid,
    'nivel' => $nivel,
    'xp' => $xp,
    'metricas' => $metricas
  ];
  $stmt = $pdo->prepare(
    "INSERT INTO estadisticas_usuario (user_id, nivel, xp, metricas, updated_at)
     VALUES (?, ?, ?, ?, NOW())
     ON DUPLICATE KEY UPDATE
       nivel = VALUES(nivel),
       xp = VALUES(xp),
       metricas = VALUES(metricas),
       updated_at = VALUES(updated_at)"
  );
  $stmt->execute([
    $uid,
    $nivel,
    $xp,
    json_encode($metricas, JSON_UNESCAPED_UNICODE)
  ]);
  App::success($payload, 'Estado actualizado');
  exit;
}

App::error('Método no soportado', 405);
