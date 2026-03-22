<?php
require_once __DIR__ . '/../models/Routine.php';
require_once __DIR__ . '/../models/Bitacora.php';
require_once __DIR__ . '/../models/User.php';
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../models/Notification.php';

class RoutineController {
    
    // API: GET /rutinas
    // Returns routines for the logged-in user OR if admin, can filter
    public static function index() {
        $user = App::authenticate();
        
        // If specific user requested
        $viewUserId = isset($_GET['user_id']) ? (int)$_GET['user_id'] : null;

        if ($user['rol'] === 'admin' || $user['rol'] === 'coach') {
            if ($viewUserId) {
                // Coach viewing a specific user's routines
                $routines = Routine::getByUserId($viewUserId);
            } else {
                // Coach viewing their own created routines
                $routines = Routine::getByCoachId($user['id_usuario']);
            }
            App::success($routines);
        } else {
            // Regular user sees their assigned routines
            $routines = Routine::getByUserId($user['id_usuario']);
            App::success($routines);
        }
    }
    
    // API: POST /rutinas
    // Create a new routine (Admin only)
    public static function store() {
        $user = App::authenticate();
        require_csrf_ajax();
        
        if ($user['rol'] !== 'admin' && $user['rol'] !== 'coach') {
            App::error('No autorizado', 403);
            return;
        }
        
        $input = raw_json();
        if (empty($input['user_id']) && isset($_GET['user_id'])) {
            $input['user_id'] = (int)$_GET['user_id'];
        }
        
        if (empty($input['user_id']) || empty($input['nombre']) || empty($input['contenido'])) {
            App::error('Datos incompletos (user_id, nombre, contenido)', 400);
            return;
        }
        
        try {
            $id = Routine::create(
                (int)$input['user_id'],
                $user['id_usuario'],
                $input['nombre'],
                $input['descripcion'] ?? '',
                $input['contenido'],
                isset($input['orden']) ? (int)$input['orden'] : null,
                null
            );

            Notification::enqueue([
                'target_user_id' => (int)$input['user_id'],
                'event_type' => 'routine_assigned',
                'priority' => 'info',
                'payload' => [
                    'routine_name' => (string)$input['nombre'],
                    'date' => date('d/m/Y')
                ],
                'channels' => ['in_app']
            ]);
            Notification::processPending(10);
            
            App::success(['id' => $id], 'Rutina asignada exitosamente');
        } catch (Exception $e) {
            $msg = $e->getMessage();
            if (stripos($msg, 'ya existe') !== false) {
                App::error('Rutina ya existe para este usuario', 409);
                return;
            }
            App::error($msg, 500);
        }
    }
    
    // API: PUT /rutinas
    // Update an existing routine
    public static function update() {
        $user = App::authenticate();
        require_csrf_ajax();
        
        if ($user['rol'] !== 'admin' && $user['rol'] !== 'coach') {
            App::error('No autorizado', 403);
            return;
        }
        
        $input = raw_json();
        
        if (empty($input['id_rutina']) || empty($input['nombre']) || empty($input['contenido'])) {
            App::error('Datos incompletos', 400);
            return;
        }
        
        // Verify ownership (optional but recommended)
        $routine = Routine::getById((int)$input['id_rutina']);
        if (!$routine) {
            App::error('Rutina no encontrada', 404);
            return;
        }
        
        // Allow admin to edit anything, coach only their own? 
        // For now, let's assume if you can see it, you can edit it if you have the role.
        
        try {
            $success = Routine::update(
                (int)$input['id_rutina'],
                $input['nombre'],
                $input['descripcion'] ?? '',
                $input['contenido']
            );
            
            if ($success) {
                Notification::enqueue([
                    'target_user_id' => (int)$routine['id_usuario'],
                    'event_type' => 'routine_assigned',
                    'priority' => 'info',
                    'payload' => [
                        'routine_name' => (string)$input['nombre'],
                        'date' => date('d/m/Y')
                    ],
                    'channels' => ['in_app']
                ]);
                Notification::processPending(10);
                App::success(null, 'Rutina actualizada exitosamente');
            } else {
                App::error('No se pudo actualizar', 500);
            }
        } catch (Exception $e) {
            App::error($e->getMessage(), 500);
        }
    }
    
    public static function userUpdate() {
        $user = App::authenticate();
        require_csrf_ajax();
        $input = raw_json();
        
        if (empty($input['id_rutina']) || !isset($input['contenido'])) {
            App::error('Datos incompletos', 400);
            return;
        }
        
        $routineId = (int)$input['id_rutina'];
        $routine = Routine::getById($routineId);
        if (!$routine) {
            App::error('Rutina no encontrada', 404);
            return;
        }
        if ($user['rol'] !== 'user' || (int)$routine['id_usuario'] !== (int)$user['id_usuario']) {
            App::error('No autorizado', 403);
            return;
        }
        
        $currentContent = [];
        try { $currentContent = json_decode($routine['contenido'], true) ?: []; } catch (\Throwable $e) { $currentContent = []; }
        $incoming = is_array($input['contenido']) ? $input['contenido'] : [];
        
        $merged = [];
        $count = max(count($currentContent), count($incoming));
        for ($i = 0; $i < $count; $i++) {
            $curr = isset($currentContent[$i]) && is_array($currentContent[$i]) ? $currentContent[$i] : [];
            $patch = isset($incoming[$i]) && is_array($incoming[$i]) ? $incoming[$i] : [];
            $merged[] = [
                'musculo' => isset($patch['musculo']) ? trim((string)$patch['musculo']) : ($curr['musculo'] ?? ''),
                'ejercicio' => isset($patch['ejercicio']) ? trim((string)$patch['ejercicio']) : ($curr['ejercicio'] ?? ''),
                'tech_slug' => isset($patch['tech_slug']) ? trim((string)$patch['tech_slug']) : ($curr['tech_slug'] ?? ''),
                'series' => isset($patch['series']) ? (string)$patch['series'] : ($curr['series'] ?? ''),
                'repeticiones' => isset($patch['repeticiones']) ? trim((string)$patch['repeticiones']) : ($curr['repeticiones'] ?? ''),
                'descanso' => isset($patch['descanso']) ? trim((string)$patch['descanso']) : ($curr['descanso'] ?? ''),
                'rpe' => isset($patch['rpe']) ? (string)$patch['rpe'] : ($curr['rpe'] ?? ($curr['rpe_plan'] ?? '')),
                'completed' => isset($curr['completed']) ? $curr['completed'] : false,
            ];
        }
        
        try {
            $ok = Routine::update($routineId, $routine['nombre'], $routine['descripcion'], $merged);
            if ($ok) {
                try {
                    $pdo = Database::getConnection();
                    $recipients = [];
                    $stmt2 = $pdo->prepare("SELECT id_coach FROM rutinas WHERE id_usuario = :uid ORDER BY fecha_creacion DESC LIMIT 1");
                    $stmt2->execute([':uid' => (int)$user['id_usuario']]);
                    $rowC = $stmt2->fetch(PDO::FETCH_ASSOC);
                    if ($rowC && isset($rowC['id_coach'])) {
                        $recipients[] = (int)$rowC['id_coach'];
                    }
                    $stmtA = $pdo->prepare("SELECT id_usuario FROM usuarios WHERE rol = 'admin'");
                    $stmtA->execute();
                    $admins = array_map('intval', array_column($stmtA->fetchAll(PDO::FETCH_ASSOC), 'id_usuario'));
                    $recipients = array_values(array_unique(array_filter(array_merge($recipients, $admins), fn($v) => (int)$v > 0)));
                    foreach ($recipients as $uid) {
                        Notification::enqueue([
                            'target_user_id' => $uid,
                            'event_type' => 'routine_edited',
                            'priority' => 'info',
                            'payload' => [
                                'user_id' => (int)$user['id_usuario'],
                                'user_name' => $user['nombre'] ?? ('Usuario #' . (int)$user['id_usuario']),
                                'routine_name' => $routine['nombre'] ?? 'Rutina',
                                'date' => date('d/m/Y')
                            ],
                            'channels' => ['in_app']
                        ]);
                    }
                    Notification::processPending(10);
                } catch (\Throwable $e) {}
                App::success(null, 'Rutina actualizada');
            } else {
                App::error('No se pudo actualizar', 500);
            }
        } catch (\Throwable $e) {
            App::error('Error al actualizar', 500);
        }
    }

    public static function destroy() {
        $user = App::authenticate();
        require_csrf_ajax();
        
        if ($user['rol'] !== 'admin' && $user['rol'] !== 'coach') {
            App::error('No autorizado', 403);
            return;
        }
        
        $id = $_GET['id'] ?? null;
        if (!$id) {
            $input = raw_json();
            if (is_array($input)) {
                if (isset($input['id'])) {
                    $id = $input['id'];
                } elseif (isset($input['id_rutina'])) {
                    $id = $input['id_rutina'];
                }
            }
        }
        if (!$id) {
            App::error('ID requerido', 400);
            return;
        }
        
        $routine = Routine::getById((int)$id);
        if (!$routine) {
            App::error('Rutina no encontrada', 404);
            return;
        }
        
        if (Routine::delete((int)$id)) {
            self::notifyUser(
                (int)$routine['id_usuario'],
                'info',
                'Una de tus rutinas ha sido eliminada por tu coach.'
            );
            $pdo = Database::getConnection();
            $stmt = $pdo->prepare("SELECT COUNT(*) AS c FROM rutinas WHERE id_usuario = ?");
            $stmt->execute([(int)$routine['id_usuario']]);
            $remaining = (int)$stmt->fetchColumn();
            if ($remaining > 0) {
                $stmtAct = $pdo->prepare("SELECT COUNT(*) AS c FROM rutinas WHERE id_usuario = ? AND estado = 'active'");
                $stmtAct->execute([(int)$routine['id_usuario']]);
                $hasActive = ((int)$stmtAct->fetchColumn()) > 0;
                if (!$hasActive) {
                    $next = Routine::nextPendingByCreation((int)$routine['id_usuario']);
                    if ($next && isset($next['id_rutina'])) {
                        Routine::setActiveExclusive((int)$routine['id_usuario'], (int)$next['id_rutina']);
                    }
                }
            }
            App::success();
        } else {
            App::error('Error al eliminar', 500);
        }
    }

    public static function bulkDestroy() {
        $user = App::authenticate();
        require_csrf_ajax();
        if ($user['rol'] !== 'admin' && $user['rol'] !== 'coach') {
            App::error('No autorizado', 403);
            return;
        }
        $input = raw_json();
        $ids = (is_array($input) && isset($input['ids']) && is_array($input['ids'])) ? $input['ids'] : null;
        if (!$ids || count($ids) === 0) {
            App::error('IDs requeridos', 400);
            return;
        }
        $deleted = [];
        $failed = [];
        foreach ($ids as $rawId) {
            $rid = (int)$rawId;
            if ($rid <= 0) {
                $failed[] = $rawId;
                continue;
            }
            $routine = Routine::getById($rid);
            if (!$routine) {
                $failed[] = $rid;
                continue;
            }
            if (Routine::delete($rid)) {
                self::notifyUser((int)$routine['id_usuario'], 'info', 'Una de tus rutinas ha sido eliminada por tu coach.');
                $deleted[] = $rid;
            } else {
                $failed[] = $rid;
            }
        }
        if (count($deleted) > 0) {
            $uid = (int)$routine['id_usuario'];
            $pdo = Database::getConnection();
            $stmtAct = $pdo->prepare("SELECT COUNT(*) AS c FROM rutinas WHERE id_usuario = ? AND estado = 'active'");
            $stmtAct->execute([$uid]);
            $hasActive = ((int)$stmtAct->fetchColumn()) > 0;
            if (!$hasActive) {
                $next = Routine::nextPendingByCreation($uid);
                if ($next && isset($next['id_rutina'])) {
                    Routine::setActiveExclusive($uid, (int)$next['id_rutina']);
                }
            }
        }
        App::success([
            'deleted' => $deleted,
            'failed' => $failed,
            'deleted_count' => count($deleted),
            'failed_count' => count($failed)
        ]);
    }

    // API: POST /rutinas/toggle
    // Toggle exercise completion status
    public static function toggleExercise() {
        $user = App::authenticate();
        require_csrf_ajax();
        
        $input = raw_json();
        
        if (!isset($input['id_rutina']) || !isset($input['index'])) {
            App::error('Datos incompletos', 400);
            return;
        }
        
        $routineId = (int)$input['id_rutina'];
        $index = (int)$input['index'];
        
        $routine = Routine::getById($routineId);
        if (!$routine) {
            App::error('Rutina no encontrada', 404);
            return;
        }
        
        // Permission check: User must own the routine, or be admin/coach (optional)
        // Request: "usuario pueda asignar" -> implies user action.
        if ($user['rol'] === 'user' && $routine['id_usuario'] != $user['id_usuario']) {
            App::error('No autorizado', 403);
            return;
        }
        
        // Parse content
        $content = json_decode($routine['contenido'], true);
        if (!is_array($content) || !isset($content[$index])) {
            App::error('Ejercicio no encontrado', 404);
            return;
        }
        
        // Toggle
        $currentStatus = isset($content[$index]['completed']) ? $content[$index]['completed'] : false;
        $content[$index]['completed'] = !$currentStatus;
        
        // Update DB
        try {
            // We reuse the update method from Routine model. 
            // Note: Routine::update expects (id, nombre, desc, content).
            // We keep existing name/desc.
            $success = Routine::update(
                $routineId,
                $routine['nombre'],
                $routine['descripcion'],
                $content
            );
            
            if ($success) {
                App::success(['new_status' => $content[$index]['completed']]);
            } else {
                App::error('Error al guardar', 500);
            }
        } catch (Exception $e) {
            App::error($e->getMessage(), 500);
        }
    }

    // API: POST /rutinas/complete_exercises
    public static function markCompleted() {
        $user = App::authenticate();
        require_csrf_ajax();
        $input = raw_json();
        
        if (!isset($input['id_rutina']) || !isset($input['indices'])) {
            App::error('Datos incompletos', 400);
            return;
        }

        $routineId = (int)$input['id_rutina'];
        $indices = $input['indices']; 

        $routine = Routine::getById($routineId);
        if (!$routine) {
            App::error('Rutina no encontrada', 404);
            return;
        }

        if ($user['rol'] === 'user' && $routine['id_usuario'] != $user['id_usuario']) {
            App::error('No autorizado', 403);
            return;
        }

        $content = json_decode($routine['contenido'], true);
        if (!is_array($content)) {
            App::error('Contenido inválido', 500);
            return;
        }

        foreach ($indices as $idx) {
            if (isset($content[$idx])) {
                $content[$idx]['completed'] = true;
            }
        }

        if (!Routine::update($routineId, $routine['nombre'], $routine['descripcion'], $content)) {
            App::error('Error al guardar', 500);
            return;
        }
        // Marcar rutina como completada y evaluar cierre de plan
        try {
            Routine::setEstado($routineId, 'completed');
            // Si no quedan rutinas pendientes/activas, considerar plan completo
            $pdo = Database::getConnection();
            $stmt = $pdo->prepare("SELECT COUNT(*) AS c FROM rutinas WHERE id_usuario = :uid AND estado IN ('pending','active')");
            $stmt->execute([':uid' => (int)$user['id_usuario']]);
            $remaining = (int)$stmt->fetchColumn();
            if ($remaining === 0) {
                // Buscar último coach asociado y notificar
                $stmt2 = $pdo->prepare("SELECT id_coach FROM rutinas WHERE id_usuario = :uid ORDER BY fecha_creacion DESC LIMIT 1");
                $stmt2->execute([':uid' => (int)$user['id_usuario']]);
                $rowC = $stmt2->fetch(PDO::FETCH_ASSOC);
                Notification::enqueue([
                    'target_role' => 'coach',
                    'event_type' => 'plan_completed',
                    'priority' => 'info',
                    'payload' => [
                        'user_id' => (int)$user['id_usuario'],
                        'user_name' => $user['nombre'] ?? ('Usuario #' . (int)$user['id_usuario']),
                        'date' => date('d/m/Y')
                    ],
                    'channels' => ['in_app']
                ]);
            }
        } catch (\Throwable $e) {
        }
        
        // Crear entrada en Bitácora (ligada a rutina) si se proporcionan métricas
        $rpe = isset($input['rpe']) ? (float)$input['rpe'] : null;
        $volumen = isset($input['volumen']) ? (float)$input['volumen'] : null;
        $ejercicios = isset($input['ejercicios']) ? (int)$input['ejercicios'] : null;
        
        try {
            $titulo = 'Sesión completada: ' . ($routine['nombre'] ?? 'Rutina');
            $contenidoPartes = [];
            if ($volumen !== null) $contenidoPartes[] = 'Volumen Total: ' . $volumen . ' kg';
            if ($rpe !== null) $contenidoPartes[] = 'RPE Global: ' . $rpe;
            if ($ejercicios !== null) $contenidoPartes[] = 'Ejercicios: ' . $ejercicios;
            $contenido = implode(' · ', $contenidoPartes);
            Bitacora::create((int)$routine['id_usuario'], $titulo, $contenido, $routineId);
        } catch (\Throwable $e) {
            // No interrumpir el flujo principal si falla la bitácora
        }
        
        Routine::setEstado($routineId, 'completed');
        $next = Routine::nextPendingByCreation((int)$routine['id_usuario']);
        if ($next && isset($next['id_rutina'])) {
            Routine::setActiveExclusive((int)$routine['id_usuario'], (int)$next['id_rutina']);
        }
        try {
            $pdo = Database::getConnection();
            $recipients = [];
            $stmt2 = $pdo->prepare("SELECT id_coach FROM rutinas WHERE id_usuario = :uid ORDER BY fecha_creacion DESC LIMIT 1");
            $stmt2->execute([':uid' => (int)$user['id_usuario']]);
            $rowC = $stmt2->fetch(PDO::FETCH_ASSOC);
            if ($rowC && isset($rowC['id_coach'])) {
                $recipients[] = (int)$rowC['id_coach'];
            }
            $stmtA = $pdo->prepare("SELECT id_usuario FROM usuarios WHERE rol = 'admin'");
            $stmtA->execute();
            $admins = array_map('intval', array_column($stmtA->fetchAll(PDO::FETCH_ASSOC), 'id_usuario'));
            $recipients = array_values(array_unique(array_filter(array_merge($recipients, $admins), fn($v) => (int)$v > 0)));
            foreach ($recipients as $uid) {
                Notification::enqueue([
                    'target_user_id' => $uid,
                    'event_type' => 'routine_completed',
                    'priority' => 'info',
                    'payload' => [
                        'user_id' => (int)$user['id_usuario'],
                        'user_name' => $user['nombre'] ?? ('Usuario #' . (int)$user['id_usuario']),
                        'routine_name' => $routine['nombre'] ?? 'Rutina',
                        'date' => date('d/m/Y')
                    ],
                    'channels' => ['in_app']
                ]);
            }
            Notification::processPending(10);
        } catch (\Throwable $e) {}
        App::success();
    }

    public static function updateMetrics() {
        $user = App::authenticate();
        require_csrf_ajax();
        $input = raw_json();
        
        if (!isset($input['id_rutina']) || !isset($input['metrics']) || !is_array($input['metrics'])) {
            App::error('Datos incompletos', 400);
            return;
        }
        
        $routineId = (int)$input['id_rutina'];
        $routine = Routine::getById($routineId);
        if (!$routine) {
            App::error('Rutina no encontrada', 404);
            return;
        }
        if ($user['rol'] !== 'user' || (int)$routine['id_usuario'] !== (int)$user['id_usuario']) {
            App::error('No autorizado', 403);
            return;
        }
        
        $content = json_decode($routine['contenido'], true);
        if (!is_array($content)) $content = [];
        
        foreach ($input['metrics'] as $m) {
            if (!is_array($m)) continue;
            $idx = isset($m['index']) ? (int)$m['index'] : null;
            if ($idx === null) continue;
            if (!isset($content[$idx]) || !is_array($content[$idx])) continue;
            if (isset($m['peso_real'])) {
                $content[$idx]['peso_real'] = (float)$m['peso_real'];
            }
            if (isset($m['rpe_real'])) {
                $content[$idx]['rpe_real'] = (float)$m['rpe_real'];
            }
            // Mark as completed
            $content[$idx]['completed'] = true;
        }
        
        if (!Routine::update($routineId, $routine['nombre'], $routine['descripcion'], $content)) {
            App::error('Error al guardar', 500);
            return;
        }
        
        $origin = isset($input['origin']) ? (string)$input['origin'] : '';
        $volumen = isset($input['volumen']) ? (float)$input['volumen'] : null;
        $rpeGlobal = isset($input['rpe']) ? (float)$input['rpe'] : null;
        
        // Handle State and Bitacora
        if ($origin === 'completion') {
            Routine::setEstado($routineId, 'completed');
            
            // Logic to check if plan is complete (all routines done)
            try {
                $pdo = Database::getConnection();
                $stmt = $pdo->prepare("SELECT COUNT(*) AS c FROM rutinas WHERE id_usuario = :uid AND estado IN ('pending','active')");
                $stmt->execute([':uid' => (int)$user['id_usuario']]);
                if ((int)$stmt->fetchColumn() === 0) {
                    // Notify Plan Completion
                    $stmt2 = $pdo->prepare("SELECT id_coach FROM rutinas WHERE id_usuario = :uid ORDER BY fecha_creacion DESC LIMIT 1");
                    $stmt2->execute([':uid' => (int)$user['id_usuario']]);
                    $rowC = $stmt2->fetch(PDO::FETCH_ASSOC);
                    Notification::enqueue([
                        'target_role' => 'coach',
                        'event_type' => 'plan_completed',
                        'priority' => 'info',
                        'payload' => [
                            'user_id' => (int)$user['id_usuario'],
                            'user_name' => $user['nombre'] ?? ('Usuario #' . (int)$user['id_usuario']),
                            'date' => date('d/m/Y')
                        ],
                        'channels' => ['in_app']
                    ]);
                }
            } catch (\Throwable $e) {}
        }

        // Manage Bitacora (Create if completion, Update otherwise)
        try {
            $titulo = 'Sesión completada: ' . ($routine['nombre'] ?? 'Rutina');
            $parts = [];
            if ($volumen !== null) $parts[] = 'Volumen Total: ' . $volumen . ' kg';
            if ($rpeGlobal !== null) $parts[] = 'RPE Global: ' . $rpeGlobal;
            $ejercicios = is_array($content) ? count($content) : 0;
            if ($ejercicios > 0) $parts[] = 'Ejercicios: ' . $ejercicios;
            $contStr = implode(' · ', $parts);

            $latest = Bitacora::getLatestByRoutineId($routineId);
            
            if ($origin === 'completion' && !$latest) {
                Bitacora::create((int)$user['id_usuario'], $titulo, $contStr, $routineId);
            } elseif ($latest) {
                Bitacora::update((int)$latest['id_log'], $titulo, $contStr);
            }
        } catch (\Throwable $e) {
        }

        if ($origin !== 'completion') {
            try {
                $pdo = Database::getConnection();
                $recipients = [];
                $stmt2 = $pdo->prepare("SELECT id_coach FROM rutinas WHERE id_usuario = :uid ORDER BY fecha_creacion DESC LIMIT 1");
                $stmt2->execute([':uid' => (int)$user['id_usuario']]);
                $rowC = $stmt2->fetch(PDO::FETCH_ASSOC);
                if ($rowC && isset($rowC['id_coach'])) {
                    $recipients[] = (int)$rowC['id_coach'];
                }
                $stmtA = $pdo->prepare("SELECT id_usuario FROM usuarios WHERE rol = 'admin'");
                $stmtA->execute();
                $admins = array_map('intval', array_column($stmtA->fetchAll(PDO::FETCH_ASSOC), 'id_usuario'));
                $recipients = array_values(array_unique(array_filter(array_merge($recipients, $admins), fn($v) => (int)$v > 0)));
                foreach ($recipients as $uid) {
                    Notification::enqueue([
                        'target_user_id' => $uid,
                        'event_type' => 'routine_edited',
                        'priority' => 'info',
                        'payload' => [
                            'user_id' => (int)$user['id_usuario'],
                            'user_name' => $user['nombre'] ?? ('Usuario #' . (int)$user['id_usuario']),
                            'routine_name' => $routine['nombre'] ?? 'Rutina',
                            'date' => date('d/m/Y')
                        ],
                        'channels' => ['in_app']
                    ]);
                }
                Notification::processPending(10);
            } catch (\Throwable $e) {
            }
        }
        App::success();
    }

    public static function searchUsers() {
        $user = App::authenticate();
        if ($user['rol'] !== 'admin' && $user['rol'] !== 'coach') {
            App::error('No autorizado', 403);
            return;
        }

        $pdo = Database::getConnection();
        $all = isset($_GET['all']) && $_GET['all'] === '1';

        if ($all) {
            $stmt = $pdo->prepare("SELECT id_usuario, nombre, email FROM usuarios WHERE rol = 'user' ORDER BY nombre ASC LIMIT 100");
            $stmt->execute();
        } else {
            $q = $_GET['q'] ?? '';
            $stmt = $pdo->prepare("SELECT id_usuario, nombre, email FROM usuarios WHERE (nombre LIKE :q OR email LIKE :q) AND rol = 'user' LIMIT 20");
            $stmt->execute([':q' => "%$q%"]);
        }

        $users = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        App::success($users);
    }

    private static function notifyUser(int $userId, string $type, string $message): void {
        try {
            $pdo = Database::getConnection();
            $stmt = $pdo->prepare("INSERT INTO notificaciones (id_usuario, tipo, mensaje) VALUES (?, ?, ?)");
            $stmt->execute([$userId, $type, $message]);
        } catch (Exception $e) {
        }
    }

    public static function unassign() {
        $user = App::authenticate();
        require_csrf_ajax();
        if ($user['rol'] !== 'admin' && $user['rol'] !== 'coach') {
            App::error('No autorizado', 403);
            return;
        }
        $input = raw_json();
        $rid = null;
        if (is_array($input) && isset($input['id_rutina'])) {
            $rid = (int)$input['id_rutina'];
        } elseif (isset($_GET['id_rutina'])) {
            $rid = (int)$_GET['id_rutina'];
        }
        if (!$rid || $rid <= 0) {
            App::error('id_rutina requerido', 400);
            return;
        }
        $routine = Routine::getById($rid);
        if (!$routine) {
            App::error('Rutina no encontrada', 404);
            return;
        }
        if ($user['rol'] === 'coach' && (int)$routine['id_coach'] !== (int)$user['id_usuario']) {
            App::error('No autorizado', 403);
            return;
        }
        if (!Routine::unassign($rid)) {
            App::error('No se pudo desasignar', 500);
            return;
        }
        App::success();
    }
}
