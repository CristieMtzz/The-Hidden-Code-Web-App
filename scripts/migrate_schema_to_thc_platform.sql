SET FOREIGN_KEY_CHECKS=0;

INSERT INTO thc_platform.usuarios (id_usuario,nombre,email,password_hash,rol,estado,stripe_customer_id,created_at)
SELECT id_usuario,nombre,email,password_hash,rol,estado,stripe_customer_id,created_at
FROM schema_thc_platform.usuarios
ON DUPLICATE KEY UPDATE nombre=VALUES(nombre),password_hash=VALUES(password_hash),rol=VALUES(rol),estado=VALUES(estado),stripe_customer_id=VALUES(stripe_customer_id);

INSERT IGNORE INTO thc_platform.sesiones (id,id_usuario,token,ip,user_agent,fecha_inicio,fecha_expiracion)
SELECT id,id_usuario,token,ip,user_agent,fecha_inicio,fecha_expiracion
FROM schema_thc_platform.sesiones;

INSERT IGNORE INTO thc_platform.api_tokens (id,user_id,token,created_at)
SELECT id,user_id,token,created_at
FROM schema_thc_platform.api_tokens;

INSERT IGNORE INTO thc_platform.password_resets (id,email,token,created_at,expires_at,used)
SELECT id,email,token,created_at,expires_at,used
FROM schema_thc_platform.password_resets;

INSERT INTO thc_platform.logros (id,category,title,description,metric,threshold,threshold_key,rarity,hidden,category_target)
SELECT id,category,title,description,metric,threshold,threshold_key,rarity,hidden,category_target
FROM schema_thc_platform.logros
ON DUPLICATE KEY UPDATE category=VALUES(category),title=VALUES(title),description=VALUES(description),metric=VALUES(metric),threshold=VALUES(threshold),threshold_key=VALUES(threshold_key),rarity=VALUES(rarity),hidden=VALUES(hidden),category_target=VALUES(category_target);

INSERT IGNORE INTO thc_platform.logros_usuario (id,user_id,logro_id,unlocked_at)
SELECT id,user_id,logro_id,unlocked_at
FROM schema_thc_platform.logros_usuario;

INSERT INTO thc_platform.logros_progreso_usuario (user_id,logro_id,progress_percent,updated_at)
SELECT user_id,logro_id,progress_percent,updated_at
FROM schema_thc_platform.logros_progreso_usuario
ON DUPLICATE KEY UPDATE progress_percent=VALUES(progress_percent),updated_at=VALUES(updated_at);

INSERT INTO thc_platform.estadisticas_usuario (user_id,nivel,xp,metricas,updated_at)
SELECT user_id,nivel,xp,metricas,updated_at
FROM schema_thc_platform.estadisticas_usuario
ON DUPLICATE KEY UPDATE nivel=VALUES(nivel),xp=VALUES(xp),metricas=VALUES(metricas),updated_at=VALUES(updated_at);

INSERT IGNORE INTO thc_platform.rutinas (id_rutina,id_usuario,id_coach,nombre,descripcion,contenido,fecha_creacion,orden,estado)
SELECT id_rutina,id_usuario,id_coach,nombre,descripcion,contenido,fecha_creacion,orden,estado
FROM schema_thc_platform.rutinas;

INSERT IGNORE INTO thc_platform.rutinas_plantillas (id_plantilla,nombre,descripcion,contenido,fecha_creacion)
SELECT id_plantilla,nombre,descripcion,contenido,fecha_creacion
FROM schema_thc_platform.rutinas_plantillas;

INSERT INTO thc_platform.ejercicios (id_ejercicio,slug,nombre,youtube_id,video_tipo,descripcion,puntos_clave,errores_comunes,created_at)
SELECT id_ejercicio,slug,nombre,youtube_id,video_tipo,descripcion,puntos_clave,errores_comunes,created_at
FROM schema_thc_platform.ejercicios
ON DUPLICATE KEY UPDATE nombre=VALUES(nombre),youtube_id=VALUES(youtube_id),video_tipo=VALUES(video_tipo),descripcion=VALUES(descripcion),puntos_clave=VALUES(puntos_clave),errores_comunes=VALUES(errores_comunes);

INSERT IGNORE INTO thc_platform.bitacora_logs (id_log,id_usuario,titulo,contenido,nota_usuario,id_rutina,fecha)
SELECT id_log,id_usuario,titulo,contenido,nota_usuario,id_rutina,fecha
FROM schema_thc_platform.bitacora_logs;

INSERT IGNORE INTO thc_platform.daily_tracking (id_tracking,id_usuario,fecha,rpe,volumen_carga,created_at)
SELECT id_tracking,id_usuario,fecha,rpe,volumen_carga,created_at
FROM schema_thc_platform.daily_tracking;

INSERT IGNORE INTO thc_platform.personal_records (id_pr,id_usuario,ejercicio,peso,fecha,created_at)
SELECT id_pr,id_usuario,ejercicio,peso,fecha,created_at
FROM schema_thc_platform.personal_records;

INSERT IGNORE INTO thc_platform.notificaciones (id_notificacion,id_usuario,tipo,mensaje,leido,fecha_creacion)
SELECT id_notificacion,id_usuario,tipo,mensaje,leido,fecha_creacion
FROM schema_thc_platform.notificaciones;

INSERT IGNORE INTO thc_platform.site_backups (id,filename,format,size_bytes,app_env,created_at,data)
SELECT id,filename,format,size_bytes,app_env,created_at,data
FROM schema_thc_platform.site_backups;

INSERT IGNORE INTO thc_platform.peso_logs (id,id_usuario,fecha,peso,created_at)
SELECT id,id_usuario,fecha,peso,created_at
FROM schema_thc_platform.peso_logs;

INSERT IGNORE INTO thc_platform.progreso_fotos (id,id_usuario,fecha,foto_path,created_at)
SELECT id,id_usuario,fecha,foto_path,created_at
FROM schema_thc_platform.progreso_fotos;

SET FOREIGN_KEY_CHECKS=1;
