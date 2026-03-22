<?php
require_once __DIR__ . '/../../config/app.php';
require_once __DIR__ . '/../../config/database.php';
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$pdo = Database::getConnection();
$user = App::authenticateAndRequireAccess();
function tablesReady(PDO $pdo): bool {
  try {
    $stmt = $pdo->prepare("SELECT COUNT(*) AS c FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name IN ('logros','logros_usuario','logros_progreso_usuario')");
    $stmt->execute();
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    return ((int)($row['c'] ?? 0)) >= 3;
  } catch (Exception $e) { return false; }
}
function shouldSeed(PDO $pdo): bool {
  try { return ((int)$pdo->query("SELECT COUNT(*) FROM logros")->fetchColumn()) === 0; } catch (Exception $e) { return true; }
}

function ensureAchievementsTables(PDO $pdo) {
  $pdo->exec("CREATE TABLE IF NOT EXISTS logros (
    id VARCHAR(100) NOT NULL,
    category VARCHAR(50) NOT NULL,
    title VARCHAR(150) NOT NULL,
    description TEXT NULL,
    metric VARCHAR(50) NOT NULL,
    threshold INT NULL,
    threshold_key VARCHAR(60) NULL,
    rarity VARCHAR(20) NOT NULL,
    hidden TINYINT(1) NOT NULL DEFAULT 0,
    category_target VARCHAR(50) NULL,
    PRIMARY KEY (id)
  ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
  $pdo->exec("CREATE TABLE IF NOT EXISTS logros_usuario (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id INT UNSIGNED NOT NULL,
    logro_id VARCHAR(100) NOT NULL,
    unlocked_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_user_logro (user_id, logro_id),
    CONSTRAINT fk_logros_usuario_user FOREIGN KEY (user_id) REFERENCES usuarios(id_usuario) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT fk_logros_usuario_logro FOREIGN KEY (logro_id) REFERENCES logros(id) ON DELETE CASCADE ON UPDATE CASCADE
  ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
  $pdo->exec("CREATE TABLE IF NOT EXISTS logros_progreso_usuario (
    user_id INT UNSIGNED NOT NULL,
    logro_id VARCHAR(100) NOT NULL,
    progress_percent TINYINT UNSIGNED NOT NULL DEFAULT 0,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (user_id, logro_id),
    CONSTRAINT fk_logros_prog_user FOREIGN KEY (user_id) REFERENCES usuarios(id_usuario) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT fk_logros_prog_logro FOREIGN KEY (logro_id) REFERENCES logros(id) ON DELETE CASCADE ON UPDATE CASCADE
  ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
  try { $pdo->exec("CREATE INDEX idx_user_unlocked_at ON logros_usuario(user_id, unlocked_at)"); } catch (Exception $e) {}
}

function seedAchievementsCatalog(PDO $pdo) {
  $catalog = [
    ['id'=>'prog_primer_entrenamiento','category'=>'progreso','title'=>'Primer entrenamiento','description'=>'Completa tu primera rutina.','metric'=>'routinesCompleted','threshold'=>1,'threshold_key'=>null,'rarity'=>'common','hidden'=>0,'category_target'=>null],
    ['id'=>'prog_constancia_inicial','category'=>'progreso','title'=>'Constancia inicial','description'=>'Completa 3 rutinas.','metric'=>'routinesCompleted','threshold'=>3,'threshold_key'=>null,'rarity'=>'common','hidden'=>0,'category_target'=>null],
    ['id'=>'prog_ritmo_constante','category'=>'progreso','title'=>'Ritmo constante','description'=>'Completa 7 rutinas.','metric'=>'routinesCompleted','threshold'=>7,'threshold_key'=>null,'rarity'=>'rare','hidden'=>0,'category_target'=>null],
    ['id'=>'prog_10_sesiones','category'=>'progreso','title'=>'Primeras 10 Sesiones','description'=>'Completaste tus primeras 10 sesiones.','metric'=>'routinesCompleted','threshold'=>10,'threshold_key'=>null,'rarity'=>'rare','hidden'=>0,'category_target'=>null],
    ['id'=>'prog_30_sesiones','category'=>'progreso','title'=>'30 Sesiones','description'=>'Completa 30 rutinas.','metric'=>'routinesCompleted','threshold'=>30,'threshold_key'=>null,'rarity'=>'epic','hidden'=>0,'category_target'=>null],
    ['id'=>'prog_imparable','category'=>'progreso','title'=>'Imparable','description'=>'Completa 30 rutinas.','metric'=>'routinesCompleted','threshold'=>30,'threshold_key'=>null,'rarity'=>'legendary','hidden'=>0,'category_target'=>null],
    ['id'=>'disc_sin_excusas','category'=>'disciplina','title'=>'Sin excusas','description'=>'Entrena 3 días seguidos.','metric'=>'routinesStreak','threshold'=>3,'threshold_key'=>null,'rarity'=>'common','hidden'=>0,'category_target'=>null],
    ['id'=>'disc_semana_completa','category'=>'disciplina','title'=>'Semana Completa','description'=>'Entrenaste todos los días planificados de la semana.','metric'=>'routinesStreak','threshold'=>7,'threshold_key'=>null,'rarity'=>'rare','hidden'=>0,'category_target'=>null],
    ['id'=>'disc_habito_creado','category'=>'disciplina','title'=>'Hábito creado','description'=>'Entrena 7 días consecutivos.','metric'=>'routinesStreak','threshold'=>7,'threshold_key'=>null,'rarity'=>'epic','hidden'=>0,'category_target'=>null],
    ['id'=>'disc_acero','category'=>'disciplina','title'=>'Disciplina de acero','description'=>'14 días seguidos sin fallar.','metric'=>'routinesStreak','threshold'=>14,'threshold_key'=>null,'rarity'=>'legendary','hidden'=>0,'category_target'=>null],
    ['id'=>'disc_mes_constante','category'=>'disciplina','title'=>'Mes Constante','description'=>'30 días seguidos entrenando.','metric'=>'routinesStreak','threshold'=>30,'threshold_key'=>null,'rarity'=>'legendary','hidden'=>0,'category_target'=>null],
    ['id'=>'expl_primer_paso','category'=>'exploracion','title'=>'Primer paso','description'=>'Visualiza una técnica de ejercicio.','metric'=>'techniquesViewed','threshold'=>1,'threshold_key'=>null,'rarity'=>'common','hidden'=>0,'category_target'=>null],
    ['id'=>'expl_aprendiz_curioso','category'=>'exploracion','title'=>'Aprendiz curioso','description'=>'Visualiza 5 técnicas distintas.','metric'=>'techniquesViewed','threshold'=>5,'threshold_key'=>null,'rarity'=>'rare','hidden'=>0,'category_target'=>null],
    ['id'=>'expl_conocimiento_poder','category'=>'exploracion','title'=>'Conocimiento es poder','description'=>'Visualiza 10 técnicas.','metric'=>'techniquesViewed','threshold'=>10,'threshold_key'=>null,'rarity'=>'epic','hidden'=>0,'category_target'=>null],
    ['id'=>'expl_probar_rutina_nueva','category'=>'exploracion','title'=>'Nueva Rutina','description'=>'Prueba una rutina nueva.','metric'=>'routinesCompleted','threshold'=>1,'threshold_key'=>null,'rarity'=>'rare','hidden'=>0,'category_target'=>null],
    ['id'=>'expl_variedad_semanal','category'=>'exploracion','title'=>'Variedad Semanal','description'=>'Explora técnicas variadas en la semana.','metric'=>'techniquesViewed','threshold'=>7,'threshold_key'=>null,'rarity'=>'rare','hidden'=>0,'category_target'=>null],
    ['id'=>'expl_maestro_tecnico','category'=>'exploracion','title'=>'Maestro técnico','description'=>'Visualiza todas las técnicas disponibles.','metric'=>'techniquesViewed','threshold'=>null,'threshold_key'=>'techLibraryCount','rarity'=>'legendary','hidden'=>0,'category_target'=>null],
    ['id'=>'special_hidden_1','category'=>'especiales','title'=>'Secreto I','description'=>'Descúbrelo entrenando con constancia.','metric'=>'routinesCompleted','threshold'=>15,'threshold_key'=>null,'rarity'=>'rare','hidden'=>1,'category_target'=>null],
    ['id'=>'special_hidden_2','category'=>'especiales','title'=>'Secreto II','description'=>'Descúbrelo entrenando con constancia.','metric'=>'techniquesViewed','threshold'=>12,'threshold_key'=>null,'rarity'=>'epic','hidden'=>1,'category_target'=>null],
    ['id'=>'special_madrugador','category'=>'especiales','title'=>'Madrugador','description'=>'Entrena temprano varios días.','metric'=>'routinesStreak','threshold'=>5,'threshold_key'=>null,'rarity'=>'rare','hidden'=>1,'category_target'=>null],
    ['id'=>'special_nocturno','category'=>'especiales','title'=>'Nocturno','description'=>'Entrena de noche varios días.','metric'=>'routinesStreak','threshold'=>5,'threshold_key'=>null,'rarity'=>'rare','hidden'=>1,'category_target'=>null],
    ['id'=>'special_perfeccionista','category'=>'especiales','title'=>'Perfeccionista','description'=>'Pulir técnica hasta el detalle.','metric'=>'techniquesViewed','threshold'=>20,'threshold_key'=>null,'rarity'=>'epic','hidden'=>1,'category_target'=>null],
    ['id'=>'special_constancia_absoluta','category'=>'especiales','title'=>'Constancia absoluta','description'=>'30 días seguidos entrenando.','metric'=>'routinesStreak','threshold'=>30,'threshold_key'=>null,'rarity'=>'legendary','hidden'=>1,'category_target'=>null],
    ['id'=>'meta_3_logros','category'=>'meta','title'=>'Primeros Pasos','description'=>'Desbloquea 3 logros','metric'=>'achievementsUnlocked','threshold'=>3,'threshold_key'=>null,'rarity'=>'common','hidden'=>0,'category_target'=>null],
    ['id'=>'meta_10_logros','category'=>'meta','title'=>'Coleccionista','description'=>'Desbloquea 10 logros','metric'=>'achievementsUnlocked','threshold'=>10,'threshold_key'=>null,'rarity'=>'rare','hidden'=>0,'category_target'=>null],
    ['id'=>'meta_all_exploration','category'=>'meta','title'=>'Explorador Total','description'=>'Completa todos los logros de Exploración','metric'=>'categoryComplete','threshold'=>null,'threshold_key'=>null,'rarity'=>'epic','hidden'=>0,'category_target'=>'exploracion']
  ];
  $up = $pdo->prepare("
    INSERT INTO logros (id, category, title, description, metric, threshold, threshold_key, rarity, hidden, category_target)
    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
    ON DUPLICATE KEY UPDATE
      category = VALUES(category),
      title = VALUES(title),
      description = VALUES(description),
      metric = VALUES(metric),
      threshold = VALUES(threshold),
      threshold_key = VALUES(threshold_key),
      rarity = VALUES(rarity),
      hidden = VALUES(hidden),
      category_target = VALUES(category_target)
  ");
  foreach ($catalog as $a) {
    $up->execute([
      $a['id'], $a['category'], $a['title'], $a['description'], $a['metric'],
      $a['threshold'], $a['threshold_key'], $a['rarity'], $a['hidden'], $a['category_target']
    ]);
  }
}

if (!tablesReady($pdo)) { ensureAchievementsTables($pdo); }
if (shouldSeed($pdo)) { seedAchievementsCatalog($pdo); }

function targetUserIdRead($user) {
  $viewUserId = isset($_GET['user_id']) ? (int)$_GET['user_id'] : null;
  if ($viewUserId && ($user['rol'] === 'admin' || $user['rol'] === 'coach')) return $viewUserId;
  return (int)$user['id_usuario'];
}

function xp_needed(int $level): int {
  $level = max(1, $level);
  return 100 + ($level - 1) * 75;
}

function validateUnlocksForUser(PDO $pdo, int $uid): array {
  $pdo->beginTransaction();
  $stmtStats = $pdo->prepare("SELECT nivel, xp, metricas FROM estadisticas_usuario WHERE user_id = ? LIMIT 1");
  $stmtStats->execute([$uid]);
  $st = $stmtStats->fetch(PDO::FETCH_ASSOC);
  $metricas = [];
  if ($st && isset($st['metricas'])) {
    $metricas = json_decode((string)$st['metricas'], true) ?: [];
  }
  $routinesCompleted = (int)($metricas['routinesCompleted'] ?? 0);
  $routinesStreak = (int)($metricas['routinesStreak'] ?? 0);
  $techniquesViewed = (int)($metricas['techniquesViewed'] ?? 0);

  $catalogStmt = $pdo->query("SELECT id, category, metric, threshold, threshold_key, hidden, category_target, rarity FROM logros");
  $catalog = $catalogStmt->fetchAll(PDO::FETCH_ASSOC);
  $currentStmt = $pdo->prepare("SELECT logro_id FROM logros_usuario WHERE user_id = ?");
  $currentStmt->execute([$uid]);
  $rows = $currentStmt->fetchAll(PDO::FETCH_ASSOC);
  $current = [];
  foreach ($rows as $r) { $current[$r['logro_id']] = true; }

  $ins = $pdo->prepare("INSERT IGNORE INTO logros_usuario (user_id, logro_id) VALUES (?, ?)");
  $unlockedNow = [];

  $getThresholdValue = function(PDO $pdo, ?string $key): ?int {
    $k = $key ? trim($key) : '';
    if ($k === '') return null;
    if ($k === 'techLibraryCount') {
      try {
        $stmt = $pdo->query("SELECT COUNT(*) AS c FROM ejercicios WHERE youtube_id REGEXP '^[a-zA-Z0-9_-]{6,}$'");
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return isset($row['c']) ? (int)$row['c'] : null;
      } catch (Exception $e) { return null; }
    }
    return null;
  };

  // Unlocks based on metrics
  foreach ($catalog as $a) {
    $id = (string)$a['id'];
    $metric = (string)$a['metric'];
    $thr = isset($a['threshold']) ? (int)$a['threshold'] : null;
    $thrKey = isset($a['threshold_key']) ? (string)$a['threshold_key'] : '';
    if ($thrKey !== '') {
      $tv = $getThresholdValue($pdo, $thrKey);
      if ($tv !== null) $thr = $tv;
    }
    if (isset($current[$id])) continue;
    if ($metric === 'routinesCompleted' && $thr !== null && $routinesCompleted >= $thr) {
      $ins->execute([$uid, $id]); $unlockedNow[] = $id; $current[$id] = true; continue;
    }
    if ($metric === 'routinesStreak' && $thr !== null && $routinesStreak >= $thr) {
      $ins->execute([$uid, $id]); $unlockedNow[] = $id; $current[$id] = true; continue;
    }
    if ($metric === 'techniquesViewed' && $thr !== null && $techniquesViewed >= $thr) {
      $ins->execute([$uid, $id]); $unlockedNow[] = $id; $current[$id] = true; continue;
    }
  }

  // Compute categoryComplete meta
  $byCat = [];
  foreach ($catalog as $a) {
    $cat = (string)$a['category'];
    $id = (string)$a['id'];
    if ($cat === 'meta') continue;
    $byCat[$cat] = $byCat[$cat] ?? [];
    $byCat[$cat][] = $id;
  }
  foreach ($catalog as $a) {
    if ((string)$a['metric'] !== 'categoryComplete') continue;
    $id = (string)$a['id'];
    $catTarget = (string)$a['category_target'];
    if (!$catTarget) continue;
    $ids = $byCat[$catTarget] ?? [];
    if (!$ids) continue;
    $allUnlocked = true;
    foreach ($ids as $cid) {
      if (empty($current[$cid])) { $allUnlocked = false; break; }
    }
    if ($allUnlocked && empty($current[$id])) {
      $ins->execute([$uid, $id]); $unlockedNow[] = $id; $current[$id] = true;
    }
  }

  // Compute achievementsUnlocked meta
  $nonMetaCount = 0;
  foreach ($catalog as $a) {
    $id = (string)$a['id'];
    $cat = (string)$a['category'];
    if ($cat !== 'meta' && !empty($current[$id])) $nonMetaCount++;
  }
  foreach ($catalog as $a) {
    if ((string)$a['metric'] !== 'achievementsUnlocked') continue;
    $id = (string)$a['id'];
    $thr = isset($a['threshold']) ? (int)$a['threshold'] : null;
    $thrKey = isset($a['threshold_key']) ? (string)$a['threshold_key'] : '';
    if ($thrKey !== '') {
      $tv = $getThresholdValue($pdo, $thrKey);
      if ($tv !== null) $thr = $tv;
    }
    if ($thr !== null && $nonMetaCount >= $thr && empty($current[$id])) {
      $ins->execute([$uid, $id]); $unlockedNow[] = $id; $current[$id] = true;
    }
  }

  // Update progress percentages
  $progIns = $pdo->prepare("INSERT INTO logros_progreso_usuario (user_id, logro_id, progress_percent) VALUES (?, ?, ?)
    ON DUPLICATE KEY UPDATE progress_percent = VALUES(progress_percent), updated_at = NOW()");
  $byCatNonMeta = [];
  foreach ($catalog as $a) {
    $cat = (string)$a['category'];
    if ($cat === 'meta') continue;
    $byCatNonMeta[$cat] = $byCatNonMeta[$cat] ?? [];
    $byCatNonMeta[$cat][] = (string)$a['id'];
  }
  foreach ($catalog as $a) {
    $id = (string)$a['id'];
    $metric = (string)$a['metric'];
    $thr = isset($a['threshold']) ? (int)$a['threshold'] : null;
    $thrKey = isset($a['threshold_key']) ? (string)$a['threshold_key'] : '';
    if ($thrKey !== '') {
      $tv = $getThresholdValue($pdo, $thrKey);
      if ($tv !== null) $thr = $tv;
    }
    $pct = null;
    if ($metric === 'achievementsUnlocked') {
      if ($thr !== null && $thr > 0) {
        $pct = (int)max(0, min(100, round(($nonMetaCount / $thr) * 100)));
      }
    } elseif ($metric === 'categoryComplete') {
      $catTarget = (string)$a['category_target'];
      if ($catTarget) {
        $ids = $byCatNonMeta[$catTarget] ?? [];
        $total = count($ids);
        if ($total > 0) {
          $done = 0;
          foreach ($ids as $cid) { if (!empty($current[$cid])) $done++; }
          $pct = (int)max(0, min(100, round(($done / $total) * 100)));
        }
      }
    } else {
      if ($thr !== null && $thr > 0) {
        $val = 0;
        if ($metric === 'routinesCompleted') $val = $routinesCompleted;
        elseif ($metric === 'routinesStreak') $val = $routinesStreak;
        elseif ($metric === 'techniquesViewed') $val = $techniquesViewed;
        $pct = (int)max(0, min(100, round(($val / $thr) * 100)));
      }
    }
    if ($pct !== null) {
      $progIns->execute([$uid, $id, $pct]);
    }
  }

  // Reconcile XP and Level against ALL unlocked achievements
  $rarityMap = [];
  foreach ($catalog as $a) { $rarityMap[(string)$a['id']] = (string)$a['rarity']; }
  $xpGainMap = ['common'=>10, 'rare'=>25, 'epic'=>60, 'legendary'=>150];
  $totalXp = 0;
  foreach ($current as $lid => $_) {
    $r = $rarityMap[(string)$lid] ?? '';
    $totalXp += (int)($xpGainMap[$r] ?? 0);
  }
  $stmtStats2 = $pdo->prepare("SELECT nivel, xp, metricas FROM estadisticas_usuario WHERE user_id = ? LIMIT 1");
  $stmtStats2->execute([$uid]);
  $st2 = $stmtStats2->fetch(PDO::FETCH_ASSOC);
  if (!$st2) {
    $insStats = $pdo->prepare("INSERT INTO estadisticas_usuario (user_id, nivel, xp, metricas, updated_at) VALUES (?, ?, ?, ?, NOW())");
    $insStats->execute([$uid, 1, 0, json_encode(['routinesCompleted'=>0,'routinesStreak'=>0,'techniquesViewed'=>0], JSON_UNESCAPED_UNICODE)]);
    $st2 = ['nivel'=>1, 'xp'=>0, 'metricas'=>json_encode(['routinesCompleted'=>0,'routinesStreak'=>0,'techniquesViewed'=>0], JSON_UNESCAPED_UNICODE)];
  }
  $nivelCalc = 1;
  $xpLeft = (int)$totalXp;
  $loops = 0;
  while ($xpLeft >= xp_needed($nivelCalc) && $loops < 100) {
    $xpLeft -= xp_needed($nivelCalc);
    $nivelCalc++;
    $loops++;
  }
  $updStats = $pdo->prepare("UPDATE estadisticas_usuario SET nivel = ?, xp = ?, updated_at = NOW() WHERE user_id = ?");
  $updStats->execute([$nivelCalc, max(0, (int)$xpLeft), $uid]);

  $pdo->commit();
  return $unlockedNow;
}

if ($method === 'GET') {
  try {
    $uid = targetUserIdRead($user);
    $last = isset($_GET['last']) ? (int)$_GET['last'] : 0;
    $excludeMeta = isset($_GET['exclude_meta']) ? (int)$_GET['exclude_meta'] : 0;
    $includeProgress = isset($_GET['include_progress']) ? (int)$_GET['include_progress'] : 1;
    $catalogOnly = isset($_GET['catalog']) ? (int)$_GET['catalog'] : 0;
    if ($catalogOnly === 1) {
      $stmtC = $pdo->query("SELECT id, category, title, description, metric, threshold, threshold_key, rarity, hidden, category_target FROM logros ORDER BY category, title ASC");
      $rowsC = $stmtC->fetchAll(PDO::FETCH_ASSOC);
      App::success(['catalog' => $rowsC]);
      exit;
    }
    if ($last === 1) {
      try {
        if ($excludeMeta === 1) {
          $stmtL = $pdo->prepare("SELECT lu.logro_id, lu.unlocked_at, l.title FROM logros_usuario lu INNER JOIN logros l ON l.id = lu.logro_id WHERE lu.user_id = ? AND l.category <> 'meta' ORDER BY lu.unlocked_at DESC LIMIT 1");
        } else {
          $stmtL = $pdo->prepare("SELECT lu.logro_id, lu.unlocked_at, l.title FROM logros_usuario lu INNER JOIN logros l ON l.id = lu.logro_id WHERE lu.user_id = ? ORDER BY lu.unlocked_at DESC LIMIT 1");
        }
        $stmtL->execute([$uid]);
        $rowL = $stmtL->fetch(PDO::FETCH_ASSOC);
        if ($rowL) {
          header('ETag: "' . md5($uid . '|' . (string)$rowL['logro_id'] . '|' . (string)$rowL['unlocked_at']) . '"');
          App::success(['id' => (string)$rowL['logro_id'], 'title' => (string)$rowL['title'], 'unlocked_at' => (string)$rowL['unlocked_at']]);
        } else {
          App::success(['id' => null, 'title' => null, 'unlocked_at' => null]);
        }
        exit;
      } catch (Exception $e) {
        try {
          $stmtAlt = $pdo->prepare("SELECT logro_id, unlocked_at FROM logros_usuario WHERE user_id = ? ORDER BY unlocked_at DESC LIMIT 1");
          $stmtAlt->execute([$uid]);
          $rowAlt = $stmtAlt->fetch(PDO::FETCH_ASSOC);
          if ($rowAlt) {
            $title = null;
            if ($excludeMeta === 1) {
              try {
                $stmtCheck = $pdo->prepare("SELECT category, title FROM logros WHERE id = ? LIMIT 1");
                $stmtCheck->execute([(string)$rowAlt['logro_id']]);
                $cRow = $stmtCheck->fetch(PDO::FETCH_ASSOC);
                if ($cRow && (string)$cRow['category'] === 'meta') {
                  $stmtNext = $pdo->prepare("SELECT logro_id, unlocked_at FROM logros_usuario WHERE user_id = ? ORDER BY unlocked_at DESC LIMIT 1 OFFSET 1");
                  $stmtNext->execute([$uid]);
                  $rowAlt = $stmtNext->fetch(PDO::FETCH_ASSOC) ?: $rowAlt;
                  $title = $cRow ? (string)$cRow['title'] : null;
                } else {
                  $title = $cRow ? (string)$cRow['title'] : null;
                }
              } catch (Exception $ignored) {}
            } else {
              try {
                $stmtT = $pdo->prepare("SELECT title FROM logros WHERE id = ? LIMIT 1");
                $stmtT->execute([(string)$rowAlt['logro_id']]);
                $tRow = $stmtT->fetch(PDO::FETCH_ASSOC);
                $title = $tRow ? (string)$tRow['title'] : null;
              } catch (Exception $ignored) {}
            }
            header('ETag: "' . md5($uid . '|' . (string)$rowAlt['logro_id'] . '|' . (string)$rowAlt['unlocked_at']) . '"');
            App::success(['id' => (string)$rowAlt['logro_id'], 'title' => $title, 'unlocked_at' => (string)$rowAlt['unlocked_at']]);
          } else {
            App::success(['id' => null, 'title' => null, 'unlocked_at' => null]);
          }
          exit;
        } catch (Exception $ignored) {
          App::success(['id' => null, 'title' => null, 'unlocked_at' => null]);
          exit;
        }
      }
    } else {
      try { validateUnlocksForUser($pdo, $uid); } catch (Exception $ignored) {}
      $stmt = $pdo->prepare("SELECT logro_id, unlocked_at FROM logros_usuario WHERE user_id = ? ORDER BY unlocked_at ASC");
      $stmt->execute([$uid]);
      $rows = $stmt->fetchAll();
      $ids = [];
      $maxUnlocked = null;
      for ($i = 0; $i < count($rows); $i++) { $ids[] = $rows[$i]['logro_id']; $ts = $rows[$i]['unlocked_at']; if ($ts && (!$maxUnlocked || $ts > $maxUnlocked)) $maxUnlocked = $ts; }
      $progress = null;
      $maxProg = null;
      if ($includeProgress === 1) {
        $stmt2 = $pdo->prepare("SELECT logro_id, progress_percent, updated_at FROM logros_progreso_usuario WHERE user_id = ?");
        $stmt2->execute([$uid]);
        $rows2 = $stmt2->fetchAll(PDO::FETCH_ASSOC);
        $progress = [];
        foreach ($rows2 as $r) {
          $progress[$r['logro_id']] = (int)$r['progress_percent'];
          $ts2 = $r['updated_at'];
          if ($ts2 && (!$maxProg || $ts2 > $maxProg)) $maxProg = $ts2;
        }
      }
      header('ETag: "' . md5($uid . '|' . (string)$maxUnlocked . '|' . (string)$maxProg . '|' . count($ids)) . '"');
      $payload = ['unlocked' => $ids];
      if ($includeProgress === 1) $payload['progress'] = $progress;
      App::success($payload);
      exit;
    }
  } catch (Exception $e) {
    App::error('Error al obtener logros', 500, ['details' => $e->getMessage()]);
  }
}

if ($method === 'POST') {
  try {
    require_csrf_ajax();
    $uid = (int)$user['id_usuario'];
    $input = raw_json();
    if (!is_array($input)) {
      App::error('JSON inválido', 400);
    }
    if (isset($input['action']) && $input['action'] === 'reseed_catalog') {
      if ($user['rol'] !== 'admin') {
        App::error('No autorizado', 403);
      }
      try { seedAchievementsCatalog($pdo); } catch (Exception $ignored) {}
      App::success(['ok' => true], 'Catálogo de logros actualizado');
      exit;
    }
    if (isset($input['action']) && $input['action'] === 'validate') {
      $new = validateUnlocksForUser($pdo, $uid);
      App::success(['validated' => count($new), 'added' => $new], 'Validación de logros completada');
      exit;
    }
    // Progress update path
    if (isset($input['progress']) && is_array($input['progress'])) {
      $prog = $input['progress'];
      $ins = $pdo->prepare("INSERT INTO logros_progreso_usuario (user_id, logro_id, progress_percent) VALUES (?, ?, ?)
        ON DUPLICATE KEY UPDATE progress_percent = VALUES(progress_percent), updated_at = NOW()");
      foreach ($prog as $lid => $pct) {
        $lid = trim((string)$lid);
        $pct = (int)$pct;
        if ($lid === '' || strlen($lid) > 100) continue;
        if ($pct < 0) $pct = 0; if ($pct > 100) $pct = 100;
        $ins->execute([$uid, $lid, $pct]);
      }
      try { $added = validateUnlocksForUser($pdo, $uid); } catch (Exception $e) { $added = []; }
      try {
        $calc = App::computeXpLevelFromAchievements($pdo, $uid);
        $upd = $pdo->prepare("UPDATE estadisticas_usuario SET nivel = ?, xp = ?, updated_at = NOW() WHERE user_id = ?");
        $upd->execute([(int)$calc['nivel'], (int)$calc['xp'], $uid]);
      } catch (Exception $ignored) {}
      App::success(['user_id' => $uid, 'updated' => count($prog), 'added' => $added], 'Progreso actualizado');
      exit;
    }
    // Unlock path
    if (!isset($input['logro_id'])) {
      App::error('logro_id requerido', 400);
    }
    $logroId = trim((string)$input['logro_id']);
    if ($logroId === '' || strlen($logroId) > 100) {
      App::error('logro_id inválido', 400);
    }
    $pdo->beginTransaction();
    $stmt = $pdo->prepare("INSERT IGNORE INTO logros_usuario (user_id, logro_id) VALUES (?, ?)");
    $stmt->execute([$uid, $logroId]);
    $inserted = $stmt->rowCount() > 0;
    if ($inserted) {
      try {
        $calc = App::computeXpLevelFromAchievements($pdo, $uid);
        $upd = $pdo->prepare("UPDATE estadisticas_usuario SET nivel = ?, xp = ?, updated_at = NOW() WHERE user_id = ?");
        $upd->execute([(int)$calc['nivel'], (int)$calc['xp'], $uid]);
      } catch (Exception $ignored) {}
    }
    $pdo->commit();
    App::success(['user_id' => $uid, 'logro_id' => $logroId, 'new' => $inserted], 'Logro registrado');
    exit;
  } catch (Exception $e) {
    if ($pdo && $pdo->inTransaction()) { try { $pdo->rollBack(); } catch (Exception $ignored) {} }
    App::error('Error al registrar logro', 500, ['details' => $e->getMessage()]);
  }
}

App::error('Método no soportado', 405);
