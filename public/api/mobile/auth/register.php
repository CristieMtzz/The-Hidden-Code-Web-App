<?php
header('Content-Type: application/json');
require_once dirname(__DIR__, 4) . '/config/env.php';
require_once dirname(__DIR__, 4) . '/config/database.php';
require_once dirname(__DIR__, 4) . '/models/User.php';
loadEnv(dirname(__DIR__, 4) . '/.env');
$input = json_decode(file_get_contents('php://input'), true);
$nombre = isset($input['nombre']) ? (string)$input['nombre'] : null;
$email = isset($input['email']) ? (string)$input['email'] : null;
$password = isset($input['password']) ? (string)$input['password'] : null;
if (!$nombre || !$email || !$password) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'Datos faltantes']);
    exit;
}
$hash = password_hash($password, PASSWORD_DEFAULT);
$id = User::create($nombre, $email, $hash);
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
$token = bin2hex(random_bytes(32));
$ins = $pdo->prepare("INSERT INTO api_tokens (user_id, token, created_at) VALUES (?, ?, NOW())");
$ins->execute([(int)$id, $token]);
http_response_code(200);
echo json_encode([
    'success' => true,
    'api_token' => $token
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
