<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/database.php';

final class User {
    public static function findByEmail(string $email): ?array {
        $stmt = db()->prepare('SELECT * FROM usuarios WHERE email = ? LIMIT 1');
        $stmt->execute([$email]);
        $row = $stmt->fetch();
        error_log('User::findByEmail EMAIL=' . $email);
        error_log('User::findByEmail SQL=' . 'SELECT * FROM usuarios WHERE email = ? LIMIT 1');
        error_log('User::findByEmail RESULT=' . json_encode($row ?: null));
        return $row ?: null;
    }
    public static function create(string $name, string $email, string $passwordHash): int {
        $pdo = db();
        try {
            $stmt = $pdo->prepare('INSERT INTO usuarios (nombre,email,password_hash,rol,estado,access_key_status,access_key_code,user_status) VALUES (?,?,?,?,?,?,?,?)');
            $stmt->execute([$name, $email, $passwordHash, 'user', 'activo', 'pending', null, 'pending_access']);
        } catch (\Throwable $e) {
            $stmt = $pdo->prepare('INSERT INTO usuarios (nombre,email,password_hash,rol,estado) VALUES (?,?,?,?,?)');
            $stmt->execute([$name, $email, $passwordHash, 'user', 'activo']);
        }
        return (int)db()->lastInsertId();
    }
    public static function findById(int $id): ?array {
        $stmt = db()->prepare('SELECT * FROM usuarios WHERE id_usuario = ? LIMIT 1');
        $stmt->execute([$id]);
        $row = $stmt->fetch();
        return $row ?: null;
    }
    public static function updateStripeId(int $id, string $stripeId): void {
        $stmt = db()->prepare('UPDATE usuarios SET stripe_customer_id = ? WHERE id_usuario = ?');
        $stmt->execute([$stripeId, $id]);
    }
}
