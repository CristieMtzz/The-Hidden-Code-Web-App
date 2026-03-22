<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/database.php';

final class SessionModel {
    public static function create(int $userId, string $token, string $ip, string $ua, \DateTimeImmutable $expires): int {
        $stmt = db()->prepare('INSERT INTO sesiones (id_usuario, token, ip, user_agent, fecha_inicio, fecha_expiracion) VALUES (?,?,?,?,NOW(),?)');
        $stmt->execute([$userId, $token, $ip, $ua, $expires->format('Y-m-d H:i:s')]);
        return (int)db()->lastInsertId();
    }
    public static function deleteByToken(string $token): void {
        $stmt = db()->prepare('DELETE FROM sesiones WHERE token = ?');
        $stmt->execute([$token]);
    }
    public static function cleanExpired(): void {
        db()->exec('DELETE FROM sesiones WHERE fecha_expiracion < NOW()');
    }
    public static function findByToken(string $token): ?array {
        $stmt = db()->prepare('SELECT * FROM sesiones WHERE token = ? AND fecha_expiracion > NOW() LIMIT 1');
        $stmt->execute([$token]);
        $res = $stmt->fetch();
        return $res ?: null;
    }
}
