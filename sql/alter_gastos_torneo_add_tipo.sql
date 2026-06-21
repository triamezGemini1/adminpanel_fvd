-- Añade tipo ingreso/egreso a movimientos financieros del torneo.
-- Si la columna ya existe, omita este script o ejecute solo la parte que falte.
ALTER TABLE `gastos_torneo`
  ADD COLUMN `tipo` enum('ingreso','egreso') NOT NULL DEFAULT 'egreso' COMMENT 'Ingreso o egreso operativo' AFTER `torneo_id`;

ALTER TABLE `gastos_torneo`
  ADD KEY `idx_gastos_torneo_tipo` (`tipo`);
