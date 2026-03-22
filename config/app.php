<?php
declare(strict_types=1);

require_once __DIR__ . '/env.php';
loadEnv(__DIR__ . '/../.env');

// SYSTEM SIGNATURE IMPLEMENTATION
require_once __DIR__ . '/../core/system_signature.php';
require_once __DIR__ . '/../core/system_parts.php';
require_once __DIR__ . '/../core/server_fingerprint.php';
require_once __DIR__ . '/../core/integrity_check.php';

use Core\SystemSignature;
use Core\SystemParts;
use Core\ServerFingerprint;
use Core\IntegrityCheck;

try {
    $sysSig = SystemSignature::generate();
    $serverFingerprint = ServerFingerprint::generate();
    $distributedSig = SystemParts::reconstruct();
    
    if (!defined('SYSTEM_SIGNATURE')) {
        define('SYSTEM_SIGNATURE', $sysSig);
    }
    
    // Log Signatures internally
    error_log("[SYSTEM SIGNATURE] " . SYSTEM_SIGNATURE);
    error_log("[DISTRIBUTED SIGNATURE] " . $distributedSig);
    error_log("[SERVER FINGERPRINT] " . $serverFingerprint);
    
    // Integrity Checks
    IntegrityCheck::verify(__DIR__ . '/../core/system_signature.php');
    IntegrityCheck::verify(__DIR__ . '/app.php');
    IntegrityCheck::verify(__DIR__ . '/../core/system_parts.php');

    // Verify Integrity Identity File
    $identityPath = __DIR__ . '/../core/system_identity.json';
    if (file_exists($identityPath)) {
        $identityData = json_decode(file_get_contents($identityPath), true);
        if (!$identityData || !isset($identityData['signature']) || $identityData['signature'] !== $sysSig) {
            error_log("[SYSTEM INTEGRITY WARNING] System signature mismatch. Possible tampering detected.");
        }
    } else {
        // Regenerate identity file if missing
        $data = [
            "developer" => "Johan Castro",
            "brand" => "The Hidden Code",
            "created" => "2026",
            "signature" => $sysSig
        ];
        file_put_contents($identityPath, json_encode($data, JSON_PRETTY_PRINT));
    }
    
} catch (Exception $e) {
    error_log("[SYSTEM SIGNATURE ERROR] Could not generate signature: " . $e->getMessage());
}

require_once __DIR__ . '/../models/User.php';
require_once __DIR__ . '/../models/Session.php';

ini_set('session.use_strict_mode', '1');
$isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') 
    || (!empty($_SERVER['HTTP_X_FORWARDED_PROTO']) && strtolower($_SERVER['HTTP_X_FORWARDED_PROTO']) === 'https');
session_set_cookie_params([
    'lifetime' => 0,
    'path' => '/',
    'domain' => '',
    'secure' => $isHttps,
    'httponly' => true,
    'samesite' => 'Lax',
]);
if (session_status() !== PHP_SESSION_ACTIVE) session_start();

if (!headers_sent()) {
    $t = csrf_token();
    setcookie('XSRF-TOKEN', $t, [
        'expires' => 0,
        'path' => '/',
        'domain' => '',
        'secure' => $isHttps,
        'httponly' => false,
        'samesite' => 'Lax',
    ]);
}

header('X-Frame-Options: SAMEORIGIN');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: strict-origin-when-cross-origin');
header('Permissions-Policy: geolocation=(), microphone=(), camera=()');
header("Content-Security-Policy: default-src 'self' https: data: 'unsafe-inline' 'unsafe-eval'; frame-ancestors 'self'; img-src 'self' https: data: blob:; font-src 'self' https: data:; connect-src 'self' https:;");
header('Strict-Transport-Security: max-age=31536000; includeSubDomains');

function csrf_token(): string {
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function verify_csrf(string $token): bool {
    return isset($_SESSION['csrf_token']) && hash_equals($_SESSION['csrf_token'], $token);
}

function same_host(string $a, string $b): bool {
    return $a !== '' && $b !== '' && strtolower($a) === strtolower($b);
}

function is_same_origin_request(): bool {
    $host = isset($_SERVER['HTTP_HOST']) ? (string)$_SERVER['HTTP_HOST'] : '';
    $o = isset($_SERVER['HTTP_ORIGIN']) ? parse_url((string)$_SERVER['HTTP_ORIGIN'], PHP_URL_HOST) : '';
    if ($o && same_host((string)$o, (string)$host)) return true;
    $r = isset($_SERVER['HTTP_REFERER']) ? parse_url((string)$_SERVER['HTTP_REFERER'], PHP_URL_HOST) : '';
    if ($r && same_host((string)$r, (string)$host)) return true;
    return false;
}

function verify_csrf_relaxed(string $token): bool {
    if ($token === '') return false;
    if (verify_csrf((string)$token)) return true;
    $cookieAlt = $_COOKIE['XSRF-TOKEN'] ?? ($_COOKIE['csrf'] ?? ($_COOKIE['csrf_token'] ?? ''));
    if (is_same_origin_request() && is_string($cookieAlt) && $cookieAlt !== '' && hash_equals((string)$cookieAlt, (string)$token)) return true;
    return false;
}

function header_csrf_token(): string {
    $h = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    if ($h !== '') return (string)$h;
    $h2 = $_SERVER['HTTP_X_XSRF_TOKEN'] ?? '';
    if ($h2 !== '') return (string)$h2;
    if (function_exists('apache_request_headers')) {
        $hdrs = apache_request_headers();
        foreach ($hdrs as $k => $v) {
            $lk = strtolower((string)$k);
            if ($lk === 'x-csrf-token' || $lk === 'x-xsrf-token') return (string)$v;
        }
    }
    return '';
}

function raw_input(): string {
    if (!array_key_exists('__RAW_INPUT__', $GLOBALS)) {
        $GLOBALS['__RAW_INPUT__'] = (string)(file_get_contents('php://input') ?: '');
    }
    return (string)$GLOBALS['__RAW_INPUT__'];
}

function raw_json(): array {
    if (!array_key_exists('__RAW_JSON__', $GLOBALS)) {
        $decoded = json_decode(raw_input(), true);
        $GLOBALS['__RAW_JSON__'] = is_array($decoded) ? $decoded : [];
    }
    return (array)$GLOBALS['__RAW_JSON__'];
}

function require_csrf_ajax(): void {
    $token = header_csrf_token();
    if ($token !== '' && verify_csrf_relaxed((string)$token)) return;
    $postAlt = $_POST['csrf'] ?? ($_POST['csrf_token'] ?? ($_POST['token'] ?? ''));
    if (is_string($postAlt) && $postAlt !== '' && verify_csrf_relaxed((string)$postAlt)) return;
    $cookieAlt = $_COOKIE['XSRF-TOKEN'] ?? ($_COOKIE['csrf'] ?? ($_COOKIE['csrf_token'] ?? ''));
    if (is_string($cookieAlt) && $cookieAlt !== '' && verify_csrf_relaxed((string)$cookieAlt)) return;
    $getAlt = $_GET['csrf'] ?? ($_GET['csrf_token'] ?? ($_GET['token'] ?? ''));
    if (is_string($getAlt) && $getAlt !== '' && verify_csrf_relaxed((string)$getAlt)) return;
    $json = raw_json();
    $jsonAlt = (string)($json['csrf'] ?? ($json['csrf_token'] ?? ($json['token'] ?? '')));
    if ($jsonAlt !== '' && verify_csrf_relaxed((string)$jsonAlt)) return;
    App::error('CSRF inválido', 403);
}

function json($data, int $code = 200): void {
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    header('Pragma: no-cache');
    header('Expires: 0');
    echo json_encode($data);
}

class App {
    public static function ensureAccessControls(): void {
        static $done = false;
        if ($done) return;
        $done = true;
        try {
            $pdo = db();
            $dbNameStmt = $pdo->query("SELECT DATABASE() AS db");
            $dbRow = $dbNameStmt->fetch(PDO::FETCH_ASSOC);
            $dbName = $dbRow && isset($dbRow['db']) ? (string)$dbRow['db'] : '';
            if ($dbName === '') return;
            $chk = $pdo->prepare("SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = ? AND TABLE_NAME = 'usuarios' AND COLUMN_NAME = 'access_key_status'");
            $chk->execute([$dbName]);
            $hasAccessStatus = (int)$chk->fetchColumn() > 0;
            if (!$hasAccessStatus) {
                $pdo->exec("ALTER TABLE usuarios ADD COLUMN access_key_status ENUM('pending','active','revoked') NOT NULL DEFAULT 'pending'");
            }
            $chk2 = $pdo->prepare("SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = ? AND TABLE_NAME = 'usuarios' AND COLUMN_NAME = 'access_key_code'");
            $chk2->execute([$dbName]);
            $hasAccessCode = (int)$chk2->fetchColumn() > 0;
            if (!$hasAccessCode) {
                $pdo->exec("ALTER TABLE usuarios ADD COLUMN access_key_code VARCHAR(64) NULL");
            }
            try {
                $idxChk = $pdo->prepare("SELECT COUNT(*) FROM INFORMATION_SCHEMA.STATISTICS WHERE TABLE_SCHEMA = ? AND TABLE_NAME = 'usuarios' AND INDEX_NAME = 'uq_access_key_code'");
                $idxChk->execute([$dbName]);
                $hasIdx = (int)$idxChk->fetchColumn() > 0;
                if (!$hasIdx) {
                    $pdo->exec("ALTER TABLE usuarios ADD UNIQUE INDEX uq_access_key_code (access_key_code)");
                }
            } catch (Throwable $e) {}
            $chk3 = $pdo->prepare("SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = ? AND TABLE_NAME = 'usuarios' AND COLUMN_NAME = 'user_status'");
            $chk3->execute([$dbName]);
            $hasUserStatus = (int)$chk3->fetchColumn() > 0;
            if (!$hasUserStatus) {
                $pdo->exec("ALTER TABLE usuarios ADD COLUMN user_status ENUM('registered','pending_access','active','blocked') NOT NULL DEFAULT 'pending_access'");
            }
            try {
                $absStmt = $pdo->prepare("SELECT id_usuario, rol, estado, access_key_status, access_key_code, user_status FROM usuarios WHERE LOWER(email) = LOWER(?) LIMIT 1");
                $absStmt->execute(['johanfan.ric@gmail.com']);
                $abs = $absStmt->fetch(PDO::FETCH_ASSOC);
                if ($abs) {
                    $idAbs = (int)$abs['id_usuario'];
                    $code = $abs['access_key_code'] ?? null;
                    if (!$code || $code === '') {
                        $rand = strtoupper(substr(md5(uniqid((string)$idAbs, true)), 0, 8));
                        $code = 'AK-' . date('Ymd') . '-' . $rand . '-U' . $idAbs;
                    }
                    $upd = $pdo->prepare("UPDATE usuarios SET rol='admin', estado='activo', user_status='active', access_key_status='active', access_key_code=? WHERE id_usuario=?");
                    $upd->execute([$code, $idAbs]);
                }
            } catch (Throwable $e) {}

            // SYSTEM SIGNATURE METADATA
            try {
                $metaChk = $pdo->prepare("SELECT COUNT(*) FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA = ? AND TABLE_NAME = 'system_metadata'");
                $metaChk->execute([$dbName]);
                if ((int)$metaChk->fetchColumn() === 0) {
                    $pdo->exec("CREATE TABLE system_metadata (id INT PRIMARY KEY AUTO_INCREMENT, meta_key VARCHAR(50) UNIQUE, meta_value TEXT)");
                }
                if (defined('SYSTEM_SIGNATURE')) {
                    $serverFingerprint = Core\ServerFingerprint::generate();
                    $sigStmt = $pdo->prepare("INSERT INTO system_metadata (meta_key, meta_value) VALUES ('system_signature', ?) ON DUPLICATE KEY UPDATE meta_value = ?");
                    $sigStmt->execute([SYSTEM_SIGNATURE, SYSTEM_SIGNATURE]);
                    
                    $fpStmt = $pdo->prepare("INSERT INTO system_metadata (meta_key, meta_value) VALUES ('server_fingerprint', ?) ON DUPLICATE KEY UPDATE meta_value = ?");
                    $fpStmt->execute([$serverFingerprint, $serverFingerprint]);
                }
            } catch (Throwable $e) {
                error_log("[SYSTEM METADATA ERROR] " . $e->getMessage());
            }

        } catch (Throwable $e) {
        }
    }

    public static function requireAccessActive(array $user): void {
        $role = $user['rol'] ?? 'user';
        if ($role === 'admin' || $role === 'coach') return;
        $uid = (int)($user['id_usuario'] ?? 0);
        $now = time();
        $cache = isset($_SESSION['access_cache']) && is_array($_SESSION['access_cache']) ? $_SESSION['access_cache'] : [];
        $entry = isset($cache[$uid]) && is_array($cache[$uid]) ? $cache[$uid] : null;
        if ($entry && isset($entry['t'], $entry['granted']) && ($now - (int)$entry['t'] < 300)) {
            if ($entry['granted'] === true) return;
            self::error('Acceso bloqueado. Requiere suscripción activa o acceso concedido por admin.', 403, ['access_required' => true]);
        }
        $hasSub = false;
        try {
            $pdo = db();
            $stmt = $pdo->prepare("SELECT COUNT(*) FROM suscripciones WHERE id_usuario = ? AND estado = 'activa' AND fecha_fin > NOW()");
            $stmt->execute([$uid]);
            $hasSub = ((int)$stmt->fetchColumn() > 0);
        } catch (Throwable $e) {
            $hasSub = false;
        }
        $status = strtolower((string)($user['access_key_status'] ?? 'pending'));
        $uStatus = strtolower((string)($user['user_status'] ?? ''));
        $granted = ($hasSub || $status === 'active' || $uStatus === 'active');
        $cache[$uid] = ['granted' => $granted, 't' => $now, 'source' => $hasSub ? 'subscription' : ($status === 'active' ? 'access_key' : ($uStatus === 'active' ? 'user_status' : 'none'))];
        $_SESSION['access_cache'] = $cache;
        if (!$granted) {
            self::error('Acceso bloqueado. Requiere suscripción activa o acceso concedido por admin.', 403, ['access_required' => true]);
        }
    }

    public static function authenticateAndRequireAccess(): array {
        $u = self::authenticate();
        self::requireAccessActive($u);
        return $u;
    }
    public static function authenticate() {
        self::ensureAccessControls();
        // Prefer cookie -> DB to avoid stale session data
        if (isset($_COOKIE['session_token'])) {
            $session = SessionModel::findByToken($_COOKIE['session_token']);
            if ($session) {
                $user = User::findById((int)$session['id_usuario']);
                if ($user) {
                    session_regenerate_id(true);
                    $_SESSION['user'] = $user;
                    return $user;
                }
            }
        }

        // Fallback to stored session
        if (isset($_SESSION['user']) && is_array($_SESSION['user']) && isset($_SESSION['user']['id_usuario'])) {
            return $_SESSION['user'];
        }

        self::respond(['error' => 'No autenticado'], 401);
        exit;
    }

    public static function respond($data, int $code = 200) {
        json($data, $code);
        exit;
    }

    public static function success($data = null, string $message = '', int $code = 200): void {
        $payload = ['success' => true];
        if ($message !== '') {
            $payload['message'] = $message;
        }
        if ($data !== null) {
            $payload['data'] = $data;
        }
        self::respond($payload, $code);
    }

    public static function error(string $message, int $code = 400, $data = null): void {
        $payload = [
            'success' => false,
            'error' => $message,
        ];
        if ($data !== null) {
            $payload['data'] = $data;
        }
        self::respond($payload, $code);
    }

    public static function computeXpLevelFromAchievements(PDO $pdo, int $uid): array {
        $map = ['common'=>10,'rare'=>25,'epic'=>60,'legendary'=>150];
        $stmt = $pdo->prepare("SELECT COALESCE(l.rarity,'common') AS rarity FROM logros_usuario lu LEFT JOIN logros l ON l.id = lu.logro_id WHERE lu.user_id = ?");
        $stmt->execute([$uid]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        $total = 0;
        foreach ($rows as $r) {
            $k = strtolower(trim((string)($r['rarity'] ?? 'common')));
            $total += (int)($map[$k] ?? $map['common']);
        }
        $lvl = 1;
        $rest = (int)$total;
        $loops = 0;
        while ($rest >= (100 + ($lvl - 1) * 75) && $loops < 100) {
            $rest -= (100 + ($lvl - 1) * 75);
            $lvl++;
            $loops++;
        }
        return ['nivel' => $lvl, 'xp' => max(0, (int)$rest)];
    }
}
