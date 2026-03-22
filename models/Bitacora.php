<?php
require_once __DIR__ . '/../config/database.php';

class Bitacora {
    
    // Create new log entry
    public static function create(int $userId, string $titulo, string $contenido, ?int $routineId = null): int {
        $pdo = Database::getConnection();
        try {
            if ($routineId !== null) {
                try {
                    $pdo->exec("ALTER TABLE bitacora_logs ADD COLUMN id_rutina INT UNSIGNED NULL");
                    try { $pdo->exec("ALTER TABLE bitacora_logs ADD CONSTRAINT fk_bitacora_rutina FOREIGN KEY (id_rutina) REFERENCES rutinas(id_rutina) ON DELETE SET NULL ON UPDATE CASCADE"); } catch (\Exception $e2) {}
                } catch (\Exception $e) {}
            }
            $stmt = $pdo->prepare("
                INSERT INTO bitacora_logs (id_usuario, titulo, contenido, id_rutina, fecha)
                VALUES (:uid, :titulo, :cont, :rid, NOW())
            ");
            $stmt->execute([
                ':uid' => $userId,
                ':titulo' => $titulo,
                ':cont' => $contenido,
                ':rid' => $routineId
            ]);
            return (int)$pdo->lastInsertId();
        } catch (\PDOException $e) {
            if (isset($e->errorInfo[1]) && (int)$e->errorInfo[1] === 1146) {
                self::createTable($pdo);
                $stmt = $pdo->prepare("
                    INSERT INTO bitacora_logs (id_usuario, titulo, contenido, id_rutina, fecha)
                    VALUES (:uid, :titulo, :cont, :rid, NOW())
                ");
                $stmt->execute([
                    ':uid' => $userId,
                    ':titulo' => $titulo,
                    ':cont' => $contenido,
                    ':rid' => $routineId
                ]);
                return (int)$pdo->lastInsertId();
            }
            throw $e;
        }
    }
    
    private static function createTable($pdo): void {
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS bitacora_logs (
                id_log INT UNSIGNED NOT NULL AUTO_INCREMENT,
                id_usuario INT UNSIGNED NOT NULL,
                titulo VARCHAR(255) NOT NULL,
                contenido TEXT NULL,
                nota_usuario VARCHAR(250) NULL,
                id_rutina INT UNSIGNED NULL,
                fecha DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (id_log),
                CONSTRAINT fk_bitacora_usuario FOREIGN KEY (id_usuario) REFERENCES usuarios(id_usuario) ON DELETE CASCADE ON UPDATE CASCADE,
                CONSTRAINT fk_bitacora_rutina FOREIGN KEY (id_rutina) REFERENCES rutinas(id_rutina) ON DELETE SET NULL ON UPDATE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
        ");
        try {
            $pdo->exec("CREATE INDEX idx_bitacora_user ON bitacora_logs (id_usuario)");
        } catch (\Exception $e) {
        }
    }
    
    public static function updateUserNote(int $id, int $userId, string $nota): bool {
        $pdo = Database::getConnection();
        try {
            $pdo->exec("ALTER TABLE bitacora_logs ADD COLUMN nota_usuario VARCHAR(250) NULL");
        } catch (\Exception $e) {
            try { $pdo->exec("ALTER TABLE bitacora_logs MODIFY COLUMN nota_usuario VARCHAR(250) NULL"); } catch (\Exception $e2) {}
        }
        $stmt = $pdo->prepare("
            UPDATE bitacora_logs 
            SET nota_usuario = :nota 
            WHERE id_log = :id AND id_usuario = :uid
        ");
        return $stmt->execute([
            ':nota' => $nota,
            ':id' => $id,
            ':uid' => $userId
        ]);
    }
    
    // Get logs by user ID
    public static function getByUserId(int $userId): array {
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare("
            SELECT * FROM bitacora_logs 
            WHERE id_usuario = :uid 
            ORDER BY fecha DESC
        ");
        $stmt->execute([':uid' => $userId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
    
    // Get single log
    public static function getById(int $id): ?array {
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare("SELECT * FROM bitacora_logs WHERE id_log = :id");
        $stmt->execute([':id' => $id]);
        $res = $stmt->fetch(PDO::FETCH_ASSOC);
        return $res ?: null;
    }

    // Update log
    public static function update(int $id, string $titulo, string $contenido): bool {
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare("
            UPDATE bitacora_logs 
            SET titulo = :titulo, contenido = :cont
            WHERE id_log = :id
        ");
        return $stmt->execute([
            ':titulo' => $titulo,
            ':cont' => $contenido,
            ':id' => $id
        ]);
    }
    
    public static function getLatestByRoutineId(int $routineId): ?array {
        $pdo = Database::getConnection();
        try {
            $stmt = $pdo->prepare("SELECT * FROM bitacora_logs WHERE id_rutina = :rid ORDER BY fecha DESC LIMIT 1");
            $stmt->execute([':rid' => $routineId]);
            $res = $stmt->fetch(PDO::FETCH_ASSOC);
            return $res ?: null;
        } catch (\Throwable $e) {
            return null;
        }
    }
    
    // Delete log
    public static function delete(int $id): bool {
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare("DELETE FROM bitacora_logs WHERE id_log = :id");
        return $stmt->execute([':id' => $id]);
    }
}
