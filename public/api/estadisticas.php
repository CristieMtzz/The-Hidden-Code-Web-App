<?php
require_once __DIR__ . '/../../config/app.php';
require_once __DIR__ . '/../../config/database.php';
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$pdo = Database::getConnection();
$user = App::authenticateAndRequireAccess();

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
  $cntStmt = $pdo->prepare("SELECT COUNT(*) AS c FROM logros_usuario WHERE user_id = ?");
  $cntStmt->execute([$uid]);
  $cntRow = $cntStmt->fetch(PDO::FETCH_ASSOC);
  $hasUnlocks = (int)($cntRow['c'] ?? 0) > 0;
  if (!$hasUnlocks) {
    $rc = (int)($row['metricas']['routinesCompleted'] ?? 0);
    $rs = (int)($row['metricas']['routinesStreak'] ?? 0);
    $tv = (int)($row['metricas']['techniquesViewed'] ?? 0);
    $stmtC = $pdo->query("SELECT id, category, metric, threshold, threshold_key, rarity, hidden, category_target FROM logros");
    $catalog = $stmtC->fetchAll(PDO::FETCH_ASSOC);
    $unlocked = [];
    foreach ($catalog as $a) {
      $id = (string)$a['id'];
      $metric = (string)$a['metric'];
      $thr = isset($a['threshold']) ? (int)$a['threshold'] : null;
      if ($thr === null) continue;
      $val = 0;
      if ($metric === 'routinesCompleted') $val = $rc;
      elseif ($metric === 'routinesStreak') $val = $rs;
      elseif ($metric === 'techniquesViewed') $val = $tv;
      else continue;
      if ($val >= $thr) $unlocked[$id] = true;
    }
    $nonMetaCount = 0;
    foreach ($catalog as $a) { if ((string)$a['category'] !== 'meta' && !empty($unlocked[(string)$a['id']])) $nonMetaCount++; }
    foreach ($catalog as $a) {
      if ((string)$a['metric'] !== 'achievementsUnlocked') continue;
      $thr = isset($a['threshold']) ? (int)$a['threshold'] : null;
      if ($thr !== null && $nonMetaCount >= $thr) $unlocked[(string)$a['id']] = true;
    }
    $byCat = [];
    foreach ($catalog as $a) { $cat = (string)$a['category']; if ($cat === 'meta') continue; $byCat[$cat] = $byCat[$cat] ?? []; $byCat[$cat][] = (string)$a['id']; }
    foreach ($catalog as $a) {
      if ((string)$a['metric'] !== 'categoryComplete') continue;
      $ct = (string)$a['category_target']; if ($ct === '') continue;
      $ids = $byCat[$ct] ?? []; if (count($ids) === 0) continue;
      $done = 0; foreach ($ids as $cid) { if (!empty($unlocked[$cid])) $done++; }
      if ($done === count($ids)) $unlocked[(string)$a['id']] = true;
    }
    if (!empty($unlocked)) {
      $insU = $pdo->prepare("INSERT IGNORE INTO logros_usuario (user_id, logro_id) VALUES (?, ?)");
      foreach ($unlocked as $lid => $flag) { if ($flag) { $insU->execute([$uid, (string)$lid]); } }
    }
  }
  try {
    $calc = App::computeXpLevelFromAchievements($pdo, $uid);
    if ((int)$row['nivel'] !== (int)$calc['nivel'] || (int)$row['xp'] !== (int)$calc['xp']) {
      $upd = $pdo->prepare("UPDATE estadisticas_usuario SET nivel = ?, xp = ?, updated_at = NOW() WHERE user_id = ?");
      $upd->execute([(int)$calc['nivel'], (int)$calc['xp'], $uid]);
      $row['nivel'] = (int)$calc['nivel'];
      $row['xp'] = (int)$calc['xp'];
      $row['updated_at'] = date('Y-m-d H:i:s');
    }
  } catch (Exception $e) {}
  $etag = '"' . md5($uid . '|' . (string)$row['nivel'] . '|' . (string)$row['xp'] . '|' . (string)$row['updated_at']) . '"';
  header('ETag: ' . $etag);
  $ifNone = isset($_SERVER['HTTP_IF_NONE_MATCH']) ? trim((string)$_SERVER['HTTP_IF_NONE_MATCH']) : '';
  if ($ifNone !== '' && $ifNone === $etag) {
    header('HTTP/1.1 304 Not Modified');
    exit;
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
  if (isset($input['action']) && $input['action'] === 'reconcile_all') {
    if ($user['rol'] !== 'admin') {
      App::error('No autorizado', 403);
    }
    $stmtUsers = $pdo->query("SELECT id_usuario FROM usuarios");
    $rows = $stmtUsers->fetchAll(PDO::FETCH_ASSOC);
    $ins = $pdo->prepare(
      "INSERT INTO estadisticas_usuario (user_id, nivel, xp, metricas, updated_at)
       VALUES (?, ?, ?, ?, NOW())
       ON DUPLICATE KEY UPDATE
         nivel = VALUES(nivel),
         xp = VALUES(xp),
         updated_at = VALUES(updated_at)"
    );
    $updated = 0;
    foreach ($rows as $r) {
      $targetId = (int)($r['id_usuario'] ?? 0);
      if ($targetId <= 0) continue;
      $calc = App::computeXpLevelFromAchievements($pdo, $targetId);
      $ins->execute([$targetId, (int)$calc['nivel'], (int)$calc['xp'], json_encode(['routinesCompleted'=>0,'routinesStreak'=>0,'techniquesViewed'=>0], JSON_UNESCAPED_UNICODE)]);
      $updated++;
    }
    App::success(['updated' => $updated], 'Reconciliación masiva completada');
    exit;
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
