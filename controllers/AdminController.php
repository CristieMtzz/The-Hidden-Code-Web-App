<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../models/Notification.php';

class AdminController {
    
    public static function ensureAdminOrCoach(): array {
        $user = App::authenticate();
        $roleLower = strtolower((string)($user['rol'] ?? ($user['role'] ?? 'user')));
        $roleUpper = strtoupper($roleLower);
        $user['role'] = $roleUpper;
        $isJson = (isset($_SERVER['HTTP_ACCEPT']) && strpos((string)$_SERVER['HTTP_ACCEPT'], 'application/json') !== false)
            || (isset($_SERVER['HTTP_X_REQUESTED_WITH']) && $_SERVER['HTTP_X_REQUESTED_WITH'] === 'XMLHttpRequest');
        if (!in_array($roleUpper, ['ADMIN', 'COACH'], true)) {
            if ($isJson) {
                json(['success' => false, 'error' => 'Forbidden'], 403);
            } else {
                http_response_code(403);
                echo '<!DOCTYPE html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>403 — Acceso denegado</title><style>body{background:#0a0a0a;color:#eee;font-family:Inter, sans-serif;display:flex;align-items:center;justify-content:center;height:100vh;margin:0}.card{background:#111;border:1px solid #222;padding:24px;max-width:440px;text-align:center}.title{font-family:Anton, sans-serif;color:#fdb931;letter-spacing:2px;text-transform:uppercase;margin:0 0 8px}.desc{color:#aaa;font-size:13px;margin:0 0 16px}.btn{display:inline-block;background:#fdb931;color:#000;padding:10px 14px;text-decoration:none}</style></head><body><div class="card"><h1 class="title">Acceso denegado</h1><p class="desc">No tienes permisos para acceder al Panel.</p><a class="btn" href="../pages/user/perfil.html">Volver a Mi Perfil</a></div></body></html>';
            }
            exit;
        }
        return $user;
    }

    public static function handlePostAction($user): void {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') return;

        $isJson = (isset($_SERVER['HTTP_ACCEPT']) && strpos((string)$_SERVER['HTTP_ACCEPT'], 'application/json') !== false)
            || (isset($_SERVER['HTTP_X_REQUESTED_WITH']) && $_SERVER['HTTP_X_REQUESTED_WITH'] === 'XMLHttpRequest');
        
        $validCsrf = false;
        $candidates = [];
        $hdr = header_csrf_token();
        if ($hdr !== '') $candidates[] = (string)$hdr;
        $altPost = $_POST['csrf'] ?? ($_POST['csrf_token'] ?? ($_POST['token'] ?? ''));
        if (is_string($altPost) && $altPost !== '') $candidates[] = (string)$altPost;
        $altCookie = $_COOKIE['XSRF-TOKEN'] ?? ($_COOKIE['csrf'] ?? ($_COOKIE['csrf_token'] ?? ''));
        if (is_string($altCookie) && $altCookie !== '') $candidates[] = (string)$altCookie;
        $altGet = $_GET['csrf'] ?? ($_GET['csrf_token'] ?? ($_GET['token'] ?? ''));
        if (is_string($altGet) && $altGet !== '') $candidates[] = (string)$altGet;
        $jsonIn = raw_json();
        $altJson = (string)($jsonIn['csrf'] ?? ($jsonIn['csrf_token'] ?? ($jsonIn['token'] ?? '')));
        if ($altJson !== '') $candidates[] = (string)$altJson;
        foreach ($candidates as $t) {
            if (verify_csrf_relaxed((string)$t)) { $validCsrf = true; break; }
        }
        
        if (!$validCsrf) {
            if ($isJson) {
                json(['success' => false, 'error' => 'Sesión inválida o expirada. Recarga la página e inténtalo de nuevo.'], 403);
                exit;
            }
            $_SESSION['flash'] = ['type' => 'error', 'message' => 'Sesión inválida o expirada. Recarga la página e inténtalo de nuevo.'];
            header("Location: " . $_SERVER['PHP_SELF']);
            exit;
        }

        $pdo = db();
        $action = $_POST['action'] ?? '';
        $id = $_POST['id'] ?? 0;
        $message = '';
        $errorMessage = null;
        $responseData = null;
        
        try {
                if ($action !== '') {
                $allowedActions = [
                    'diagnose_system',
                    'diagnose_autofix',
                    'delete_user',
                    'update_user',
                    'access_key_generate',
                    'access_key_revoke',
                    'delete_sub',
                    'update_sub',
                    'delete_payment',
                    'update_payment',
                    'delete_comment',
                    'delete_plan',
                    'update_plan',
                    'create_plan',
                    'create_template',
                    'update_template',
                    'delete_template',
                    'assign_template',
                    'delete_routine',
                    'delete_stat',
                    'delete_bitacora',
                    'delete_weight',
                    'delete_photo'
                ];
                
                if (!in_array($action, $allowedActions, true)) {
                    throw new Exception("Acción no permitida.");
                }
            }

            switch ($action) {
                case 'diagnose_system':
                    self::requireAdmin($user);
                    $message = "Diagnóstico de sistema ejecutado correctamente.";
                    break;
                case 'diagnose_autofix':
                    self::requireAdmin($user);
                    $fix = (string)($_POST['fix'] ?? '');
                    $root = dirname(__DIR__);
                    $publicPath = $root . DIRECTORY_SEPARATOR . 'public';
                    $uploads = $publicPath . DIRECTORY_SEPARATOR . 'uploads';
                    $photos = $uploads . DIRECTORY_SEPARATOR . 'photos';
                    $pagesUser = $root . DIRECTORY_SEPARATOR . 'pages' . DIRECTORY_SEPARATOR . 'user';
                    if ($fix === 'mkdir_uploads') {
                        self::ensureDir($uploads);
                        @chmod($uploads, 0775);
                        $message = "Carpeta 'uploads' creada/asegurada.";
                    } elseif ($fix === 'mkdir_uploads_photos') {
                        self::ensureDir($photos);
                        @chmod($photos, 0775);
                        $message = "Carpeta 'uploads/photos' creada/asegurada.";
                    } elseif ($fix === 'mkdir_pages_user') {
                        self::ensureDir($pagesUser);
                        $message = "Carpeta 'pages/user' creada/asegurada.";
                    } elseif ($fix === 'create_htaccess') {
                        self::createRecommendedHtaccess($publicPath);
                        $message = ".htaccess creado/actualizado con reglas recomendadas.";
                    } elseif ($fix === 'perm_photos_try') {
                        if (is_dir($photos)) {
                            @chmod($photos, 0775);
                            $message = "Intento de ajuste de permisos en 'uploads/photos' realizado.";
                        } else {
                            throw new Exception("La carpeta 'uploads/photos' no existe.");
                        }
                    } elseif ($fix === 'ensure_htaccess_rules') {
                        self::createRecommendedHtaccess($publicPath);
                        $message = "Reglas de .htaccess aseguradas.";
                    } else {
                        throw new Exception("Fix no reconocido.");
                    }
                    $_SESSION['diagnostic_output'] = self::runDiagnosis($pdo);
                    break;

                // --- USERS ---
                case 'delete_user':
                    self::requireAdmin($user);
                    $q = $pdo->prepare("SELECT id_usuario, email, rol FROM usuarios WHERE id_usuario = ?");
                    $q->execute([$id]);
                    $row = $q->fetch(PDO::FETCH_ASSOC) ?: null;
                    if ($row && (strtolower((string)$row['rol']) === 'admin' || strcasecmp((string)$row['email'], 'johanfan.ric@gmail.com') === 0)) {
                        throw new Exception("No se puede eliminar cuentas admin protegidas.");
                    }
                    if (!$row) {
                        throw new Exception("Usuario no encontrado.");
                    }
                    $uid = (int)$row['id_usuario'];
                    $email = (string)$row['email'];
                    // Recopilar paths de fotos para borrado físico (antes de eliminar filas)
                    $photoPaths = [];
                    try {
                        $stmtPhotos = $pdo->prepare("SELECT foto_path FROM progreso_fotos WHERE id_usuario = ?");
                        $stmtPhotos->execute([$uid]);
                        $photoPaths = array_values(array_filter(array_map(function($x){
                            return isset($x['foto_path']) ? (string)$x['foto_path'] : '';
                        }, $stmtPhotos->fetchAll(PDO::FETCH_ASSOC) ?: [])));
                    } catch (Exception $e) {
                        $photoPaths = [];
                    }
                    // Transacción para garantizar eliminación definitiva
                    $pdo->beginTransaction();
                    try {
                        // Tablas que podrían existir sin FKs en algunas instalaciones: limpiar explícitamente
                        try { $pdo->prepare("DELETE FROM logros_progreso_usuario WHERE user_id = ?")->execute([$uid]); } catch (Exception $e) {}
                        try { $pdo->prepare("DELETE FROM estadisticas_usuario WHERE user_id = ?")->execute([$uid]); } catch (Exception $e) {}
                        try { $pdo->prepare("DELETE FROM api_tokens WHERE user_id = ?")->execute([$uid]); } catch (Exception $e) {}
                        try { $pdo->prepare("DELETE FROM sesiones WHERE id_usuario = ?")->execute([$uid]); } catch (Exception $e) {}
                        try { $pdo->prepare("DELETE FROM password_resets WHERE email = ?")->execute([$email]); } catch (Exception $e) {}
                        // Limpieza robusta en tablas relacionadas, independientemente de FKs
                        try { $pdo->prepare("DELETE FROM comentarios WHERE id_usuario = ?")->execute([$uid]); } catch (Exception $e) {}
                        try { $pdo->prepare("DELETE FROM suscripciones WHERE id_usuario = ?")->execute([$uid]); } catch (Exception $e) {}
                        try { $pdo->prepare("DELETE FROM pagos WHERE id_usuario = ?")->execute([$uid]); } catch (Exception $e) {}
                        try { $pdo->prepare("DELETE FROM bitacora_logs WHERE id_usuario = ?")->execute([$uid]); } catch (Exception $e) {}
                        try { $pdo->prepare("DELETE FROM daily_tracking WHERE id_usuario = ?")->execute([$uid]); } catch (Exception $e) {}
                        try { $pdo->prepare("DELETE FROM personal_records WHERE id_usuario = ?")->execute([$uid]); } catch (Exception $e) {}
                        try { $pdo->prepare("DELETE FROM peso_logs WHERE id_usuario = ?")->execute([$uid]); } catch (Exception $e) {}
                        try { $pdo->prepare("DELETE FROM progreso_fotos WHERE id_usuario = ?")->execute([$uid]); } catch (Exception $e) {}
                        try { $pdo->prepare("DELETE FROM notificaciones WHERE id_usuario = ?")->execute([$uid]); } catch (Exception $e) {}
                        // Rutinas asignadas/creadas por el usuario (como atleta o coach)
                        try { $pdo->prepare("DELETE FROM rutinas WHERE id_usuario = ? OR id_coach = ?")->execute([$uid, $uid]); } catch (Exception $e) {}
                        // Eventos de estadísticas generales
                        try { $pdo->prepare("DELETE FROM estadisticas WHERE id_usuario = ?")->execute([$uid]); } catch (Exception $e) {}
                        // Eliminar cuenta (cascadeará a suscripciones, pagos, comentarios, rutinas, estadísticas, bitácora, peso_logs, progreso_fotos, notificaciones si los FKs existen)
                        $stmt = $pdo->prepare("DELETE FROM usuarios WHERE id_usuario = ?");
                        $stmt->execute([$uid]);
                        $pdo->commit();
                    } catch (Exception $e) {
                        $pdo->rollBack();
                        throw $e;
                    }
                    // Borrar archivos físicos asociados en uploads/photos
                    try {
                        $base = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'public' . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'photos';
                        foreach ($photoPaths as $p) {
                            $p = trim((string)$p);
                            if ($p === '') continue;
                            $full = (strpos($p, DIRECTORY_SEPARATOR) !== false && strpos($p, ':') === false)
                                ? $p
                                : ($base . DIRECTORY_SEPARATOR . ltrim($p, '/\\'));
                            if (@is_file($full)) {
                                @unlink($full);
                            }
                        }
                    } catch (Exception $e) {
                    }
                    $message = "Usuario eliminado definitivamente.";
                    break;
                case 'update_user':
                    $q = $pdo->prepare("SELECT email FROM usuarios WHERE id_usuario = ?");
                    $q->execute([$id]);
                    $row = $q->fetch(PDO::FETCH_ASSOC) ?: null;
                    if ($row && strcasecmp((string)$row['email'], 'johanfan.ric@gmail.com') === 0) {
                        $stmt = $pdo->prepare("UPDATE usuarios SET rol='admin', estado='activo' WHERE id_usuario=?");
                        $stmt->execute([$id]);
                    } else {
                        $stmt = $pdo->prepare("UPDATE usuarios SET nombre=?, email=?, rol=?, estado=? WHERE id_usuario=?");
                        $stmt->execute([$_POST['nombre'], $_POST['email'], $_POST['rol'], $_POST['estado'], $id]);
                    }
                    $message = "Usuario actualizado.";
                    break;
                
                case 'access_key_generate':
                    self::requireAdmin($user);
                    App::ensureAccessControls();
                    $targetId = (int)$id;
                    $code = trim((string)($_POST['code'] ?? ''));
                    $curStmt = $pdo->prepare("SELECT access_key_status, access_key_code FROM usuarios WHERE id_usuario = ?");
                    $curStmt->execute([$targetId]);
                    $cur = $curStmt->fetch(PDO::FETCH_ASSOC) ?: ['access_key_status' => null, 'access_key_code' => null];
                    $curStatus = strtolower((string)($cur['access_key_status'] ?? ''));
                    if ($curStatus === 'active') {
                        throw new Exception("La Access Key ya está activa para este usuario.");
                    }
                    if ($code === '') {
                        try {
                            $rand = strtoupper(substr(bin2hex(random_bytes(8)), 0, 8));
                        } catch (Exception $e) {
                            $rand = strtoupper(substr(md5(uniqid('', true)), 0, 8));
                        }
                        $code = 'AK-' . date('Ymd') . '-' . $rand . '-U' . $targetId;
                    }
                    $existsStmt = $pdo->prepare("SELECT COUNT(*) FROM usuarios WHERE access_key_code = ?");
                    $existsStmt->execute([$code]);
                    if ((int)$existsStmt->fetchColumn() > 0) {
                        throw new Exception("El código de Access Key ya existe. Genera uno diferente.");
                    }
                    $stmt = $pdo->prepare("UPDATE usuarios SET access_key_status = 'active', access_key_code = ?, user_status = 'active' WHERE id_usuario = ?");
                    $stmt->execute([$code, $targetId]);
                    $infoStmt = $pdo->prepare("SELECT nombre, email FROM usuarios WHERE id_usuario = ?");
                    $infoStmt->execute([$targetId]);
                    $row = $infoStmt->fetch(PDO::FETCH_ASSOC);
                    $label = $row ? ($row['nombre'] . ' (' . $row['email'] . ')') : ('ID #' . $targetId);
                    $message = "Access Key activada para {$label}. Código: {$code}";
                    $responseData = ['code' => $code];
                    break;
                
                case 'access_key_revoke':
                    self::requireAdmin($user);
                    App::ensureAccessControls();
                    $targetId = (int)$id;
                    $infoStmt = $pdo->prepare("SELECT nombre, email, rol FROM usuarios WHERE id_usuario = ?");
                    $infoStmt->execute([$targetId]);
                    $row = $infoStmt->fetch(PDO::FETCH_ASSOC);
                    $targetEmail = $row['email'] ?? '';
                    $targetRole = strtolower((string)($row['rol'] ?? 'user'));
                    if ($targetRole === 'admin' || strcasecmp($targetEmail, 'johanfan.ric@gmail.com') === 0) {
                        throw new Exception("No se puede revocar Access para cuentas admin.");
                    }
                    $stmt = $pdo->prepare("UPDATE usuarios SET access_key_status = 'revoked', user_status = 'pending_access' WHERE id_usuario = ?");
                    $stmt->execute([$targetId]);
                    $label = $row ? ($row['nombre'] . ' (' . $row['email'] . ')') : ('ID #' . $targetId);
                    $message = "Access Key revocada para {$label}.";
                    break;

                // --- SUBSCRIPTIONS ---
                case 'delete_sub':
                    self::requireAdmin($user);
                    $infoStmt = $pdo->prepare("SELECT s.id_suscripcion, s.estado, s.fecha_fin, u.email, p.nombre as plan_nombre FROM suscripciones s LEFT JOIN usuarios u ON s.id_usuario = u.id_usuario LEFT JOIN planes p ON s.id_plan = p.id_plan WHERE s.id_suscripcion = ?");
                    $infoStmt->execute([$id]);
                    $subInfo = $infoStmt->fetch(PDO::FETCH_ASSOC) ?: null;
                    $stmt = $pdo->prepare("DELETE FROM suscripciones WHERE id_suscripcion = ?");
                    $stmt->execute([$id]);
                    if ($subInfo) {
                        $email = $subInfo['email'] ?? 'usuario sin email';
                        $plan = $subInfo['plan_nombre'] ?? 'Sin plan asignado';
                        $message = "Suscripción #{$subInfo['id_suscripcion']} eliminada para {$email} (Plan: {$plan}).";
                    } else {
                        $message = "Suscripción eliminada.";
                    }
                    break;
                case 'update_sub':
                    $stmt = $pdo->prepare("UPDATE suscripciones SET id_plan=?, estado=?, fecha_fin=? WHERE id_suscripcion=?");
                    $stmt->execute([$_POST['id_plan'], $_POST['estado'], $_POST['fecha_fin'], $id]);
                    $infoStmt = $pdo->prepare("SELECT s.id_suscripcion, s.estado, s.fecha_fin, u.email, p.nombre as plan_nombre FROM suscripciones s LEFT JOIN usuarios u ON s.id_usuario = u.id_usuario LEFT JOIN planes p ON s.id_plan = p.id_plan WHERE s.id_suscripcion = ?");
                    $infoStmt->execute([$id]);
                    $subInfo = $infoStmt->fetch(PDO::FETCH_ASSOC) ?: null;
                    if ($subInfo) {
                        $email = $subInfo['email'] ?? 'usuario sin email';
                        $plan = $subInfo['plan_nombre'] ?? 'Sin plan asignado';
                        $estado = $subInfo['estado'] ?? '';
                        $message = "Suscripción #{$subInfo['id_suscripcion']} actualizada para {$email} (Plan: {$plan}, Estado: {$estado}).";
                    } else {
                        $message = "Suscripción actualizada.";
                    }
                    break;

                // --- PAYMENTS ---
                case 'delete_payment':
                    self::requireAdmin($user);
                    $infoStmt = $pdo->prepare("SELECT p.id_pago, p.monto, p.moneda, p.estado, u.email FROM pagos p LEFT JOIN usuarios u ON p.id_usuario = u.id_usuario WHERE p.id_pago = ?");
                    $infoStmt->execute([$id]);
                    $paymentInfo = $infoStmt->fetch(PDO::FETCH_ASSOC) ?: null;
                    $stmt = $pdo->prepare("DELETE FROM pagos WHERE id_pago = ?");
                    $stmt->execute([$id]);
                    if ($paymentInfo) {
                        $email = $paymentInfo['email'] ?? 'usuario sin email';
                        $amount = isset($paymentInfo['monto']) ? number_format((float)$paymentInfo['monto'], 2) : null;
                        $currency = $paymentInfo['moneda'] ?? '';
                        $messageBase = "Registro de pago #{$paymentInfo['id_pago']}";
                        if ($amount !== null) {
                            $messageBase .= " de {$amount} {$currency}";
                        }
                        $message = $messageBase . " para {$email} eliminado. Esta acción solo afecta el registro interno; no modifica el cobro en la pasarela de pago.";
                    } else {
                        $message = "Registro de pago eliminado.";
                    }
                    break;
                case 'update_payment':
                    $stmt = $pdo->prepare("UPDATE pagos SET estado=?, monto=? WHERE id_pago=?");
                    $stmt->execute([$_POST['estado'], $_POST['monto'], $id]);
                    $infoStmt = $pdo->prepare("SELECT p.id_pago, p.monto, p.moneda, p.estado, u.email FROM pagos p LEFT JOIN usuarios u ON p.id_usuario = u.id_usuario WHERE p.id_pago = ?");
                    $infoStmt->execute([$id]);
                    $paymentInfo = $infoStmt->fetch(PDO::FETCH_ASSOC) ?: null;
                    if ($paymentInfo) {
                        $email = $paymentInfo['email'] ?? 'usuario sin email';
                        $amount = isset($paymentInfo['monto']) ? number_format((float)$paymentInfo['monto'], 2) : null;
                        $currency = $paymentInfo['moneda'] ?? '';
                        $estado = $paymentInfo['estado'] ?? '';
                        $messageBase = "Pago #{$paymentInfo['id_pago']} para {$email}";
                        if ($amount !== null) {
                            $messageBase .= " ({$amount} {$currency})";
                        }
                        if ($estado !== '') {
                            $messageBase .= " actualizado (Estado: {$estado}).";
                        } else {
                            $messageBase .= " actualizado.";
                        }
                        $message = $messageBase;
                    } else {
                        $message = "Pago actualizado.";
                    }
                    break;
                
                // --- COMMENTS ---
                case 'delete_comment':
                    self::requireAdmin($user);
                    $stmt = $pdo->prepare("DELETE FROM comentarios WHERE id_comentario = ?");
                    $stmt->execute([$id]);
                    $message = "Comentario eliminado.";
                    break;
                

                // --- PLANS ---
                case 'delete_plan':
                    self::requireAdmin($user);
                    $stmt = $pdo->prepare("DELETE FROM planes WHERE id_plan = ?");
                    $stmt->execute([$id]);
                    $message = "Plan eliminado.";
                    break;
                case 'update_plan':
                    $stmt = $pdo->prepare("UPDATE planes SET nombre=?, precio=?, duracion_dias=?, activo=?, stripe_price_id=? WHERE id_plan=?");
                    $stmt->execute([$_POST['nombre'], $_POST['precio'], $_POST['duracion_dias'], $_POST['activo'], $_POST['stripe_price_id'], $id]);
                    $message = "Plan actualizado.";
                    break;
                case 'create_plan':
                    $stmt = $pdo->prepare("INSERT INTO planes (nombre, precio, duracion_dias, activo, stripe_price_id, descripcion) VALUES (?, ?, ?, ?, ?, '')");
                    $stmt->execute([$_POST['nombre'], $_POST['precio'], $_POST['duracion_dias'], $_POST['activo'], $_POST['stripe_price_id']]);
                    $message = "Plan creado.";
                    break;

                // --- ROUTINES & TEMPLATES ---
                case 'create_template':
                    $stmt = $pdo->prepare("INSERT INTO rutinas_plantillas (nombre, descripcion, contenido) VALUES (?, ?, ?)");
                    $stmt->execute([$_POST['nombre'], $_POST['descripcion'], $_POST['contenido']]);
                    $message = "Plantilla de rutina creada.";
                    break;
                case 'update_template':
                    $stmt = $pdo->prepare("UPDATE rutinas_plantillas SET nombre=?, descripcion=?, contenido=? WHERE id_plantilla=?");
                    $stmt->execute([$_POST['nombre'], $_POST['descripcion'], $_POST['contenido'], $id]);
                    $message = "Plantilla actualizada.";
                    break;
                case 'delete_template':
                    $idInt = (int)$id;
                    error_log('[delete_template] id recibido=' . $idInt);
                    $mysqli = self::getMysqli();
                    $stmt = $mysqli->prepare("DELETE FROM rutinas_plantillas WHERE id_plantilla = ?");
                    if (!$stmt) {
                        $err = $mysqli->error ?: 'Error al preparar sentencia';
                        if ($isJson) { json(['success' => false, 'message' => $err], 400); exit; }
                        throw new Exception($err);
                    }
                    $stmt->bind_param('i', $idInt);
                    $ok = $stmt->execute();
                    $affected = $stmt->affected_rows;
                    error_log('[delete_template] affected_rows=' . $affected);
                    $stmt->close();
                    $mysqli->close();
                    if ($isJson) {
                        if ($ok && $affected === 1) {
                            json(['success' => true], 200);
                        } else {
                            json(['success' => false, 'message' => 'No se eliminó ninguna fila'], 200);
                        }
                        exit;
                    }
                    if ($ok && $affected === 1) {
                        $message = "Plantilla eliminada.";
                    } else {
                        throw new Exception("No se eliminó ninguna fila");
                    }
                    break;
                case 'assign_template':
                    self::assignTemplate($pdo, $user, $_POST);
                    $message = "Rutina asignada correctamente.";
                    break;
                case 'delete_routine':
                    self::requireAdmin($user);
                    $stmt = $pdo->prepare("DELETE FROM rutinas WHERE id_rutina = ?");
                    $stmt->execute([$id]);
                    $message = "Rutina eliminada.";
                    break;

                // --- STATISTICS ---
                case 'delete_stat':
                    self::requireAdmin($user);
                    $stmt = $pdo->prepare("DELETE FROM estadisticas WHERE id_estadistica = ?");
                    $stmt->execute([$id]);
                    $message = "Estadística eliminada.";
                    break;

                // --- BITACORA ---
                case 'delete_bitacora':
                    self::requireAdmin($user);
                    $stmt = $pdo->prepare("DELETE FROM bitacora_logs WHERE id_log = ?");
                    $stmt->execute([$id]);
                    $message = "Entrada de bitácora eliminada.";
                    break;

                // --- WEIGHT ---
                case 'delete_weight':
                    self::requireAdmin($user);
                    $stmt = $pdo->prepare("DELETE FROM peso_logs WHERE id_peso = ?");
                    $stmt->execute([$id]);
                    $message = "Registro de peso eliminado.";
                    break;

                // --- PHOTOS ---
                case 'delete_photo':
                    self::requireAdmin($user);
                    // 1. Obtener path
                    $stmt = $pdo->prepare("SELECT foto_path FROM progreso_fotos WHERE id_progreso = ?");
                    $stmt->execute([$id]);
                    $path = $stmt->fetchColumn();
                    
                    // 2. Eliminar registro
                    $stmt = $pdo->prepare("DELETE FROM progreso_fotos WHERE id_progreso = ?");
                    $stmt->execute([$id]);
                    
                    // 3. Eliminar archivo físico
                    if ($path) {
                        $base = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'public' . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'photos';
                        $full = (strpos($path, DIRECTORY_SEPARATOR) !== false && strpos($path, ':') === false)
                            ? $path
                            : ($base . DIRECTORY_SEPARATOR . ltrim($path, '/\\'));
                        if (@is_file($full)) {
                            @unlink($full);
                        }
                    }
                    $message = "Registro de fotos eliminado y archivo borrado.";
                    break;
            }
        } catch (Exception $e) {
            $errorMessage = "Error: " . $e->getMessage();
            $_SESSION['flash'] = ['type' => 'error', 'message' => $errorMessage];
        }

        if ($action === 'diagnose_system') {
            $_SESSION['diagnostic_output'] = self::runDiagnosis($pdo);
        }
        
        if ($message) {
            $_SESSION['flash'] = ['type' => 'success', 'message' => $message];
        }

        if ($isJson) {
            if ($errorMessage) {
                json(['success' => false, 'error' => $errorMessage], 400);
                exit;
            }
            json(['success' => true, 'message' => ($message !== '' ? $message : 'OK'), 'data' => $responseData], 200);
            exit;
        }

        $redirectView = $_POST['redirect_view'] ?? '';
        $redirectTab = $_POST['redirect_tab'] ?? '';

        $redirectUrl = $_SERVER['PHP_SELF'];
        $query = [];
        if ($redirectView !== '') {
            $query['view'] = $redirectView;
        }
        if ($redirectTab !== '') {
            $query['tab'] = $redirectTab;
        }
        if (!empty($query)) {
            $redirectUrl .= '?' . http_build_query($query);
        }

        header("Location: " . $redirectUrl);
        exit;
    }

    private static function getMysqli(): mysqli {
        $host = getenv('DB_HOST') ?: 'localhost';
        $port = (int)(getenv('DB_PORT') ?: 3306);
        $name = getenv('DB_NAME') ?: '';
        $user = getenv('DB_USER') ?: '';
        $pass = getenv('DB_PASS') ?: '';
        $mysqli = mysqli_init();
        if (!$mysqli) {
            throw new Exception("No se pudo inicializar MySQLi");
        }
        $flags = 0;
        if (!@$mysqli->real_connect($host, $user, $pass, $name, $port, null, $flags)) {
            throw new Exception("Conexión MySQLi fallida: " . $mysqli->connect_error);
        }
        @$mysqli->set_charset('utf8mb4');
        return $mysqli;
    }

    private static function createClientsBackupSql($pdo): array {
        $root = dirname(__DIR__);
        $backupDir = $root . DIRECTORY_SEPARATOR . 'backups' . DIRECTORY_SEPARATOR . 'db_clients';
        if (!is_dir($backupDir)) {
            if (!@mkdir($backupDir, 0775, true)) {
                throw new Exception("No se pudo crear la carpeta de respaldos: " . $backupDir);
            }
        }
        $canWrite = is_writable($backupDir);
        if (!$canWrite) {
            $testFile = $backupDir . DIRECTORY_SEPARATOR . '._perm_test_' . uniqid('', true);
            $wrote = @file_put_contents($testFile, 'ok');
            if ($wrote === false) {
                throw new Exception("La carpeta de respaldos no tiene permisos de escritura: " . $backupDir);
            }
            @unlink($testFile);
        }
        $dbName = 'database';
        try {
            $stmtDb = $pdo->query("SELECT DATABASE() AS db");
            $rowDb = $stmtDb->fetch(PDO::FETCH_ASSOC);
            if ($rowDb && isset($rowDb['db']) && $rowDb['db'] !== null) {
                $dbName = (string)$rowDb['db'];
            }
        } catch (Exception $e) {
        }
        $filename = 'backup_clients_' . $dbName . '_' . date('Ymd_His') . '.sql';
        $fullPath = $backupDir . DIRECTORY_SEPARATOR . $filename;
        $tablesWanted = [
            'usuarios',
            'suscripciones',
            'pagos',
            'rutinas',
            'bitacora_logs',
            'peso_logs',
            'progreso_fotos',
            'estadisticas',
            'notificaciones'
        ];
        $tables = [];
        foreach ($tablesWanted as $t) {
            try {
                $stmt = $pdo->query("SHOW TABLES LIKE " . $pdo->quote($t));
                if ($stmt->fetch(PDO::FETCH_NUM) !== false) {
                    $tables[] = $t;
                }
            } catch (Exception $e) {
            }
        }
        if (empty($tables)) {
            throw new Exception("No se encontraron tablas de clientes para exportar.");
        }
        $parts = [];
        $parts[] = "SET FOREIGN_KEY_CHECKS=0;";
        $counts = [];
        foreach ($tables as $table) {
            $safeTable = str_replace("`", "``", $table);
            try {
                $stmtCreate = $pdo->query("SHOW CREATE TABLE `" . $safeTable . "`");
                $rowCreate = $stmtCreate->fetch(PDO::FETCH_ASSOC);
                $createSql = $rowCreate && isset($rowCreate['Create Table']) ? (string)$rowCreate['Create Table'] : '';
                if ($createSql !== '') {
                    $parts[] = "DROP TABLE IF EXISTS `" . $safeTable . "`;";
                    $parts[] = $createSql . ";";
                }
            } catch (Exception $e) {
            }
            $rows = [];
            try {
                $stmtData = $pdo->query("SELECT * FROM `" . $safeTable . "`");
                $rows = $stmtData->fetchAll(PDO::FETCH_ASSOC);
            } catch (Exception $e) {
                $rows = [];
            }
            $counts[$table] = is_array($rows) ? count($rows) : 0;
            foreach ($rows as $row) {
                $cols = array_keys($row);
                $colSql = "`" . implode("`,`", array_map(function($c){ return str_replace("`","``",$c); }, $cols)) . "`";
                $vals = [];
                foreach ($cols as $c) {
                    $v = $row[$c];
                    if ($v === null) {
                        $vals[] = 'NULL';
                    } elseif (is_int($v) || is_float($v) || (is_string($v) && is_numeric($v))) {
                        $vals[] = (string)$v;
                    } else {
                        $vals[] = $pdo->quote((string)$v);
                    }
                }
                $parts[] = "INSERT INTO `" . $safeTable . "` (" . $colSql . ") VALUES (" . implode(',', $vals) . ");";
            }
            $parts[] = "";
        }
        $parts[] = "SET FOREIGN_KEY_CHECKS=1;";
        $sql = implode("\n", $parts);
        $free = @disk_free_space($backupDir);
        if ($free !== false && $free < (strlen($sql) + 1048576)) {
            throw new Exception("Espacio insuficiente en disco para escribir el respaldo.");
        }
        $w = @file_put_contents($fullPath, $sql);
        if ($w === false) {
            throw new Exception("No se pudo escribir el archivo de respaldo.");
        }
        $sizeBytes = @filesize($fullPath);
        if ($sizeBytes === false) {
            $sizeBytes = strlen($sql);
        }
        $fileContent = @file_get_contents($fullPath);
        $issues = [];
        $valid = is_string($fileContent) && $sizeBytes > 0;
        if ($valid) {
            foreach ($tables as $t) {
                $safe = str_replace("`","``",$t);
                $countInserts = substr_count($fileContent, "INSERT INTO `" . $safe . "`");
                if ($countInserts !== ($counts[$t] ?? 0)) {
                    $issues[] = "Conteo inconsistente para " . $t;
                }
            }
        } else {
            $issues[] = "Lectura de archivo fallida";
        }
        $ok = $valid && empty($issues);
        return [$fullPath, $filename, $sizeBytes, ['ok' => $ok, 'issues' => $issues, 'tables' => $counts]];
    }

    private static function requireAdmin(array $user): void {
        if (($user['rol'] ?? 'user') !== 'admin') {
            throw new Exception("Solo un administrador puede ejecutar esta acción.");
        }
    }

    private static function assignTemplate($pdo, $user, $post) {
        $stmtTpl = $pdo->prepare("SELECT * FROM rutinas_plantillas WHERE id_plantilla = ?");
        $stmtTpl->execute([$post['id_plantilla']]);
        $tpl = $stmtTpl->fetch(PDO::FETCH_ASSOC);
        
        if ($tpl) {
            $content = json_decode($tpl['contenido'], true);
            
            if (isset($content['dias']) && is_array($content['dias'])) {
                $stmtIns = $pdo->prepare("INSERT INTO rutinas (id_usuario, id_coach, nombre, descripcion, contenido) VALUES (?, ?, ?, ?, ?)");
                
                    foreach ($content['dias'] as $day) {
                        $routineName = $tpl['nombre'] . ' - ' . ($day['nombre'] ?? 'Día ' . ($day['dia'] ?? ''));
                        $routineDesc = $tpl['descripcion']; 
                        
                        $ejerciciosRaw = is_array($day['ejercicios'] ?? null) ? $day['ejercicios'] : [];
                        $routineExercises = [];
                        foreach ($ejerciciosRaw as $ex) {
                            $routineExercises[] = [
                                'musculo' => $ex['musculo'] ?? '',
                                'ejercicio' => $ex['ejercicio'] ?? ($ex['nombre'] ?? ''),
                                'tech_slug' => $ex['tech_slug'] ?? '',
                                'series' => $ex['series'] ?? '',
                                'repeticiones' => $ex['reps'] ?? ($ex['repeticiones'] ?? ''),
                                'peso' => $ex['peso'] ?? '',
                                'descanso' => $ex['descanso'] ?? '',
                                'rpe' => $ex['rpe'] ?? ($ex['rpe_plan'] ?? '')
                            ];
                        }
                        $routineContent = json_encode($routineExercises);
                    
                    $stmtIns->execute([
                        $post['id_usuario'],
                        $user['id_usuario'],
                        $routineName,
                        $routineDesc,
                        $routineContent
                    ]);
                }
            } else {
                $stmtIns = $pdo->prepare("INSERT INTO rutinas (id_usuario, id_coach, nombre, descripcion, contenido) VALUES (?, ?, ?, ?, ?)");
                
                $ejerciciosRaw = [];
                if (is_array($content)) {
                    $ejerciciosRaw = $content;
                }
                
                if (!empty($ejerciciosRaw)) {
                    $routineExercises = [];
                    foreach ($ejerciciosRaw as $ex) {
                        $routineExercises[] = [
                            'musculo' => $ex['musculo'] ?? '',
                            'ejercicio' => $ex['ejercicio'] ?? ($ex['nombre'] ?? ''),
                            'tech_slug' => $ex['tech_slug'] ?? '',
                            'series' => $ex['series'] ?? '',
                            'repeticiones' => $ex['reps'] ?? ($ex['repeticiones'] ?? ''),
                            'peso' => $ex['peso'] ?? '',
                            'descanso' => $ex['descanso'] ?? '',
                            'rpe' => $ex['rpe'] ?? ($ex['rpe_plan'] ?? '')
                        ];
                    }
                    $encoded = json_encode($routineExercises);
                } else {
                    $encoded = $tpl['contenido'];
                }
                
                $stmtIns->execute([$post['id_usuario'], $user['id_usuario'], $tpl['nombre'], $tpl['descripcion'], $encoded]);
            }

            Notification::enqueue([
                'target_user_id' => (int)$post['id_usuario'],
                'event_type' => 'routine_assigned',
                'priority' => 'info',
                'payload' => [
                    'routine_name' => $tpl['nombre'],
                    'date' => date('d/m/Y')
                ],
                'channels' => ['in_app']
            ]);
            Notification::processPending(10);
        } else {
            throw new Exception("Plantilla no encontrada.");
        }
    }

    private static function runMigrations($pdo) {
        // 1. Fix 'usuarios' table ENUM
        try {
            $pdo->exec("ALTER TABLE usuarios MODIFY COLUMN rol ENUM('user','admin','coach') NOT NULL DEFAULT 'user'");
        } catch (Exception $e) { /* Ignore if exists */ }

        // Create Tables
        $tables = [
            "rutinas_plantillas" => "CREATE TABLE IF NOT EXISTS rutinas_plantillas (
                  id_plantilla    INT UNSIGNED NOT NULL AUTO_INCREMENT,
                  nombre          VARCHAR(150) NOT NULL,
                  descripcion     TEXT NULL,
                  contenido       JSON NOT NULL,
                  fecha_creacion  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                  PRIMARY KEY (id_plantilla)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
            "notificaciones" => "CREATE TABLE IF NOT EXISTS notificaciones (
                  id_notificacion INT UNSIGNED NOT NULL AUTO_INCREMENT,
                  id_usuario      INT UNSIGNED NOT NULL,
                  tipo            VARCHAR(20) NOT NULL DEFAULT 'info',
                  mensaje         TEXT NOT NULL,
                  leido           TINYINT(1) NOT NULL DEFAULT 0,
                  fecha_creacion  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                  PRIMARY KEY (id_notificacion),
                  CONSTRAINT fk_notif_usuario FOREIGN KEY (id_usuario) REFERENCES usuarios(id_usuario) ON DELETE CASCADE ON UPDATE CASCADE
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
             // ... Add other tables here if needed, keeping it concise for now as this is a migration helper
        ];
        
        foreach($tables as $sql) {
            $pdo->exec($sql);
        }
        
        // Ensure folders exist
        $path = __DIR__ . '/../public/uploads/photos/';
        if (!is_dir($path)) mkdir($path, 0777, true);
    }

    private static function outputBackup($pdo): void {
        $json = self::generateBackupJson($pdo);
        $dbName = 'database';
        try {
            $stmtDb = $pdo->query("SELECT DATABASE() AS db");
            $rowDb = $stmtDb->fetch(PDO::FETCH_ASSOC);
            if ($rowDb && isset($rowDb['db']) && $rowDb['db'] !== null) {
                $dbName = (string)$rowDb['db'];
            }
        } catch (Exception $e) {
        }

        $filename = 'backup_' . $dbName . '_' . date('Ymd_His') . '.json';

        if (function_exists('ob_get_level') && ob_get_level() > 0) {
            ob_clean();
        }

        header('Content-Type: application/json; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
        header('Pragma: no-cache');

        echo $json;
    }

    private static function generateBackupJson($pdo): string {
        $dbName = 'database';
        try {
            $stmtDb = $pdo->query("SELECT DATABASE() AS db");
            $rowDb = $stmtDb->fetch(PDO::FETCH_ASSOC);
            if ($rowDb && isset($rowDb['db']) && $rowDb['db'] !== null) {
                $dbName = (string)$rowDb['db'];
            }
        } catch (Exception $e) {
        }

        $tables = [];
        $data = [];

        try {
            $stmtTables = $pdo->query("SHOW TABLES");
            $tables = $stmtTables->fetchAll(PDO::FETCH_COLUMN);
        } catch (Exception $e) {
            throw new Exception("No se pudieron obtener las tablas para el backup.");
        }

        foreach ($tables as $table) {
            if (!is_string($table) || $table === '') {
                continue;
            }
            try {
                $stmt = $pdo->query("SELECT * FROM `" . str_replace("`", "``", $table) . "`");
                $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
                $data[$table] = $rows;
            } catch (Exception $e) {
                $data[$table] = ['error' => $e->getMessage()];
            }
        }

        $backup = [
            'generated_at' => date('c'),
            'database' => $dbName,
            'tables' => self::sanitizeForJson($data)
        ];

        $opts = JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE;
        if (defined('JSON_INVALID_UTF8_SUBSTITUTE')) {
            $opts |= JSON_INVALID_UTF8_SUBSTITUTE;
        } elseif (defined('JSON_INVALID_UTF8_IGNORE')) {
            $opts |= JSON_INVALID_UTF8_IGNORE;
        }
        if (defined('JSON_PARTIAL_OUTPUT_ON_ERROR')) {
            $opts |= JSON_PARTIAL_OUTPUT_ON_ERROR;
        }
        $json = json_encode($backup, $opts);
        if ($json === false) {
            throw new Exception("No se pudo serializar el backup.");
        }
        return $json;
    }

    private static function sanitizeForJson($value) {
        if (is_array($value)) {
            foreach ($value as $k => $v) {
                $value[$k] = self::sanitizeForJson($v);
            }
            return $value;
        }
        if (is_object($value)) {
            $value = (array)$value;
            return self::sanitizeForJson($value);
        }
        if (is_resource($value)) {
            return null;
        }
        if (is_string($value)) {
            $enc = function_exists('mb_detect_encoding') ? mb_detect_encoding($value, ['UTF-8','ISO-8859-1','Windows-1252'], true) : 'UTF-8';
            if ($enc && $enc !== 'UTF-8' && function_exists('mb_convert_encoding')) {
                $value = mb_convert_encoding($value, 'UTF-8', $enc);
            }
            if (!self::isValidUtf8($value) && function_exists('iconv')) {
                $converted = @iconv('UTF-8', 'UTF-8//IGNORE', $value);
                if ($converted !== false) {
                    $value = $converted;
                }
            }
            return $value;
        }
        return $value;
    }

    private static function isValidUtf8($s): bool {
        if (!is_string($s)) return true;
        return (bool)preg_match('//u', $s);
    }

    private static function outputSiteBackup($pdo): void {
        if (!class_exists('ZipArchive')) {
            self::outputSiteBackupTar($pdo);
            return;
        }

        $root = dirname(__DIR__);
        $dbName = 'site';
        try {
            $stmtDb = $pdo->query("SELECT DATABASE() AS db");
            $rowDb = $stmtDb->fetch(PDO::FETCH_ASSOC);
            if ($rowDb && isset($rowDb['db']) && $rowDb['db'] !== null) {
                $dbName = (string)$rowDb['db'];
            }
        } catch (Exception $e) {
        }

        $tmpBase = tempnam(sys_get_temp_dir(), 'site_backup_');
        $zipPath = $tmpBase . '.zip';
        @unlink($tmpBase);

        $zip = new ZipArchive();
        $res = $zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        if ($res !== true) {
            throw new Exception("No se pudo crear el archivo ZIP de respaldo.");
        }

        $includeDirs = ['config', 'controllers', 'models', 'public', 'database'];
        $excludeNames = ['.git', 'node_modules', 'vendor', '.idea', '.vscode', 'backups'];

        foreach ($includeDirs as $dir) {
            $full = $root . DIRECTORY_SEPARATOR . $dir;
            if (!is_dir($full)) {
                continue;
            }
            $iterator = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($full, FilesystemIterator::SKIP_DOTS),
                RecursiveIteratorIterator::SELF_FIRST
            );
            foreach ($iterator as $fileInfo) {
                $pathName = $fileInfo->getPathname();
                $relPath = str_replace($root . DIRECTORY_SEPARATOR, '', $pathName);
                $skip = false;
                foreach ($excludeNames as $ex) {
                    if (stripos($relPath, $ex) !== false) {
                        $skip = true;
                        break;
                    }
                }
                if ($skip) {
                    continue;
                }
                if ($fileInfo->isFile()) {
                    $zip->addFile($pathName, str_replace(DIRECTORY_SEPARATOR, '/', $relPath));
                }
            }
        }

        $rootScan = @scandir($root) ?: [];
        foreach ($rootScan as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }
            $full = $root . DIRECTORY_SEPARATOR . $entry;
            if (is_file($full)) {
                $ext = pathinfo($entry, PATHINFO_EXTENSION);
                if (in_array(strtolower($ext), ['php', 'html', 'css', 'js'], true)) {
                    $zip->addFile($full, $entry);
                }
            }
        }

        $dbJson = self::generateBackupJson($pdo);
        $zip->addFromString('db/backup.json', $dbJson);

        $zip->close();

        $filename = 'site_backup_' . $dbName . '_' . date('Ymd_His') . '.zip';

        if (function_exists('ob_get_level') && ob_get_level() > 0) {
            ob_clean();
        }
        header('Content-Type: application/zip');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
        header('Pragma: no-cache');
        readfile($zipPath);
        @unlink($zipPath);
    }

    private static function outputSiteBackupTar($pdo): void {
        if (!class_exists('PharData')) {
            throw new Exception("No hay soporte para crear archivos (ZipArchive ni PharData). Habilita ZipArchive o Phar.");
        }

        $root = dirname(__DIR__);
        $dbName = 'site';
        try {
            $stmtDb = $pdo->query("SELECT DATABASE() AS db");
            $rowDb = $stmtDb->fetch(PDO::FETCH_ASSOC);
            if ($rowDb && isset($rowDb['db']) && $rowDb['db'] !== null) {
                $dbName = (string)$rowDb['db'];
            }
        } catch (Exception $e) {
        }

        $tmpBase = tempnam(sys_get_temp_dir(), 'site_backup_');
        $tarPath = $tmpBase . '.tar';
        @unlink($tmpBase);

        try {
            $tar = new PharData($tarPath);
        } catch (Exception $e) {
            throw new Exception("No se pudo crear el archivo TAR de respaldo: " . $e->getMessage());
        }

        $includeDirs = ['config', 'controllers', 'models', 'public', 'database'];
        $excludeNames = ['.git', 'node_modules', 'vendor', '.idea', '.vscode', 'backups'];

        foreach ($includeDirs as $dir) {
            $full = $root . DIRECTORY_SEPARATOR . $dir;
            if (!is_dir($full)) {
                continue;
            }
            $iterator = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($full, FilesystemIterator::SKIP_DOTS),
                RecursiveIteratorIterator::SELF_FIRST
            );
            foreach ($iterator as $fileInfo) {
                $pathName = $fileInfo->getPathname();
                $relPath = str_replace($root . DIRECTORY_SEPARATOR, '', $pathName);
                $skip = false;
                foreach ($excludeNames as $ex) {
                    if (stripos($relPath, $ex) !== false) {
                        $skip = true;
                        break;
                    }
                }
                if ($skip) {
                    continue;
                }
                if ($fileInfo->isFile()) {
                    $tar->addFile($pathName, str_replace(DIRECTORY_SEPARATOR, '/', $relPath));
                }
            }
        }

        $rootScan = @scandir($root) ?: [];
        foreach ($rootScan as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }
            $full = $root . DIRECTORY_SEPARATOR . $entry;
            if (is_file($full)) {
                $ext = pathinfo($entry, PATHINFO_EXTENSION);
                if (in_array(strtolower($ext), ['php', 'html', 'css', 'js'], true)) {
                    $tar->addFile($full, $entry);
                }
            }
        }

        $dbJson = self::generateBackupJson($pdo);
        $tar->addFromString('db/backup.json', $dbJson);

        try {
            $tarGzPath = $tar->compress(Phar::GZ)->getPath();
        } catch (Exception $e) {
            throw new Exception("No se pudo comprimir el TAR a GZIP: " . $e->getMessage());
        }

        $filename = 'site_backup_' . $dbName . '_' . date('Ymd_His') . '.tar.gz';

        if (function_exists('ob_get_level') && ob_get_level() > 0) {
            ob_clean();
        }
        header('Content-Type: application/gzip');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
        header('Pragma: no-cache');
        readfile($tarGzPath);
        @unlink($tarPath);
        @unlink($tarGzPath);
    }

    private static function ensureSiteBackupTable($pdo): void {
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS site_backups (
              id INT UNSIGNED NOT NULL AUTO_INCREMENT,
              filename VARCHAR(255) NOT NULL,
              format VARCHAR(20) NOT NULL,
              size_bytes BIGINT UNSIGNED NOT NULL,
              app_env VARCHAR(50) NOT NULL,
              created_at DATETIME NOT NULL,
              data LONGBLOB NOT NULL,
              PRIMARY KEY (id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");
    }

    private static function generateSiteArchiveBuffer($pdo): array {
        $root = dirname(__DIR__);
        $dbName = 'site';
        try {
            $stmtDb = $pdo->query("SELECT DATABASE() AS db");
            $rowDb = $stmtDb->fetch(PDO::FETCH_ASSOC);
            if ($rowDb && isset($rowDb['db']) && $rowDb['db'] !== null) {
                $dbName = (string)$rowDb['db'];
            }
        } catch (Exception $e) {
        }

        if (class_exists('ZipArchive')) {
            $tmpBase = tempnam(sys_get_temp_dir(), 'site_backup_');
            $zipPath = $tmpBase . '.zip';
            @unlink($tmpBase);
            $zip = new ZipArchive();
            $res = $zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE);
            if ($res !== true) {
                throw new Exception("No se pudo crear el archivo ZIP de respaldo.");
            }
            $includeDirs = ['config', 'controllers', 'models', 'public', 'database'];
            $excludeNames = ['.git', 'node_modules', 'vendor', '.idea', '.vscode', 'backups'];
            foreach ($includeDirs as $dir) {
                $full = $root . DIRECTORY_SEPARATOR . $dir;
                if (!is_dir($full)) continue;
                $iterator = new RecursiveIteratorIterator(
                    new RecursiveDirectoryIterator($full, FilesystemIterator::SKIP_DOTS),
                    RecursiveIteratorIterator::SELF_FIRST
                );
                foreach ($iterator as $fileInfo) {
                    $pathName = $fileInfo->getPathname();
                    $relPath = str_replace($root . DIRECTORY_SEPARATOR, '', $pathName);
                    $skip = false;
                    foreach ($excludeNames as $ex) {
                        if (stripos($relPath, $ex) !== false) { $skip = true; break; }
                    }
                    if ($skip) continue;
                    if ($fileInfo->isFile()) {
                        $zip->addFile($pathName, str_replace(DIRECTORY_SEPARATOR, '/', $relPath));
                    }
                }
            }
            $rootScan = @scandir($root) ?: [];
            foreach ($rootScan as $entry) {
                if ($entry === '.' || $entry === '..') continue;
                $full = $root . DIRECTORY_SEPARATOR . $entry;
                if (is_file($full)) {
                    $ext = pathinfo($entry, PATHINFO_EXTENSION);
                    if (in_array(strtolower($ext), ['php', 'html', 'css', 'js'], true)) {
                        $zip->addFile($full, $entry);
                    }
                }
            }
            $dbJson = self::generateBackupJson($pdo);
            $zip->addFromString('db/backup.json', $dbJson);
            $zip->close();
            $buf = file_get_contents($zipPath);
            @unlink($zipPath);
            if ($buf === false) throw new Exception("No se pudo leer el ZIP generado.");
            $filename = 'site_backup_' . $dbName . '_' . date('Ymd_His') . '.zip';
            return [$buf, $filename, 'application/zip', 'zip'];
        } else {
            if (!class_exists('PharData')) {
                throw new Exception("No hay soporte de compresión para generar el respaldo.");
            }
            $tmpBase = tempnam(sys_get_temp_dir(), 'site_backup_');
            $tarPath = $tmpBase . '.tar';
            @unlink($tmpBase);
            $tar = new PharData($tarPath);
            $includeDirs = ['config', 'controllers', 'models', 'public', 'database'];
            $excludeNames = ['.git', 'node_modules', 'vendor', '.idea', '.vscode', 'backups'];
            foreach ($includeDirs as $dir) {
                $full = $root . DIRECTORY_SEPARATOR . $dir;
                if (!is_dir($full)) continue;
                $iterator = new RecursiveIteratorIterator(
                    new RecursiveDirectoryIterator($full, FilesystemIterator::SKIP_DOTS),
                    RecursiveIteratorIterator::SELF_FIRST
                );
                foreach ($iterator as $fileInfo) {
                    $pathName = $fileInfo->getPathname();
                    $relPath = str_replace($root . DIRECTORY_SEPARATOR, '', $pathName);
                    $skip = false;
                    foreach ($excludeNames as $ex) {
                        if (stripos($relPath, $ex) !== false) { $skip = true; break; }
                    }
                    if ($skip) continue;
                    if ($fileInfo->isFile()) {
                        $tar->addFile($pathName, str_replace(DIRECTORY_SEPARATOR, '/', $relPath));
                    }
                }
            }
            $rootScan = @scandir($root) ?: [];
            foreach ($rootScan as $entry) {
                if ($entry === '.' || $entry === '..') continue;
                $full = $root . DIRECTORY_SEPARATOR . $entry;
                if (is_file($full)) {
                    $ext = pathinfo($entry, PATHINFO_EXTENSION);
                    if (in_array(strtolower($ext), ['php', 'html', 'css', 'js'], true)) {
                        $tar->addFile($full, $entry);
                    }
                }
            }
            $dbJson = self::generateBackupJson($pdo);
            $tar->addFromString('db/backup.json', $dbJson);
            $tarGzPath = $tar->compress(Phar::GZ)->getPath();
            $buf = file_get_contents($tarGzPath);
            @unlink($tarPath);
            @unlink($tarGzPath);
            if ($buf === false) throw new Exception("No se pudo leer el TAR.GZ generado.");
            $filename = 'site_backup_' . $dbName . '_' . date('Ymd_His') . '.tar.gz';
            return [$buf, $filename, 'application/gzip', 'tar.gz'];
        }
    }

    private static function restoreSiteBackup($pdo, int $id, bool $restoreDb): void {
        $stmt = $pdo->prepare("SELECT filename, format, data FROM site_backups WHERE id = ?");
        $stmt->execute([$id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$row) {
            throw new Exception("Respaldo no encontrado.");
        }
        $format = strtolower($row['format'] ?? 'zip');
        $root = dirname(__DIR__);

        $tmpBase = tempnam(sys_get_temp_dir(), 'restore_');
        $archivePath = $tmpBase . (($format === 'tar.gz') ? '.tar.gz' : '.zip');
        @unlink($tmpBase);
        file_put_contents($archivePath, $row['data']);

        if ($format === 'zip') {
            if (!class_exists('ZipArchive')) {
                throw new Exception("ZipArchive no está disponible para restaurar este respaldo.");
            }
            $zip = new ZipArchive();
            if ($zip->open($archivePath) !== true) {
                throw new Exception("No se pudo abrir el ZIP del respaldo.");
            }
            $zip->extractTo($root);
            $zip->close();
        } else {
            if (!class_exists('PharData')) {
                throw new Exception("PharData no está disponible para restaurar este respaldo.");
            }
            $tarGz = new PharData($archivePath);
            $tarPath = preg_replace('/\.gz$/', '', $archivePath);
            $tarGz->decompress(); // creates .tar
            $tar = new PharData($tarPath);
            $tar->extractTo($root);
            @unlink($tarPath);
        }

        @unlink($archivePath);

        if ($restoreDb) {
            $backupJsonPath = $root . DIRECTORY_SEPARATOR . 'db' . DIRECTORY_SEPARATOR . 'backup.json';
            if (!is_file($backupJsonPath)) {
                throw new Exception("No se encontró db/backup.json dentro del respaldo para restaurar la base de datos.");
            }
            $json = file_get_contents($backupJsonPath);
            self::importBackupJson($pdo, (string)$json);
        }
    }

    private static function importBackupJson($pdo, string $json): void {
        $data = json_decode($json, true);
        if (!is_array($data) || !isset($data['tables']) || !is_array($data['tables'])) {
            throw new Exception("Formato de backup.json inválido.");
        }
        $tables = $data['tables'];
        $pdo->exec("SET FOREIGN_KEY_CHECKS=0");
        foreach ($tables as $tableName => $rows) {
            if (!is_string($tableName) || $tableName === '') continue;
            if (!is_array($rows)) continue;
            try {
                $pdo->exec("TRUNCATE TABLE `" . str_replace("`", "``", $tableName) . "`");
            } catch (Exception $e) {
                continue;
            }
            foreach ($rows as $row) {
                if (!is_array($row)) continue;
                $cols = array_keys($row);
                $placeholders = implode(',', array_fill(0, count($cols), '?'));
                $sql = "INSERT INTO `" . str_replace("`", "``", $tableName) . "` (`" . implode("`,`", array_map(function($c){ return str_replace("`","``",$c); }, $cols)) . "`) VALUES ($placeholders)";
                $stmt = $pdo->prepare($sql);
                $stmt->execute(array_values($row));
            }
        }
        $pdo->exec("SET FOREIGN_KEY_CHECKS=1");
    }

    private static function notifyUser($pdo, int $userId, string $type, string $message): void {
        try {
            $stmt = $pdo->prepare("INSERT INTO notificaciones (id_usuario, tipo, mensaje) VALUES (?, ?, ?)");
            $stmt->execute([$userId, $type, $message]);
        } catch (Exception $e) {
        }
    }

    private static function runDiagnosis($pdo) {
        ob_start();
        $ok = 0; $warn = 0; $fail = 0;
        echo "<div class='diagnosis-result' style='background:#111; padding:20px; border:1px solid #333; margin-bottom:20px;'>";
        echo "<h3 style='margin-top:0; color:#fdb931;'>Diagnóstico de Sistema</h3>";
        echo "<p style='color:#aaa; font-size:12px; margin:4px 0 12px 0;'>Fecha: " . date('d/m/Y H:i:s') . " (hora del servidor)</p>";
        
        $env = getenv('APP_ENV') ?: 'production';
        echo "<div style='display:grid; grid-template-columns: repeat(3,minmax(0,1fr)); gap:10px; margin-bottom:12px;'>";
        echo "<div style='background:#0a0a0a;border:1px solid #222;padding:10px;'><div style='color:#888;font-size:12px;'>Entorno</div><div style='font-weight:600;color:#eee'>" . htmlspecialchars($env, ENT_QUOTES, 'UTF-8') . "</div></div>";
        try {
            $dbName = $pdo->query("SELECT DATABASE() AS db")->fetch(PDO::FETCH_ASSOC)['db'] ?? null;
            echo "<div style='background:#0a0a0a;border:1px solid #222;padding:10px;'><div style='color:#888;font-size:12px;'>Base de datos</div><div style='font-weight:600;color:#eee'>" . htmlspecialchars((string)$dbName, ENT_QUOTES, 'UTF-8') . "</div></div>";
            if ($dbName) $ok++; else $warn++;
        } catch (Exception $e) {
            echo "<div style='background:#0a0a0a;border:1px solid #222;padding:10px;'><div style='color:#888;font-size:12px;'>Base de datos</div><div style='font-weight:600;color:#ef4444'>Error</div></div>";
            $fail++;
        }
        $root = dirname(__DIR__);
        $publicPath = $root . DIRECTORY_SEPARATOR . 'public';
        $htaccessPath = $publicPath . DIRECTORY_SEPARATOR . '.htaccess';
        $htOk = is_file($htaccessPath);
        $htContent = $htOk ? @file_get_contents($htaccessPath) : '';
        $hasRewrite = $htOk && (stripos($htContent, 'RewriteEngine') !== false);
        echo "<div style='background:#0a0a0a;border:1px solid #222;padding:10px;'><div style='color:#888;font-size:12px;'>.htaccess</div><div style='font-weight:600;" . ($htOk ? "color:#10b981" : "color:#ef4444") . "'>" . ($htOk ? "Presente" : "Falta") . "</div></div>";
        if ($htOk) $ok++; else $warn++;
        echo "</div>";
        
        echo "<h4 style='margin:10px 0;'>Carpetas</h4>";
        $dirs = [
            'uploads' => $publicPath . DIRECTORY_SEPARATOR . 'uploads',
            'uploads/photos' => $publicPath . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'photos',
            'api' => $publicPath . DIRECTORY_SEPARATOR . 'api',
            'pages_user' => $root . DIRECTORY_SEPARATOR . 'pages' . DIRECTORY_SEPARATOR . 'user'
        ];
        echo "<div style='display:grid; grid-template-columns: repeat(2,minmax(0,1fr)); gap:10px;'>";
        $issues = [];
        foreach ($dirs as $label => $p) {
            $exists = is_dir($p);
            $writable = $exists && is_writable($p);
            $testMsg = '';
            if ($label === 'uploads/photos' && $exists) {
                $tmp = $p . DIRECTORY_SEPARATOR . '.__diag_test_' . uniqid('', true);
                $writeOk = @file_put_contents($tmp, 'ok') !== false;
                if ($writeOk) {
                    @unlink($tmp);
                    $testMsg = "<span style='color:#10b981'>escritura OK</span>";
                } else {
                    $testMsg = "<span style='color:#ef4444'>escritura fallida</span>";
                }
                $writable = $writable && ($testMsg !== '');
            }
            $status = $exists ? ($writable ? 'OK' : 'RO') : 'NO';
            if ($status === 'OK') $ok++; elseif ($status === 'RO') $warn++; else $fail++;
            echo "<div style='background:#0a0a0a;border:1px solid #222;padding:10px;'>";
            echo "<div style='color:#888;font-size:12px;'>" . htmlspecialchars($label, ENT_QUOTES, 'UTF-8') . "</div>";
            echo "<div style='font-weight:600;color:" . ($status==='OK'?'#10b981':($status==='RO'?'#f97316':'#ef4444')) . "'>" . $status . "</div>";
            echo "<div style='color:#888;font-size:12px;word-break:break-all;'><code>" . htmlspecialchars($p, ENT_QUOTES, 'UTF-8') . "</code></div>";
            if ($testMsg !== '') echo "<div style='color:#888;font-size:12px;'>" . $testMsg . "</div>";
            if ($status === 'NO') {
                $issues[] = ['type'=>'fail','label'=>$label,'detail'=>"La carpeta no existe: " . $p, 'fix'=>$label==='uploads'?'mkdir_uploads':($label==='uploads/photos'?'mkdir_uploads_photos':($label==='pages_user'?'mkdir_pages_user':null))];
            } elseif ($status === 'RO') {
                $issues[] = ['type'=>'warn','label'=>$label,'detail'=>"La carpeta existe pero no tiene permisos de escritura: " . $p, 'fix'=>$label==='uploads/photos'?'perm_photos_try':null];
            }
            echo "</div>";
        }
        echo "</div>";
        
        echo "<h4 style='margin:16px 0 6px 0;'>Tablas clave</h4>";
        $tables = [
            'usuarios','suscripciones','pagos','planes',
            'logros','logros_usuario','estadisticas_usuario',
            'rutinas','rutinas_plantillas','bitacora_logs',
            'peso_logs','progreso_fotos','notificaciones',
            'api_tokens','refresh_tokens','estadisticas'
        ];
        echo "<div style='display:grid; grid-template-columns: repeat(3,minmax(0,1fr)); gap:10px;'>";
        foreach ($tables as $t) {
            try {
                $exists = $pdo->query("SHOW TABLES LIKE " . $pdo->quote($t))->fetch(PDO::FETCH_NUM) !== false;
                $color = $exists ? '#10b981' : '#f97316';
                $icon = $exists ? '✅' : '⚠️';
                echo "<div style='background:#0a0a0a;border:1px solid #222;padding:10px;color:#ccc'><div style='font-weight:600;color:" . $color . "'>$icon $t</div></div>";
                if ($exists) { $ok++; } else { $warn++; $issues[] = ['type'=>'warn','label'=>"tabla:$t",'detail'=>"Falta la tabla " . $t . "."]; }
            } catch (Exception $e) {
                echo "<div style='background:#0a0a0a;border:1px solid #222;padding:10px;color:#ccc'><div style='font-weight:600;color:#ef4444'>❌ $t</div><div style='color:#888;font-size:12px;'>" . htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8') . "</div></div>";
                $fail++;
                $issues[] = ['type'=>'fail','label'=>"tabla:$t",'detail'=>"Error al consultar la tabla " . $t . ": " . $e->getMessage()];
            }
        }
        echo "</div>";
        
        echo "<h4 style='margin:16px 0 6px 0;'>Índices</h4>";
        try {
            $idxStmt = $pdo->query("SHOW INDEX FROM usuarios WHERE Column_name='access_key_code'");
            $idxRows = $idxStmt->fetchAll(PDO::FETCH_ASSOC);
            $hasUniqueAK = false;
            foreach ($idxRows as $r) {
                if (isset($r['Non_unique']) && (int)$r['Non_unique'] === 0) { $hasUniqueAK = true; break; }
            }
            $color = $hasUniqueAK ? '#10b981' : '#f97316';
            $icon = $hasUniqueAK ? '✅' : '⚠️';
            echo "<div style='background:#0a0a0a;border:1px solid #222;padding:10px;color:#ccc'><div style='font-weight:600;color:" . $color . "'>$icon usuarios.access_key_code único</div></div>";
            if ($hasUniqueAK) { $ok++; } else { $warn++; $issues[] = ['type'=>'warn','label'=>'indice:access_key_code','detail'=>"Falta índice único en usuarios.access_key_code."]; }
        } catch (Exception $e) {
            echo "<div style='background:#0a0a0a;border:1px solid #222;padding:10px;color:#ccc'><div style='font-weight:600;color:#ef4444'>❌ índice access_key_code</div><div style='color:#888;font-size:12px;'>" . htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8') . "</div></div>";
            $fail++;
            $issues[] = ['type'=>'fail','label'=>'indice:access_key_code','detail'=>"Error al consultar índice access_key_code: " . $e->getMessage()];
        }
        
        echo "<h4 style='margin:16px 0 6px 0;'>Rewrites</h4>";
        $rwMsg = '';
        if ($htOk) {
            $rwMsg = ($hasRewrite ? "<span style='color:#10b981'>Rewrite activo</span>" : "<span style='color:#f97316'>Rewrite no detectado</span>");
            if ($hasRewrite) { $ok++; } else { $warn++; $issues[] = ['type'=>'warn','label'=>'rewrite','detail'=>"RewriteEngine no detectado en .htaccess.", 'fix'=>'ensure_htaccess_rules']; }
        } else {
            $rwMsg = "<span style='color:#f97316'>Sin .htaccess</span>";
            $warn++;
            $issues[] = ['type'=>'fail','label'=>'.htaccess','detail'=>".htaccess ausente en " . $htaccessPath, 'fix'=>'create_htaccess'];
        }
        echo "<div style='background:#0a0a0a;border:1px solid #222;padding:10px;color:#ccc'>" . $rwMsg . "</div>";
        
        $total = $ok + $warn + $fail;
        echo "<div style='margin-top:16px; display:flex; gap:10px; flex-wrap:wrap;'>";
        echo "<span class='badge badge-green'>OK: " . $ok . "</span>";
        echo "<span class='badge badge-yellow'>Avisos: " . $warn . "</span>";
        echo "<span class='badge badge-red'>Fallos: " . $fail . "</span>";
        echo "<span class='badge badge-gray'>Cheques: " . $total . "</span>";
        echo "</div>";
        
        echo "<h4 style='margin:16px 0 6px 0;'>Bitácora</h4>";
        if (empty($issues)) {
            echo "<div style='color:#10b981'>Sin avisos ni fallos.</div>";
        } else {
            echo "<div style='display:grid; grid-template-columns: repeat(1,minmax(0,1fr)); gap:10px;'>";
            foreach ($issues as $it) {
                $color = $it['type']==='fail' ? '#ef4444' : '#f97316';
                echo "<div style='background:#0a0a0a;border:1px solid #222;padding:10px;'>";
                echo "<div style='font-weight:600;color:" . $color . "'>" . htmlspecialchars($it['label'], ENT_QUOTES, 'UTF-8') . "</div>";
                echo "<div style='color:#ccc; font-size:12px; margin:6px 0;'>" . htmlspecialchars($it['detail'], ENT_QUOTES, 'UTF-8') . "</div>";
                if (!empty($it['fix'])) {
                    echo "<form method='POST' style='margin-top:6px; display:inline-block;'>";
                    echo "<input type='hidden' name='action' value='diagnose_autofix'>";
                    echo "<input type='hidden' name='fix' value='" . htmlspecialchars($it['fix'], ENT_QUOTES, 'UTF-8') . "'>";
                    echo "<input type='hidden' name='csrf' value='" . htmlspecialchars(csrf_token(), ENT_QUOTES, 'UTF-8') . "'>";
                    echo "<input type='hidden' name='redirect_view' value='adminmgmt'>";
                    echo "<input type='hidden' name='redirect_tab' value='herramientas'>";
                    echo "<button type='submit' class='btn-primary-sm' style='background:#fdb931;color:#000;'>Arreglar</button>";
                    echo "</form>";
                } else {
                    $advice = '';
                    if (strpos($it['label'],'tabla:')===0) {
                        $advice = "Ejecuta la creación de la tabla faltante desde tu entorno de desarrollo y despliega. En producción no se crean tablas automáticamente.";
                    } elseif ($it['label']==='indice:access_key_code') {
                        $advice = "Crear índice único manualmente: ALTER TABLE usuarios ADD UNIQUE KEY (access_key_code). Hazlo fuera de producción con respaldo.";
                    } elseif ($it['label']==='uploads/photos' && $it['type']==='warn') {
                        $advice = "Ajusta permisos de la carpeta a 775 vía FTP/Panel y desactiva bloqueo de escritura si existe.";
                    }
                    if ($advice !== '') {
                        echo "<div style='color:#888; font-size:12px; margin-top:6px;'>" . htmlspecialchars($advice, ENT_QUOTES, 'UTF-8') . "</div>";
                    }
                }
                echo "</div>";
            }
            echo "</div>";
        }
        
        echo "</div>";
        return ob_get_clean();
    }
    
    private static function ensureDir(string $path): void {
        if (!is_dir($path)) {
            @mkdir($path, 0775, true);
        }
        if (!is_dir($path)) {
            throw new Exception("No se pudo crear la carpeta: " . $path);
        }
    }
    
    private static function createRecommendedHtaccess(string $publicPath): void {
        $file = $publicPath . DIRECTORY_SEPARATOR . '.htaccess';
        $backup = null;
        if (is_file($file)) {
            $backup = $publicPath . DIRECTORY_SEPARATOR . '.htaccess.bak_' . date('Ymd_His');
            @copy($file, $backup);
        }
        $content = implode("\n", [
            "RewriteEngine On",
            "RewriteCond %{HTTPS} !=on",
            "RewriteRule ^ https://%{HTTP_HOST}%{REQUEST_URI} [L,R=301]",
            "<Files \".env\">",
            "Require all denied",
            "</Files>",
            "<IfModule mod_headers.c>",
            "Header set X-Content-Type-Options \"nosniff\"",
            "Header always set Referrer-Policy \"same-origin\"",
            "</IfModule>"
        ]) . "\n";
        $wrote = @file_put_contents($file, $content);
        if ($wrote === false) {
            throw new Exception("No se pudo escribir .htaccess en: " . $file);
        }
    }
    
    public static function getData($pdo, $section = null) {
        $data = [
            'users' => [],
            'subs' => [],
            'payments' => [],
            'comments' => [],
            'plans' => [],
            'routines' => [],
            'routineTemplates' => [],
            'achievements' => [],
            'achCatalog' => [],
            'stats' => [],
            'bitacora' => [],
            'weights' => [],
            'photos' => [],
            'siteBackups' => [],
        ];

        if ($section === null || $section === 'users') {
            $data['users'] = self::fetchUsers($pdo);
        }
        if ($section === null || $section === 'subs') {
            $data['subs'] = self::fetchSubs($pdo);
        }
        if ($section === null || $section === 'payments') {
            $data['payments'] = self::fetchPayments($pdo);
        }
        if ($section === null || $section === 'backups') {
            $data['siteBackups'] = self::fetchBackups($pdo);
        }
        if ($section === null || in_array($section, ['others', 'comments', 'plans', 'routines', 'routineTemplates', 'achievements', 'stats', 'bitacora', 'weights', 'photos'])) {
            $data = array_merge($data, self::fetchOthers($pdo, $section));
        }

        return $data;
    }

    private static function fetchUsers($pdo) {
        $userRoleFilter = $_GET['user_role'] ?? '';
        $userStatusFilter = $_GET['user_status'] ?? '';
        $validRoles = ['user', 'admin', 'coach'];
        $validUserStatus = ['activo', 'inactivo', 'banned'];

        $usersSql = "SELECT u.*, p.nombre as plan_nombre FROM usuarios u LEFT JOIN suscripciones s ON u.id_usuario = s.id_usuario AND s.estado = 'activa' AND s.fecha_fin > NOW() LEFT JOIN planes p ON s.id_plan = p.id_plan WHERE 1=1";
        $usersParams = [];
        if ($userRoleFilter !== '' && in_array($userRoleFilter, $validRoles, true)) {
            $usersSql .= " AND u.rol = ?";
            $usersParams[] = $userRoleFilter;
        }
        if ($userStatusFilter !== '' && in_array($userStatusFilter, $validUserStatus, true)) {
            $usersSql .= " AND u.estado = ?";
            $usersParams[] = $userStatusFilter;
        }
        $usersSql .= " ORDER BY u.id_usuario DESC LIMIT 1000";
        $usersStmt = $pdo->prepare($usersSql);
        $usersStmt->execute($usersParams);
        $users = $usersStmt->fetchAll(PDO::FETCH_ASSOC);
        
        $processed = [];
        foreach ($users as $u) {
            $role = strtolower((string)($u['rol'] ?? 'user'));
            $ak = strtolower((string)($u['access_key_status'] ?? 'pending'));
            $us = strtolower((string)($u['user_status'] ?? ''));
            $hasActiveSub = !empty($u['plan_nombre']);
            $granted = ($role === 'admin' || $role === 'coach') || $hasActiveSub || ($ak === 'active') || ($us === 'active');
            $u['account_status'] = $granted ? 'activo' : 'inactivo';
            $processed[] = $u;
        }
        if ($userStatusFilter !== '' && in_array($userStatusFilter, $validUserStatus, true)) {
            if ($userStatusFilter === 'banned') {
                $processed = array_values(array_filter($processed, function($x){ return strtolower((string)($x['estado'] ?? '')) === 'banned'; }));
            } else {
                $processed = array_values(array_filter($processed, function($x) use ($userStatusFilter){ return strtolower((string)($x['account_status'] ?? '')) === $userStatusFilter; }));
            }
        }
        return $processed;
    }

    private static function fetchSubs($pdo) {
        $subStatusFilter = $_GET['sub_status'] ?? '';
        $validSubStatus = ['activa', 'cancelada', 'vencida'];
        $subsSql = "SELECT s.*, u.email, p.nombre as plan_nombre FROM suscripciones s LEFT JOIN usuarios u ON s.id_usuario = u.id_usuario LEFT JOIN planes p ON s.id_plan = p.id_plan WHERE 1=1";
        $subsParams = [];
        if ($subStatusFilter !== '' && in_array($subStatusFilter, $validSubStatus, true)) {
            $subsSql .= " AND s.estado = ?";
            $subsParams[] = $subStatusFilter;
        }
        $subsSql .= " ORDER BY s.id_suscripcion DESC LIMIT 1000";
        $subsStmt = $pdo->prepare($subsSql);
        $subsStmt->execute($subsParams);
        return $subsStmt->fetchAll(PDO::FETCH_ASSOC);
    }

    private static function fetchPayments($pdo) {
        $paymentStatusFilter = $_GET['payment_status'] ?? '';
        $validPaymentStatus = ['exitoso', 'pendiente', 'fallido'];
        $paymentsSql = "SELECT p.*, u.email FROM pagos p LEFT JOIN usuarios u ON p.id_usuario = u.id_usuario WHERE 1=1";
        $paymentsParams = [];
        if ($paymentStatusFilter !== '' && in_array($paymentStatusFilter, $validPaymentStatus, true)) {
            $paymentsSql .= " AND p.estado = ?";
            $paymentsParams[] = $paymentStatusFilter;
        }
        $paymentsSql .= " ORDER BY p.id_pago DESC LIMIT 1000";
        $paymentsStmt = $pdo->prepare($paymentsSql);
        $paymentsStmt->execute($paymentsParams);
        return $paymentsStmt->fetchAll(PDO::FETCH_ASSOC);
    }

    private static function fetchBackups($pdo) {
        try {
            $stmt = $pdo->query("SELECT id, filename, format, size_bytes, app_env, created_at FROM site_backups ORDER BY id DESC LIMIT 100");
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (Exception $e) {
            return [];
        }
    }

    private static function fetchOthers($pdo, $section = null) {
        $achievements = [];
        if ($section === null || $section === 'achievements') {
            try {
                $achievements = $pdo->query("
                    SELECT 
                        lu.id,
                        lu.user_id,
                        u.email,
                        lu.logro_id,
                        l.title AS logro_title,
                        l.category AS logro_category,
                        lu.unlocked_at
                    FROM logros_usuario lu
                    LEFT JOIN usuarios u ON u.id_usuario = lu.user_id
                    LEFT JOIN logros l ON l.id = lu.logro_id
                    ORDER BY lu.unlocked_at DESC
                    LIMIT 1000
                ")->fetchAll(PDO::FETCH_ASSOC);
            } catch (Exception $e) { $achievements = []; }
        }

        $achCatalog = [];
        if ($section === null || $section === 'achievements') {
            try {
                $achCatalog = $pdo->query("SELECT id, title, category, rarity, hidden FROM logros ORDER BY category ASC, title ASC LIMIT 2000")->fetchAll(PDO::FETCH_ASSOC);
            } catch (Exception $e) { $achCatalog = []; }
        }

        return [
            'comments' => ($section === null || $section === 'comments') ? $pdo->query("SELECT c.*, u.nombre as autor FROM comentarios c LEFT JOIN usuarios u ON c.id_usuario = u.id_usuario ORDER BY c.id_comentario DESC LIMIT 1000")->fetchAll(PDO::FETCH_ASSOC) : [],
            'plans' => ($section === null || $section === 'plans') ? $pdo->query("SELECT * FROM planes ORDER BY id_plan ASC")->fetchAll(PDO::FETCH_ASSOC) : [],
            'routines' => ($section === null || $section === 'routines') ? $pdo->query("SELECT r.*, u.email as usuario_email, c.email as coach_email FROM rutinas r LEFT JOIN usuarios u ON r.id_usuario = u.id_usuario LEFT JOIN usuarios c ON r.id_coach = c.id_usuario ORDER BY r.id_rutina DESC LIMIT 1000")->fetchAll(PDO::FETCH_ASSOC) : [],
            'routineTemplates' => ($section === null || $section === 'routineTemplates') ? $pdo->query("SELECT * FROM rutinas_plantillas ORDER BY nombre ASC")->fetchAll(PDO::FETCH_ASSOC) : [],
            'achievements' => $achievements,
            'achCatalog' => $achCatalog,
            'stats' => ($section === null || $section === 'stats') ? $pdo->query("SELECT s.*, u.email FROM estadisticas s LEFT JOIN usuarios u ON s.id_usuario = u.id_usuario ORDER BY s.id_estadistica DESC LIMIT 1000")->fetchAll(PDO::FETCH_ASSOC) : [],
            'bitacora' => ($section === null || $section === 'bitacora') ? $pdo->query("SELECT b.*, u.email FROM bitacora_logs b LEFT JOIN usuarios u ON b.id_usuario = u.id_usuario ORDER BY b.fecha DESC LIMIT 1000")->fetchAll(PDO::FETCH_ASSOC) : [],
            'weights' => ($section === null || $section === 'weights') ? $pdo->query("SELECT w.*, u.email FROM peso_logs w LEFT JOIN usuarios u ON w.id_usuario = u.id_usuario ORDER BY w.fecha DESC LIMIT 1000")->fetchAll(PDO::FETCH_ASSOC) : [],
            'photos' => ($section === null || $section === 'photos') ? $pdo->query("SELECT p.*, u.email FROM progreso_fotos p LEFT JOIN usuarios u ON p.id_usuario = u.id_usuario ORDER BY p.fecha DESC LIMIT 1000")->fetchAll(PDO::FETCH_ASSOC) : [],
        ];
    }
    
    public static function getDashboardStats($pdo) {
        $currentMonth = date('Y-m');
        $monthlyIncome = $pdo->query("SELECT SUM(monto) FROM pagos WHERE estado='exitoso' AND DATE_FORMAT(fecha_pago, '%Y-%m') = '$currentMonth'")->fetchColumn() ?: 0;
        $activeSubsCount = $pdo->query("SELECT count(*) FROM suscripciones WHERE estado='activa'")->fetchColumn();
        $activeUsersCount = $pdo->query("SELECT count(*) FROM usuarios WHERE estado='activo'")->fetchColumn();
        
        // Retention Metrics
        $churnedCount = $pdo->query("SELECT COUNT(*) FROM suscripciones WHERE estado IN ('cancelada', 'vencida') AND fecha_fin >= DATE_SUB(NOW(), INTERVAL 30 DAY)")->fetchColumn();
        $totalPool = $activeSubsCount + $churnedCount;
        $churnRate = $totalPool > 0 ? round(($churnedCount / $totalPool) * 100, 1) : 0;
        $retentionRate = 100 - $churnRate;
        
        return [
            'monthlyIncome' => $monthlyIncome,
            'activeSubsCount' => $activeSubsCount,
            'activeUsersCount' => $activeUsersCount,
            'churnRate' => $churnRate,
            'retentionRate' => $retentionRate
        ];
    }

    private static function formatMonthLabel(string $ym): string {
        $parts = explode('-', $ym);
        if (count($parts) !== 2) return $ym;
        [$year, $month] = $parts;
        $names = [
            '01' => 'Ene', '02' => 'Feb', '03' => 'Mar', '04' => 'Abr',
            '05' => 'May', '06' => 'Jun', '07' => 'Jul', '08' => 'Ago',
            '09' => 'Sep', '10' => 'Oct', '11' => 'Nov', '12' => 'Dic'
        ];
        $labelMonth = $names[$month] ?? $ym;
        return $labelMonth . ' ' . $year;
    }

    public static function getChartsData($pdo) {
        $months = [];
        for ($i = 5; $i >= 0; $i--) {
            $key = date('Y-m', strtotime("-$i month"));
            $months[$key] = 0;
        }

        $userGrowthRaw = $pdo->query("SELECT DATE_FORMAT(fecha_creacion, '%Y-%m') as mes, COUNT(*) as count FROM usuarios WHERE fecha_creacion >= DATE_SUB(NOW(), INTERVAL 6 MONTH) GROUP BY mes ORDER BY mes ASC")->fetchAll(PDO::FETCH_ASSOC);
        $userGrowth = $months;
        foreach ($userGrowthRaw as $row) {
            $m = $row['mes'];
            if (array_key_exists($m, $userGrowth)) {
                $userGrowth[$m] = (int)$row['count'];
            }
        }
        $growthLabelsArray = [];
        foreach (array_keys($userGrowth) as $monthKey) {
            $growthLabelsArray[] = self::formatMonthLabel($monthKey);
        }
        $growthLabels = json_encode($growthLabelsArray);
        $growthData = json_encode(array_values($userGrowth));

        $revenueRaw = $pdo->query("SELECT DATE_FORMAT(fecha_pago, '%Y-%m') as mes, SUM(monto) as total FROM pagos WHERE estado='exitoso' AND fecha_pago >= DATE_SUB(NOW(), INTERVAL 6 MONTH) GROUP BY mes ORDER BY mes ASC")->fetchAll(PDO::FETCH_ASSOC);
        $revenueGrowth = $months;
        foreach ($revenueRaw as $row) {
            $m = $row['mes'];
            if (array_key_exists($m, $revenueGrowth)) {
                $revenueGrowth[$m] = (float)$row['total'];
            }
        }
        $revenueLabelsArray = [];
        foreach (array_keys($revenueGrowth) as $monthKey) {
            $revenueLabelsArray[] = self::formatMonthLabel($monthKey);
        }
        $revenueLabels = json_encode($revenueLabelsArray);
        $revenueData = json_encode(array_values($revenueGrowth));

        $growthTable = [];
        foreach ($userGrowth as $month => $count) {
            $growthTable[] = [
                'month' => self::formatMonthLabel($month),
                'value' => $count,
            ];
        }

        $revenueTable = [];
        foreach ($revenueGrowth as $month => $total) {
            $revenueTable[] = [
                'month' => self::formatMonthLabel($month),
                'value' => $total,
            ];
        }

        return [
            'growthLabels' => $growthLabels,
            'growthData' => $growthData,
            'revenueLabels' => $revenueLabels,
            'revenueData' => $revenueData,
            'growthTable' => $growthTable,
            'revenueTable' => $revenueTable
        ];
    }
}
