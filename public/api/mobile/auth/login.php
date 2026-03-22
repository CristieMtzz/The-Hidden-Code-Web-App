<?php
header('Content-Type: application/json');
require_once dirname(__DIR__, 4) . '/config/env.php';
require_once dirname(__DIR__, 4) . '/config/database.php';
require_once dirname(__DIR__, 4) . '/models/User.php';
loadEnv(dirname(__DIR__, 4) . '/.env');
$input = json_decode(file_get_contents('php://input'), true);
$email = isset($input['email']) ? (string)$input['email'] : null;
$password = isset($input['password']) ? (string)$input['password'] : null;
if (!$email || !$password) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'Datos faltantes']);
    exit;
}
$user = User::findByEmail($email);
if (!$user || !isset($user['password_hash']) || !password_verify($password, (string)$user['password_hash'])) {
    http_response_code(401);
    echo json_encode(['success' => false, 'error' => 'Credenciales inválidas']);
    exit;
}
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
$stmt = $pdo->prepare("SELECT token FROM api_tokens WHERE user_id = ? ORDER BY id DESC LIMIT 1");
$stmt->execute([(int)$user['id_usuario']]);
$row = $stmt->fetch();
$token = isset($row['token']) ? (string)$row['token'] : bin2hex(random_bytes(32));
if (!isset($row['token'])) {
    $ins = $pdo->prepare("INSERT INTO api_tokens (user_id, token, created_at) VALUES (?, ?, NOW())");
    $ins->execute([(int)$user['id_usuario'], $token]);
}
http_response_code(200);
echo json_encode([
    'success' => true,
    'api_token' => $token,
    'user' => [
        'id' => (int)$user['id_usuario'],
        'nombre' => (string)$user['nombre'],
        'rol' => (string)$user['rol'],
    ],
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
