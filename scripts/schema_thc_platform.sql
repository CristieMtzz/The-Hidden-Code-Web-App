
-- Tabla usuarios (fundamental)
CREATE TABLE IF NOT EXISTS usuarios (
  id_usuario INT UNSIGNED NOT NULL AUTO_INCREMENT,
  nombre VARCHAR(150) NOT NULL,
  email VARCHAR(255) NOT NULL,
  password_hash VARCHAR(255) NOT NULL,
  rol ENUM('user','admin','coach') NOT NULL DEFAULT 'user',
  estado ENUM('activo','inactivo') NOT NULL DEFAULT 'activo',
  stripe_customer_id VARCHAR(64) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id_usuario),
  UNIQUE KEY uq_usuarios_email (email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Sesiones (web)
CREATE TABLE IF NOT EXISTS sesiones (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  id_usuario INT UNSIGNED NOT NULL,
  token CHAR(64) NOT NULL,
  ip VARCHAR(45) NOT NULL,
  user_agent VARCHAR(255) NOT NULL,
  fecha_inicio DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  fecha_expiracion DATETIME NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_sesiones_token (token),
  KEY idx_sesiones_usuario (id_usuario),
  CONSTRAINT fk_sesiones_usuario FOREIGN KEY (id_usuario) REFERENCES usuarios(id_usuario) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Tokens de API (móvil)
CREATE TABLE IF NOT EXISTS api_tokens (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id INT UNSIGNED NOT NULL,
  token CHAR(64) NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  INDEX idx_api_tokens_user (user_id),
  CONSTRAINT fk_api_tokens_user FOREIGN KEY (user_id) REFERENCES usuarios(id_usuario) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Restablecimiento de contraseña
CREATE TABLE IF NOT EXISTS password_resets (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  email VARCHAR(255) NOT NULL,
  token VARCHAR(255) NOT NULL UNIQUE,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  expires_at DATETIME NOT NULL,
  used TINYINT(1) NOT NULL DEFAULT 0,
  PRIMARY KEY (id),
  INDEX idx_password_resets_email (email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Catálogo de logros
CREATE TABLE IF NOT EXISTS logros (
  id VARCHAR(100) NOT NULL,
  category VARCHAR(50) NOT NULL,
  title VARCHAR(150) NOT NULL,
  description TEXT NULL,
  metric VARCHAR(50) NOT NULL,
  threshold INT NULL,
  threshold_key VARCHAR(60) NULL,
  rarity VARCHAR(20) NOT NULL,
  hidden TINYINT(1) NOT NULL DEFAULT 0,
  category_target VARCHAR(50) NULL,
  PRIMARY KEY (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Logros por usuario
CREATE TABLE IF NOT EXISTS logros_usuario (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id INT UNSIGNED NOT NULL,
  logro_id VARCHAR(100) NOT NULL,
  unlocked_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_user_logro (user_id, logro_id),
  CONSTRAINT fk_logros_usuario_user FOREIGN KEY (user_id) REFERENCES usuarios(id_usuario) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT fk_logros_usuario_logro FOREIGN KEY (logro_id) REFERENCES logros(id) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE INDEX idx_user_unlocked_at ON logros_usuario (user_id, unlocked_at);

-- Progreso de logros por usuario
CREATE TABLE IF NOT EXISTS logros_progreso_usuario (
  user_id INT UNSIGNED NOT NULL,
  logro_id VARCHAR(100) NOT NULL,
  progress_percent TINYINT UNSIGNED NOT NULL DEFAULT 0,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (user_id, logro_id),
  CONSTRAINT fk_logros_prog_user FOREIGN KEY (user_id) REFERENCES usuarios(id_usuario) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT fk_logros_prog_logro FOREIGN KEY (logro_id) REFERENCES logros(id) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Estadísticas por usuario
CREATE TABLE IF NOT EXISTS estadisticas_usuario (
  user_id INT UNSIGNED NOT NULL,
  nivel INT NOT NULL DEFAULT 1,
  xp INT NOT NULL DEFAULT 0,
  metricas TEXT NOT NULL,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (user_id),
  CONSTRAINT fk_stats_user FOREIGN KEY (user_id) REFERENCES usuarios(id_usuario) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Rutinas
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
CREATE INDEX idx_rutinas_usuario ON rutinas (id_usuario);
CREATE INDEX idx_rutinas_usuario_estado ON rutinas (id_usuario, estado);
CREATE INDEX idx_rutinas_usuario_orden ON rutinas (id_usuario, orden);

-- Biblioteca de ejercicios
CREATE TABLE IF NOT EXISTS ejercicios (
  id_ejercicio     INT UNSIGNED NOT NULL AUTO_INCREMENT,
  slug             VARCHAR(100) NOT NULL UNIQUE,
  nombre           VARCHAR(150) NOT NULL,
  youtube_id       VARCHAR(20) NOT NULL,
  video_tipo       VARCHAR(10) NOT NULL DEFAULT 'video',
  descripcion      TEXT NULL,
  puntos_clave     TEXT NULL,
  errores_comunes  TEXT NULL,
  created_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id_ejercicio)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Bitácora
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
CREATE INDEX idx_bitacora_user ON bitacora_logs (id_usuario);

-- Seguimiento diario
CREATE TABLE IF NOT EXISTS daily_tracking (
  id_tracking INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  id_usuario INT UNSIGNED NOT NULL,
  fecha DATE NOT NULL,
  rpe INT UNSIGNED DEFAULT 0,
  volumen_carga FLOAT DEFAULT 0,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY idx_tracking_user_date (id_usuario, fecha),
  CONSTRAINT fk_tracking_user FOREIGN KEY (id_usuario) REFERENCES usuarios(id_usuario) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Récords personales
CREATE TABLE IF NOT EXISTS personal_records (
  id_pr INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  id_usuario INT UNSIGNED NOT NULL,
  ejercicio VARCHAR(100) NOT NULL,
  peso FLOAT NOT NULL,
  fecha DATE NOT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_pr_user FOREIGN KEY (id_usuario) REFERENCES usuarios(id_usuario) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Notificaciones
CREATE TABLE IF NOT EXISTS notificaciones (
  id_notificacion INT UNSIGNED NOT NULL AUTO_INCREMENT,
  id_usuario      INT UNSIGNED NOT NULL,
  tipo            VARCHAR(20) NOT NULL DEFAULT 'info',
  mensaje         TEXT NOT NULL,
  leido           TINYINT(1) NOT NULL DEFAULT 0,
  fecha_creacion  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id_notificacion),
  CONSTRAINT fk_notif_usuario FOREIGN KEY (id_usuario) REFERENCES usuarios(id_usuario) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Plantillas de rutinas
CREATE TABLE IF NOT EXISTS rutinas_plantillas (
  id_plantilla    INT UNSIGNED NOT NULL AUTO_INCREMENT,
  nombre          VARCHAR(150) NOT NULL,
  descripcion     TEXT NULL,
  contenido       JSON NOT NULL,
  fecha_creacion  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id_plantilla)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Respaldos del sitio
CREATE TABLE IF NOT EXISTS site_backups (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  filename VARCHAR(255) NOT NULL,
  format VARCHAR(20) NOT NULL,
  size_bytes BIGINT UNSIGNED NOT NULL,
  app_env VARCHAR(50) NOT NULL,
  created_at DATETIME NOT NULL,
  data LONGBLOB NOT NULL,
  PRIMARY KEY (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Tablas auxiliares mínimas usadas por análisis (si no existen)
CREATE TABLE IF NOT EXISTS peso_logs (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  id_usuario INT UNSIGNED NOT NULL,
  fecha DATE NOT NULL,
  peso FLOAT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_peso_user_date (id_usuario, fecha),
  CONSTRAINT fk_peso_user FOREIGN KEY (id_usuario) REFERENCES usuarios(id_usuario) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS progreso_fotos (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  id_usuario INT UNSIGNED NOT NULL,
  fecha DATE NOT NULL,
  foto_path VARCHAR(255) NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_fotos_user_date (id_usuario, fecha),
  CONSTRAINT fk_fotos_user FOREIGN KEY (id_usuario) REFERENCES usuarios(id_usuario) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
