<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../models/User.php';
require_once __DIR__ . '/../models/Session.php';
require_once __DIR__ . '/../models/Notification.php';

final class AuthController {
    public static function register(): void {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') { json(['ok'=>false],405); return; }
        $token = $_POST['csrf_token'] ?? '';
        if (!verify_csrf($token)) { json(['ok'=>false,'error'=>'csrf'],403); return; }
        App::ensureAccessControls();
        $name = trim((string)($_POST['fullName'] ?? ''));
        $email = trim((string)($_POST['email'] ?? ''));
        $password = (string)($_POST['password'] ?? '');
        if ($name === '' || $email === '' || strlen($password) < 6) { json(['ok'=>false,'error'=>'invalid'],422); return; }
        if (User::findByEmail($email)) { json(['ok'=>false,'error'=>'exists'],409); return; }
        $hash = password_hash($password, PASSWORD_DEFAULT);
        $id = User::create($name, $email, $hash);
        Notification::enqueue([
            'target_role' => 'admin',
            'event_type' => 'new_user',
            'priority' => 'info',
            'payload' => [
                'user_id' => (int)$id,
                'user_name' => $name,
                'date' => date('d/m/Y')
            ],
            'channels' => ['in_app']
        ]);
        Notification::processPending(10);
        json(['ok'=>true,'id'=>$id],201);
    }
    public static function login(): void {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') { json(['ok'=>false],405); return; }
        $token = $_POST['csrf_token'] ?? '';
        if (!verify_csrf($token)) { json(['ok'=>false,'error'=>'csrf'],403); return; }
        $email = trim((string)($_POST['email'] ?? ''));
        $password = (string)($_POST['password'] ?? '');
        if ($email === '' || $password === '') { json(['ok'=>false,'error'=>'invalid'],422); return; }
        $user = User::findByEmail($email);
        if (!$user || !password_verify($password, $user['password_hash'])) { json(['ok'=>false,'error'=>'auth'],401); return; }
        session_regenerate_id(true);
        $sessionToken = bin2hex(random_bytes(32));
        $expires = new \DateTimeImmutable('+7 days');
        SessionModel::create((int)$user['id_usuario'], $sessionToken, $_SERVER['REMOTE_ADDR'] ?? '', $_SERVER['HTTP_USER_AGENT'] ?? '', $expires);
        $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') 
            || (!empty($_SERVER['HTTP_X_FORWARDED_PROTO']) && strtolower($_SERVER['HTTP_X_FORWARDED_PROTO']) === 'https');
        setcookie('session_token', $sessionToken, [
            'expires' => $expires->getTimestamp(),
            'path' => '/',
            'secure' => $isHttps,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        $_SESSION['user'] = $user;
        
        $role = $user['rol'] ?? 'user';
        $ak = $user['access_key_status'] ?? 'pending';
        $redirect = 'perfil.html';
        $hasSub = false;
        try {
            $pdo = db();
            $stmt = $pdo->prepare("SELECT COUNT(*) FROM suscripciones WHERE id_usuario = ? AND estado = 'activa' AND fecha_fin > NOW()");
            $stmt->execute([(int)$user['id_usuario']]);
            $hasSub = ((int)$stmt->fetchColumn() > 0);
        } catch (Throwable $e) {
            $hasSub = false;
        }
        if ($role === 'user' && !$hasSub && $ak !== 'active') {
            $redirect = 'inicio.html';
        }
        json(['ok'=>true, 'redirect' => $redirect]);
    }
    public static function logout(): void {
        $token = $_COOKIE['session_token'] ?? '';
        if ($token) { SessionModel::deleteByToken($token); }
        $_SESSION = [];
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_unset();
            session_destroy();
        }
        $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') 
            || (!empty($_SERVER['HTTP_X_FORWARDED_PROTO']) && strtolower($_SERVER['HTTP_X_FORWARDED_PROTO']) === 'https');
        setcookie('session_token','',[
            'expires' => time()-3600,
            'path' => '/',
            'secure' => $isHttps,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        if (isset($_COOKIE[session_name()])) {
            setcookie(session_name(), '', [
                'expires' => time()-3600,
                'path' => '/',
                'secure' => $isHttps,
                'httponly' => true,
                'samesite' => 'Lax',
            ]);
        }
        json(['ok'=>true]);
    }

    public static function loginMobile(string $email, string $password): array {
        $email = trim((string)$email);
        $password = (string)$password;
        if ($email === '' || $password === '') {
            http_response_code(400);
            return [
                'success' => false,
                'message' => 'Email y password requeridos'
            ];
        }
        $user = User::findByEmail($email);
        if (!$user || !isset($user['password_hash'])) {
            http_response_code(401);
            return [
                'success' => false,
                'message' => 'Credenciales inválidas'
            ];
        }
        if (!password_verify($password, $user['password_hash'])) {
            http_response_code(401);
            return [
                'success' => false,
                'message' => 'Credenciales inválidas'
            ];
        }
        $token = bin2hex(random_bytes(32));
        $pdo = db();
        try {
            $pdo->exec("
                CREATE TABLE IF NOT EXISTS api_tokens (
                    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
                    user_id INT UNSIGNED NOT NULL,
                    token CHAR(64) NOT NULL,
                    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                    PRIMARY KEY (id),
                    INDEX idx_api_tokens_user (user_id),
                    CONSTRAINT fk_api_tokens_user
                        FOREIGN KEY (user_id) REFERENCES usuarios(id_usuario)
                        ON DELETE CASCADE ON UPDATE CASCADE
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
            ");
        } catch (Throwable $e) {
        }
        $stmt = $pdo->prepare("INSERT INTO api_tokens (user_id, token, created_at) VALUES (?, ?, NOW())");
        $stmt->execute([(int)$user['id_usuario'], $token]);
        http_response_code(200);
        return [
            'success' => true,
            'access_token' => $token,
            'user_id' => (int)$user['id_usuario']
        ];
    }
}
