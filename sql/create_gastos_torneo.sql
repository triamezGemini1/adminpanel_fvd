-- Gastos operativos asociados a un torneo (resultado financiero del evento).
CREATE TABLE IF NOT EXISTS `gastos_torneo` (
  `id` int NOT NULL AUTO_INCREMENT,
  `torneo_id` int NOT NULL COMMENT 'FK lógica tournaments.id',
  `tipo` enum('ingreso','egreso') NOT NULL DEFAULT 'egreso' COMMENT 'Ingreso o egreso operativo',
  `fecha` date NOT NULL,
  `categoria` varchar(40) NOT NULL DEFAULT 'otros',
  `concepto` varchar(255) NOT NULL,
  `proveedor` varchar(120) DEFAULT NULL,
  `monto` decimal(12,2) NOT NULL DEFAULT '0.00',
  `moneda` varchar(8) NOT NULL DEFAULT 'EUR',
  `notas` text DEFAULT NULL,
  `registrado_por` int DEFAULT NULL COMMENT 'usuarios.id',
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_gastos_torneo_torneo` (`torneo_id`),
  KEY `idx_gastos_torneo_tipo` (`tipo`),
  KEY `idx_gastos_torneo_fecha` (`fecha`),
  KEY `idx_gastos_torneo_categoria` (`categoria`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
