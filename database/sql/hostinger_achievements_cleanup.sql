UPDATE logros
SET rarity = 'common'
WHERE rarity IS NULL
   OR TRIM(rarity) = ''
   OR LOWER(rarity) NOT IN ('common','rare','epic','legendary');

DELETE lu1 FROM logros_usuario lu1
JOIN logros_usuario lu2
  ON lu1.user_id = lu2.user_id
 AND lu1.logro_id = lu2.logro_id
 AND COALESCE(lu1.unlocked_at,'0000-00-00 00:00:00') < COALESCE(lu2.unlocked_at,'0000-00-00 00:00:00');

SET @idx_exists := (
  SELECT COUNT(*) FROM INFORMATION_SCHEMA.STATISTICS
  WHERE TABLE_SCHEMA = DATABASE()
    AND TABLE_NAME = 'logros_usuario'
    AND INDEX_NAME = 'uq_user_logro'
);
SET @sql := IF(@idx_exists=0,
  'ALTER TABLE logros_usuario ADD UNIQUE KEY uq_user_logro (user_id, logro_id)',
  'SELECT 1'
);
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

CREATE TABLE IF NOT EXISTS logros_progreso_usuario (
  user_id INT UNSIGNED NOT NULL,
  logro_id VARCHAR(100) NOT NULL,
  progress_percent TINYINT UNSIGNED NOT NULL DEFAULT 0,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (user_id, logro_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS estadisticas_usuario (
  user_id INT UNSIGNED NOT NULL,
  nivel INT NOT NULL DEFAULT 1,
  xp INT NOT NULL DEFAULT 0,
  metricas TEXT NOT NULL,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

SET @i2_exists := (
  SELECT COUNT(*) FROM INFORMATION_SCHEMA.STATISTICS
  WHERE TABLE_SCHEMA = DATABASE()
    AND TABLE_NAME = 'logros_usuario'
    AND INDEX_NAME = 'idx_user_unlocked_at'
);
SET @sql2 := IF(@i2_exists=0,
  'CREATE INDEX idx_user_unlocked_at ON logros_usuario (user_id, unlocked_at)',
  'SELECT 1'
);
PREPARE stmt2 FROM @sql2;
EXECUTE stmt2;
DEALLOCATE PREPARE stmt2;
