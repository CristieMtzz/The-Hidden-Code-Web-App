<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../models/Routine.php';

header('Content-Type: application/json; charset=utf-8');

$pdo = Database::getConnection();
$results = [
  'duplicate_check' => null,
  'peso_plan_update' => null,
  'details' => []
];

try {
  $pdo->beginTransaction();

  // Find or create a test user (role 'user')
  $uStmt = $pdo->prepare("SELECT id_usuario, nombre FROM usuarios WHERE rol = 'user' ORDER BY id_usuario ASC LIMIT 1");
  $uStmt->execute();
  $user = $uStmt->fetch(PDO::FETCH_ASSOC);
  if (!$user) {
    $pdo->prepare("INSERT INTO usuarios (nombre,email,password_hash,rol,estado) VALUES (?,?,?,?,?)")
        ->execute(['Test User', 'test_user_rutinas@local', password_hash('x', PASSWORD_BCRYPT), 'user', 'activo']);
    $userId = (int)$pdo->lastInsertId();
    $user = ['id_usuario' => $userId, 'nombre' => 'Test User'];
  }

  // Find or create a coach/admin to act as assigner
  $cStmt = $pdo->prepare("SELECT id_usuario, nombre FROM usuarios WHERE rol IN ('coach','admin') ORDER BY id_usuario ASC LIMIT 1");
  $cStmt->execute();
  $coach = $cStmt->fetch(PDO::FETCH_ASSOC);
  if (!$coach) {
    $pdo->prepare("INSERT INTO usuarios (nombre,email,password_hash,rol,estado) VALUES (?,?,?,?,?)")
        ->execute(['Test Coach', 'test_coach_rutinas@local', password_hash('x', PASSWORD_BCRYPT), 'coach', 'activo']);
    $coachId = (int)$pdo->lastInsertId();
    $coach = ['id_usuario' => $coachId, 'nombre' => 'Test Coach'];
  }

  $uid = (int)$user['id_usuario'];
  $cid = (int)$coach['id_usuario'];

  $name = 'TEST_DUPLICATE_ROUTINE';
  $desc = 'Rutina de prueba para duplicados';
  $content = [
    ['musculo' => 'Pecho', 'ejercicio' => 'Press Banca', 'series' => '3', 'repeticiones' => '8-10', 'peso' => '50', 'descanso' => '2m', 'rpe' => '8']
  ];

  // Create first routine
  $rid1 = Routine::create($uid, $cid, $name, $desc, $content);
  $results['details'][] = ['rid1' => $rid1];

  // Try to create duplicate
  try {
    Routine::create($uid, $cid, $name, $desc, $content);
    $results['duplicate_check'] = false;
  } catch (Exception $e) {
    $results['duplicate_check'] = true;
    $results['details'][] = ['duplicate_error' => $e->getMessage()];
  }

  // Update peso plan and verify
  $newContent = [
    ['musculo' => 'Pecho', 'ejercicio' => 'Press Banca', 'series' => '3', 'repeticiones' => '8-10', 'peso' => '55', 'descanso' => '2m', 'rpe' => '8']
  ];
  $ok = Routine::update($rid1, $name, $desc, $newContent);
  if ($ok) {
    $row = Routine::getById($rid1);
    $decoded = json_decode($row['contenido'], true);
    $results['peso_plan_update'] = (is_array($decoded) && isset($decoded[0]['peso']) && (string)$decoded[0]['peso'] === '55');
  } else {
    $results['peso_plan_update'] = false;
  }

  // Unassign routine and verify id_usuario becomes NULL
  $results['unassign'] = null;
  $okUn = Routine::unassign($rid1);
  if ($okUn) {
    $row2 = Routine::getById($rid1);
    $results['unassign'] = ($row2 && $row2['id_usuario'] === null);
  } else {
    $results['unassign'] = false;
  }

  // Rollback so DB stays clean
  $pdo->rollBack();
} catch (Throwable $e) {
  $results['error'] = $e->getMessage();
  try { $pdo->rollBack(); } catch (Throwable $_) {}
}

echo json_encode(['success' => true, 'results' => $results], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
