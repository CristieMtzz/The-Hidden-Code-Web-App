INSERT INTO planes (nombre, descripcion, precio, duracion_dias, activo) 
SELECT * FROM (SELECT 'CÓDIGO AVANZADO', 'Optimización total. Datos, métricas y conciencia corporal.', 499.90, 30, 1) AS tmp
WHERE NOT EXISTS (
    SELECT nombre FROM planes WHERE nombre = 'CÓDIGO AVANZADO'
) LIMIT 1;

INSERT INTO planes (nombre, descripcion, precio, duracion_dias, activo) 
SELECT * FROM (SELECT 'CÓDIGO MAESTRO', 'Supervisión directa. Perfección técnica y mental.', 1490.00, 30, 1) AS tmp
WHERE NOT EXISTS (
    SELECT nombre FROM planes WHERE nombre = 'CÓDIGO MAESTRO'
) LIMIT 1;
