<?php
require_once __DIR__ . '/../config/database.php';

class Exercise {
    private static function createTable($pdo) {
        $sql = "
        CREATE TABLE IF NOT EXISTS ejercicios (
            id_ejercicio     INT UNSIGNED NOT NULL AUTO_INCREMENT,
            slug             VARCHAR(100) NOT NULL UNIQUE,
            nombre           VARCHAR(150) NOT NULL,
            youtube_id       VARCHAR(255) NOT NULL,
            video_tipo       VARCHAR(10) NOT NULL DEFAULT 'video',
            descripcion      TEXT NULL,
            puntos_clave     TEXT NULL,
            errores_comunes  TEXT NULL,
            created_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id_ejercicio)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
        ";
        $pdo->exec($sql);
    }
    
    private static function ensureSchema($pdo): void {
        self::createTable($pdo);
        try {
            // Check video_tipo
            $stmt = $pdo->query("SHOW COLUMNS FROM ejercicios LIKE 'video_tipo'");
            $exists = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$exists) {
                $pdo->exec("ALTER TABLE ejercicios ADD COLUMN video_tipo VARCHAR(10) NOT NULL DEFAULT 'video' AFTER youtube_id");
            }
            
            // Check youtube_id length and expand if needed
            $stmt2 = $pdo->query("SHOW COLUMNS FROM ejercicios LIKE 'youtube_id'");
            $col = $stmt2->fetch(PDO::FETCH_ASSOC);
            if ($col && stripos($col['Type'], 'varchar(20)') !== false) {
                 $pdo->exec("ALTER TABLE ejercicios MODIFY youtube_id VARCHAR(255) NOT NULL");
            }
        } catch (PDOException $e) {
            // If table didn't exist, createTable above handled it
        }
    }

    public static function getAll(): array {
        $pdo = Database::getConnection();
        try {
            self::ensureSchema($pdo);
            $stmt = $pdo->query("SELECT id_ejercicio, slug, nombre, youtube_id, video_tipo, descripcion, puntos_clave, errores_comunes FROM ejercicios ORDER BY nombre ASC");
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            if (isset($e->errorInfo[1]) && $e->errorInfo[1] == 1146) {
                self::createTable($pdo);
                $stmt = $pdo->query("SELECT id_ejercicio, slug, nombre, youtube_id, video_tipo, descripcion, puntos_clave, errores_comunes FROM ejercicios ORDER BY nombre ASC");
                return $stmt->fetchAll(PDO::FETCH_ASSOC);
            }
            throw $e;
        }
    }

    public static function getBySlug(string $slug): ?array {
        $pdo = Database::getConnection();
        try {
            self::ensureSchema($pdo);
            $stmt = $pdo->prepare("SELECT id_ejercicio, slug, nombre, youtube_id, video_tipo, descripcion, puntos_clave, errores_comunes FROM ejercicios WHERE slug = ? LIMIT 1");
            $stmt->execute([$slug]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            return $row ?: null;
        } catch (PDOException $e) {
            if (isset($e->errorInfo[1]) && $e->errorInfo[1] == 1146) {
                self::createTable($pdo);
                $stmt = $pdo->prepare("SELECT id_ejercicio, slug, nombre, youtube_id, video_tipo, descripcion, puntos_clave, errores_comunes FROM ejercicios WHERE slug = ? LIMIT 1");
                $stmt->execute([$slug]);
                $row = $stmt->fetch(PDO::FETCH_ASSOC);
                return $row ?: null;
            }
            throw $e;
        }
    }

    public static function upsert(string $slug, string $nombre, string $youtubeId, ?string $descripcion, ?string $puntosClave, ?string $erroresComunes, string $videoTipo = 'video'): bool {
        $pdo = Database::getConnection();
        try {
            self::ensureSchema($pdo);
            $stmt = $pdo->prepare("SELECT id_ejercicio FROM ejercicios WHERE slug = ? LIMIT 1");
            $stmt->execute([$slug]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            if ($row && isset($row['id_ejercicio'])) {
                $stmt2 = $pdo->prepare("UPDATE ejercicios SET nombre = ?, youtube_id = ?, video_tipo = ?, descripcion = ?, puntos_clave = ?, errores_comunes = ? WHERE slug = ?");
                return $stmt2->execute([$nombre, $youtubeId, $videoTipo, $descripcion, $puntosClave, $erroresComunes, $slug]);
            } else {
                $stmt3 = $pdo->prepare("INSERT INTO ejercicios (slug, nombre, youtube_id, video_tipo, descripcion, puntos_clave, errores_comunes) VALUES (?, ?, ?, ?, ?, ?, ?)");
                return $stmt3->execute([$slug, $nombre, $youtubeId, $videoTipo, $descripcion, $puntosClave, $erroresComunes]);
            }
        } catch (PDOException $e) {
            if (isset($e->errorInfo[1]) && $e->errorInfo[1] == 1146) {
                self::createTable($pdo);
                return self::upsert($slug, $nombre, $youtubeId, $descripcion, $puntosClave, $erroresComunes, $videoTipo);
            }
            throw $e;
        }
    }

    public static function deleteBySlug(string $slug): bool {
        $pdo = Database::getConnection();
        try {
            $stmt = $pdo->prepare("DELETE FROM ejercicios WHERE slug = ?");
            return $stmt->execute([$slug]);
        } catch (PDOException $e) {
            if (isset($e->errorInfo[1]) && $e->errorInfo[1] == 1146) {
                self::createTable($pdo);
                return false;
            }
            throw $e;
        }
    }

    public static function deleteById(int $id): bool {
        $pdo = Database::getConnection();
        try {
            $stmt = $pdo->prepare("DELETE FROM ejercicios WHERE id_ejercicio = ?");
            return $stmt->execute([$id]);
        } catch (PDOException $e) {
            if (isset($e->errorInfo[1]) && $e->errorInfo[1] == 1146) {
                self::createTable($pdo);
                return false;
            }
            throw $e;
        }
    }
}
