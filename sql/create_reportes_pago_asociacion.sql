-- Pagos reportados por asociación (estado de cuenta FVD / movimiento_torneo)
CREATE TABLE IF NOT EXISTS reportes_pago_asociacion (
  id INT NOT NULL AUTO_INCREMENT,
  entidad_id INT NOT NULL COMMENT 'Entidad (asociación)',
  club_id INT DEFAULT NULL COMMENT 'Club representante al reportar',
  torneo_id INT NOT NULL,
  id_usuario_reporta INT NOT NULL COMMENT 'Usuario que registra el pago',
  fecha DATE NOT NULL,
  hora TIME NOT NULL,
  tipo_pago ENUM('transferencia', 'pagomovil', 'efectivo') NOT NULL,
  banco VARCHAR(100) DEFAULT NULL,
  monto DECIMAL(10,2) NOT NULL COMMENT 'Monto en EUR (moneda referencia FVD)',
  tasa_cambio DECIMAL(14,4) DEFAULT NULL COMMENT 'Tasa BCV USD/VES al reportar',
  monto_bs DECIMAL(14,2) DEFAULT NULL,
  referencia VARCHAR(100) DEFAULT NULL,
  comentarios TEXT DEFAULT NULL,
  estatus ENUM('pendiente', 'confirmado', 'rechazado') NOT NULL DEFAULT 'pendiente',
  id_usuario_verifica INT DEFAULT NULL,
  created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_entidad_torneo (entidad_id, torneo_id),
  KEY idx_torneo (torneo_id),
  KEY idx_estatus (estatus),
  KEY idx_club (club_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Reportes de pago consolidados por asociación (estado de cuenta)';
