<?php
declare(strict_types=1);
// Endpoint: Restablecer contraseña con token de un solo uso
require_once __DIR__ . '/../../../config/app.php';
require_once __DIR__ . '/../../../config/database.php';
require_once __DIR__ . '/../../../models/User.php';

header('Content-Type: application/json; charset=utf-8');

try {
    if ($_SERVER['REQUEST_METHOD'] === 'GET') {
        $token = trim((string)($_GET['token'] ?? ''));
        $pdo = db();
        ensurePasswordResetsTable($pdo);
        if ($token === '' || !preg_match('/^[a-f0-9]{64}$/i', $token)) {
            App::error('Token inválido', 422);
        }
        $stmt = $pdo->prepare("SELECT expires_at, used FROM password_resets WHERE token = ? LIMIT 1");
        $stmt->execute([$token]);
        $row = $stmt->fetch();
        if (!$row) {
            App::error('Token inválido o expirado', 400);
        }
        $now = new DateTimeImmutable('now');
        $exp = new DateTimeImmutable((string)$row['expires_at']);
        $remaining = max(0, $exp->getTimestamp() - $now->getTimestamp());
        if ((int)$row['used'] === 1 || $remaining <= 0) {
            App::error('Token inválido o expirado', 400);
        }
        App::success(['expires_at' => (string)$row['expires_at'], 'remaining_seconds' => $remaining]);
    }
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        App::error('Método no permitido', 405);
    }
    $tokenCsrf = $_POST['csrf_token'] ?? '';
    if (!verify_csrf((string)$tokenCsrf)) {
        App::error('CSRF inválido', 403);
    }

    $token = trim((string)($_POST['token'] ?? ''));
    $newPassword = (string)($_POST['new_password'] ?? '');
    if ($token === '' || !preg_match('/^[a-f0-9]{64}$/i', $token)) {
        App::error('Token inválido', 422);
    }
    $hasNumber = preg_match('/\d/', $newPassword);
    if (strlen($newPassword) < 6 || !$hasNumber) {
        App::error('La contraseña debe tener al menos 6 caracteres y contener un número.', 422);
    }

    $pdo = db();
    // Aseguramos la tabla por si el flujo se activa antes
    ensurePasswordResetsTable($pdo);

    $stmt = $pdo->prepare("SELECT * FROM password_resets WHERE token = ? LIMIT 1");
    $stmt->execute([$token]);
    $row = $stmt->fetch();
    if (!$row) {
        App::error('Token inválido o expirado', 400);
    }
    if ((int)$row['used'] === 1) {
        App::error('Token inválido o expirado', 400);
    }
    $now = new DateTimeImmutable('now');
    $exp = new DateTimeImmutable((string)$row['expires_at']);
    if ($exp <= $now) {
        App::error('Token inválido o expirado', 400);
    }

    $email = (string)$row['email'];
    $user = User::findByEmail($email);
    if (!$user) {
        App::error('Usuario no encontrado', 404);
    }

    // Actualización atómica
    $pdo->beginTransaction();
    try {
        $hash = password_hash($newPassword, PASSWORD_DEFAULT);
        $stmtU = $pdo->prepare("UPDATE usuarios SET password_hash = ? WHERE email = ?");
        $stmtU->execute([$hash, $email]);

        $stmtR = $pdo->prepare("UPDATE password_resets SET used = 1 WHERE id = ?");
        $stmtR->execute([(int)$row['id']]);

        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }

    // Destruir sesión activa para forzar nuevo login
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_destroy();
    }
    // Limpieza de tokens usados y expirados
    cleanupPasswordResetTokens($pdo);

    App::success(null, 'Contraseña actualizada correctamente');
} catch (Throwable $e) {
    App::error('Error al procesar la solicitud', 500, ['detail' => $e->getMessage()]);
}

/**
 * Garantiza la existencia de la tabla password_resets
 */
function ensurePasswordResetsTable(PDO $pdo): void {
    try {
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS password_resets (
                id INT UNSIGNED NOT NULL AUTO_INCREMENT,
                email VARCHAR(255) NOT NULL,
                token VARCHAR(255) NOT NULL UNIQUE,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                expires_at DATETIME NOT NULL,
                used TINYINT(1) NOT NULL DEFAULT 0,
                PRIMARY KEY (id),
                INDEX idx_password_resets_email (email)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");
    } catch (Throwable $e) {
        // Silenciar errores de compatibilidad
    }
}

/**
 * Limpia tokens usados y expirados
 */
function cleanupPasswordResetTokens(PDO $pdo): void {
    try {
        $pdo->exec("DELETE FROM password_resets WHERE used = 1 OR expires_at < NOW()");
    } catch (Throwable $e) {
    }
}
