<?php
require_once __DIR__ . '/../config/database.php';

class Weight {
    public static function create(int $userId, float $peso, string $unidad): int {
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare("INSERT INTO peso_logs (id_usuario, peso, unidad, fecha) VALUES (:uid, :peso, :unidad, NOW())");
        $stmt->execute([':uid' => $userId, ':peso' => $peso, ':unidad' => $unidad]);
        return (int)$pdo->lastInsertId();
    }

    public static function getByUserId(int $userId): array {
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare("SELECT * FROM peso_logs WHERE id_usuario = :uid ORDER BY fecha ASC");
        $stmt->execute([':uid' => $userId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public static function getById(int $id): ?array {
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare("SELECT * FROM peso_logs WHERE id_peso = :id");
        $stmt->execute([':id' => $id]);
        $res = $stmt->fetch(PDO::FETCH_ASSOC);
        return $res ?: null;
    }

    public static function delete(int $id): bool {
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare("DELETE FROM peso_logs WHERE id_peso = :id");
        return $stmt->execute([':id' => $id]);
    }
}

class PhotoProgress {
    public static function create(int $userId, array $paths): int {
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare("
            INSERT INTO progreso_fotos (id_usuario, foto_frente, foto_espalda, foto_perfil_der, foto_perfil_izq, fecha)
            VALUES (:uid, :f, :e, :pd, :pi, NOW())
        ");
        $stmt->execute([
            ':uid' => $userId,
            ':f' => $paths['frente'] ?? null,
            ':e' => $paths['espalda'] ?? null,
            ':pd' => $paths['perfil_der'] ?? null,
            ':pi' => $paths['perfil_izq'] ?? null
        ]);
        return (int)$pdo->lastInsertId();
    }

    public static function getByUserId(int $userId): array {
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare("SELECT * FROM progreso_fotos WHERE id_usuario = :uid ORDER BY fecha DESC");
        $stmt->execute([':uid' => $userId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public static function getById(int $id): ?array {
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare("SELECT * FROM progreso_fotos WHERE id_progreso = :id");
        $stmt->execute([':id' => $id]);
        $res = $stmt->fetch(PDO::FETCH_ASSOC);
        return $res ?: null;
    }

    public static function delete(int $id): bool {
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare("DELETE FROM progreso_fotos WHERE id_progreso = :id");
        return $stmt->execute([':id' => $id]);
    }
}
