<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';

try {
    $pdo = Database::getConnection();
    
    $sql = "
    CREATE TABLE IF NOT EXISTS rutinas (
      id_rutina       INT UNSIGNED NOT NULL AUTO_INCREMENT,
      id_usuario      INT UNSIGNED NOT NULL,
      id_coach        INT UNSIGNED NOT NULL,
      nombre          VARCHAR(150) NOT NULL,
      descripcion     TEXT NULL,
      contenido       JSON NOT NULL,
      fecha_creacion  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
      PRIMARY KEY (id_rutina),
      CONSTRAINT fk_rutinas_usuario
        FOREIGN KEY (id_usuario) REFERENCES usuarios(id_usuario)
        ON DELETE CASCADE ON UPDATE CASCADE,
      CONSTRAINT fk_rutinas_coach
        FOREIGN KEY (id_coach) REFERENCES usuarios(id_usuario)
        ON DELETE CASCADE ON UPDATE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
    ";

    $pdo->exec($sql);
    
    // Add index if not exists (simple check)
    $stmt = $pdo->query("SHOW INDEX FROM rutinas WHERE Key_name = 'idx_rutinas_usuario'");
    if ($stmt->rowCount() === 0) {
        $pdo->exec("CREATE INDEX idx_rutinas_usuario ON rutinas (id_usuario)");
    }

    // Update 'rol' enum to include 'coach'
    try {
        $pdo->exec("ALTER TABLE usuarios MODIFY COLUMN rol ENUM('user','admin','coach') NOT NULL DEFAULT 'user'");
        echo "Rol 'coach' agregado a la tabla usuarios.<br>";
    } catch (PDOException $e) {
        // Might fail if already exists or other issues, but usually safe to run
        echo "Nota sobre rol: " . $e->getMessage() . "<br>";
    }

    echo "Tabla 'rutinas' creada/verificada exitosamente.";

} catch (PDOException $e) {
    echo "Error: " . $e->getMessage();
}
