<?php
require_once __DIR__ . '/../config/database.php';

class Routine {
    
    public static function create(int $userId, int $coachId, string $nombre, string $descripcion, array $contenido, ?int $orden = null, ?string $estado = null): int {
        $pdo = Database::getConnection();
        
        try {
            return self::attemptCreate($pdo, $userId, $coachId, $nombre, $descripcion, $contenido, $orden, $estado);
        } catch (PDOException $e) {
            if ($e->errorInfo[1] == 1146) {
                self::createTableRutinas($pdo);
                return self::attemptCreate($pdo, $userId, $coachId, $nombre, $descripcion, $contenido, $orden, $estado);
            }
            throw $e;
        }
    }

    private static function ensureColumns($pdo) {
        try { $pdo->query("SELECT orden FROM rutinas LIMIT 1"); } catch (Exception $e) { $pdo->exec("ALTER TABLE rutinas ADD COLUMN orden INT UNSIGNED NOT NULL DEFAULT 0"); }
        try { $pdo->query("SELECT estado FROM rutinas LIMIT 1"); } catch (Exception $e) { $pdo->exec("ALTER TABLE rutinas ADD COLUMN estado ENUM('pending','active','completed') NOT NULL DEFAULT 'pending'"); }
        try { $pdo->exec("ALTER TABLE rutinas MODIFY COLUMN id_usuario INT UNSIGNED NULL"); } catch (Exception $e) { }
        try {
            $stmt = $pdo->query("SHOW INDEX FROM rutinas WHERE Key_name = 'idx_rutinas_usuario_estado'");
            if (!$stmt || $stmt->rowCount() === 0) {
                $pdo->exec("CREATE INDEX idx_rutinas_usuario_estado ON rutinas (id_usuario, estado)");
            }
        } catch (Exception $e) { $pdo->exec("CREATE INDEX idx_rutinas_usuario_estado ON rutinas (id_usuario, estado)"); }
        try {
            $stmt2 = $pdo->query("SHOW INDEX FROM rutinas WHERE Key_name = 'idx_rutinas_usuario_orden'");
            if (!$stmt2 || $stmt2->rowCount() === 0) {
                $pdo->exec("CREATE INDEX idx_rutinas_usuario_orden ON rutinas (id_usuario, orden)");
            }
        } catch (Exception $e) { $pdo->exec("CREATE INDEX idx_rutinas_usuario_orden ON rutinas (id_usuario, orden)"); }
    }

    private static function attemptCreate($pdo, $userId, $coachId, $nombre, $descripcion, $contenido, $orden, $estado) {
        self::ensureColumns($pdo);
        $chk = $pdo->prepare("SELECT COUNT(*) FROM rutinas WHERE id_usuario = :uid AND nombre = :nombre");
        $chk->execute([':uid' => $userId, ':nombre' => $nombre]);
        if ((int)$chk->fetchColumn() > 0) {
            throw new Exception('Rutina ya existe para este usuario');
        }
        if ($orden === null) {
            $stmtMax = $pdo->prepare("SELECT MAX(orden) AS maxo FROM rutinas WHERE id_usuario = :uid");
            $stmtMax->execute([':uid' => $userId]);
            $row = $stmtMax->fetch(PDO::FETCH_ASSOC);
            $orden = (int)($row && isset($row['maxo']) ? $row['maxo'] : 0) + 1;
        }
        if ($estado === null) {
            $stmtCount = $pdo->prepare("SELECT COUNT(*) AS c FROM rutinas WHERE id_usuario = :uid");
            $stmtCount->execute([':uid' => $userId]);
            $count = (int)$stmtCount->fetchColumn();
            $estado = $count === 0 ? 'active' : 'pending';
        }
        $stmt = $pdo->prepare("INSERT INTO rutinas (id_usuario, id_coach, nombre, descripcion, contenido, fecha_creacion, orden, estado) VALUES (:uid, :cid, :nombre, :desc, :cont, NOW(), :orden, :estado)");
        
        $jsonContent = json_encode($contenido);
        
        $stmt->execute([
            ':uid' => $userId,
            ':cid' => $coachId,
            ':nombre' => $nombre,
            ':desc' => $descripcion,
            ':cont' => $jsonContent,
            ':orden' => (int)$orden,
            ':estado' => $estado
        ]);
        
        return (int)$pdo->lastInsertId();
    }

    private static function createTableRutinas($pdo) {
        $sql = "
        CREATE TABLE IF NOT EXISTS rutinas (
          id_rutina       INT UNSIGNED NOT NULL AUTO_INCREMENT,
          id_usuario      INT UNSIGNED NULL,
          id_coach        INT UNSIGNED NOT NULL,
          nombre          VARCHAR(150) NOT NULL,
          descripcion     TEXT NULL,
          contenido       JSON NOT NULL,
          fecha_creacion  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
          orden           INT UNSIGNED NOT NULL DEFAULT 0,
          estado          ENUM('pending','active','completed') NOT NULL DEFAULT 'pending',
          PRIMARY KEY (id_rutina),
          CONSTRAINT fk_rutinas_usuario FOREIGN KEY (id_usuario) REFERENCES usuarios(id_usuario) ON DELETE CASCADE ON UPDATE CASCADE,
          CONSTRAINT fk_rutinas_coach FOREIGN KEY (id_coach) REFERENCES usuarios(id_usuario) ON DELETE CASCADE ON UPDATE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
        ";
        $pdo->exec($sql);
        $stmt = $pdo->query("SHOW INDEX FROM rutinas WHERE Key_name = 'idx_rutinas_usuario'");
        if ($stmt->rowCount() === 0) {
            $pdo->exec("CREATE INDEX idx_rutinas_usuario ON rutinas (id_usuario)");
        }
        self::ensureColumns($pdo);
        try {
            $pdo->exec("ALTER TABLE usuarios MODIFY COLUMN rol ENUM('user','admin','coach') NOT NULL DEFAULT 'user'");
        } catch (Exception $e) { /* Ignore if already exists */ }
    }

    public static function getByUserId(int $userId): array {
        $pdo = Database::getConnection();
        self::ensureColumns($pdo);
        $stmt = $pdo->prepare("SELECT r.*, u.nombre as coach_nombre FROM rutinas r JOIN usuarios u ON r.id_coach = u.id_usuario WHERE r.id_usuario = :uid ORDER BY (r.estado = 'pending') ASC, IF(r.estado='pending', UNIX_TIMESTAMP(r.fecha_creacion), -UNIX_TIMESTAMP(r.fecha_creacion)) ASC");
        $stmt->execute([':uid' => $userId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public static function getById(int $routineId): ?array {
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare("SELECT * FROM rutinas WHERE id_rutina = :rid");
        $stmt->execute([':rid' => $routineId]);
        $res = $stmt->fetch(PDO::FETCH_ASSOC);
        return $res ?: null;
    }
    
    public static function update(int $routineId, string $nombre, string $descripcion, array $contenido): bool {
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare("
            UPDATE rutinas 
            SET nombre = :nombre, descripcion = :desc, contenido = :cont 
            WHERE id_rutina = :rid
        ");
        
        $jsonContent = json_encode($contenido);
        
        return $stmt->execute([
            ':nombre' => $nombre,
            ':desc' => $descripcion,
            ':cont' => $jsonContent,
            ':rid' => $routineId
        ]);
    }

    public static function getByCoachId(int $coachId): array {
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare("
            SELECT r.*, u.nombre as usuario_nombre, u.email as usuario_email
            FROM rutinas r
            LEFT JOIN usuarios u ON r.id_usuario = u.id_usuario
            WHERE r.id_coach = :cid
            ORDER BY r.fecha_creacion DESC
        ");
        $stmt->execute([':cid' => $coachId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
    
    public static function delete(int $routineId): bool {
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare("DELETE FROM rutinas WHERE id_rutina = :rid");
        return $stmt->execute([':rid' => $routineId]);
    }

    public static function setEstado(int $routineId, string $estado): bool {
        $pdo = Database::getConnection();
        self::ensureColumns($pdo);
        $stmt = $pdo->prepare("UPDATE rutinas SET estado = :estado WHERE id_rutina = :rid");
        return $stmt->execute([':estado' => $estado, ':rid' => $routineId]);
    }

    public static function nextPendingByCreation(int $userId): ?array {
        $pdo = Database::getConnection();
        self::ensureColumns($pdo);
        $stmt = $pdo->prepare("SELECT * FROM rutinas WHERE id_usuario = :uid AND estado = 'pending' ORDER BY fecha_creacion ASC LIMIT 1");
        $stmt->execute([':uid' => $userId]);
        $res = $stmt->fetch(PDO::FETCH_ASSOC);
        return $res ?: null;
    }

    public static function setActiveExclusive(int $userId, int $routineId): void {
        $pdo = Database::getConnection();
        self::ensureColumns($pdo);
        $pdo->beginTransaction();
        $stmt1 = $pdo->prepare("UPDATE rutinas SET estado = 'pending' WHERE id_usuario = :uid AND estado = 'active' AND id_rutina <> :rid");
        $stmt1->execute([':uid' => $userId, ':rid' => $routineId]);
        $stmt2 = $pdo->prepare("UPDATE rutinas SET estado = 'active' WHERE id_usuario = :uid AND id_rutina = :rid");
        $stmt2->execute([':uid' => $userId, ':rid' => $routineId]);
        $pdo->commit();
    }

    public static function assignToUser(int $routineId, int $userId): bool {
        $pdo = Database::getConnection();
        self::ensureColumns($pdo);
        $stmt = $pdo->prepare("UPDATE rutinas SET id_usuario = :uid WHERE id_rutina = :rid");
        return $stmt->execute([':uid' => $userId, ':rid' => $routineId]);
    }

    public static function unassign(int $routineId): bool {
        $pdo = Database::getConnection();
        self::ensureColumns($pdo);
        $stmt = $pdo->prepare("UPDATE rutinas SET id_usuario = NULL WHERE id_rutina = :rid");
        return $stmt->execute([':rid' => $routineId]);
    }
}
