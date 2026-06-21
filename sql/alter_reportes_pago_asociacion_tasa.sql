-- Columna tasa de cambio en pagos por asociación
ALTER TABLE reportes_pago_asociacion
  ADD COLUMN IF NOT EXISTS tasa_cambio DECIMAL(14,4) DEFAULT NULL COMMENT 'Tasa BCV USD/VES al reportar' AFTER monto;
