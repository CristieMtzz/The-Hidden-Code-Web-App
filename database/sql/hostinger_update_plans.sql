UPDATE planes
SET activo = 0
WHERE nombre = 'CÓDIGO INICIACIÓN';

UPDATE planes
SET precio = 499.90, activo = 1
WHERE nombre = 'CÓDIGO AVANZADO';

UPDATE planes
SET precio = 1490.00, activo = 1
WHERE nombre = 'CÓDIGO MAESTRO';

DELETE FROM planes
WHERE nombre NOT IN ('CÓDIGO AVANZADO','CÓDIGO MAESTRO')
  AND nombre IS NOT NULL;
