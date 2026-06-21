-- Marca como verificados (confirmados) a quienes jugaron: estadísticas > 0.
-- Incluye retirados que participaron (no excluye estatus retirado).

UPDATE inscritos i
SET i.estatus = 1
WHERE i.torneo_id = :torneo_id
  AND (
    IF(CAST(i.ganados AS CHAR) REGEXP '^-?[0-9]+(\\.[0-9]+)?$', CAST(i.ganados AS DECIMAL(18,4)), 0)
    + IF(CAST(i.perdidos AS CHAR) REGEXP '^-?[0-9]+(\\.[0-9]+)?$', CAST(i.perdidos AS DECIMAL(18,4)), 0)
    + ABS(IF(CAST(i.efectividad AS CHAR) REGEXP '^-?[0-9]+(\\.[0-9]+)?$', CAST(i.efectividad AS DECIMAL(18,4)), 0))
    + ABS(IF(CAST(i.puntos AS CHAR) REGEXP '^-?[0-9]+(\\.[0-9]+)?$', CAST(i.puntos AS DECIMAL(18,4)), 0))
  ) > 0;
