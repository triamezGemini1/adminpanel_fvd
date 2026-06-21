<?php
require_once __DIR__ . '/../config/bootstrap.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../lib/FinanzasAsociacionData.php';

$pdo = DB::pdo();
$sql = file_get_contents(__DIR__ . '/../sql/create_reportes_pago_asociacion.sql');
$pdo->exec($sql);
echo "Tabla reportes_pago_asociacion OK\n";

if (!FinanzasAsociacionData::tablaExiste($pdo, 'reportes_pago_asociacion')) {
    exit(1);
}
$hasTasa = (bool) $pdo->query("SHOW COLUMNS FROM reportes_pago_asociacion LIKE 'tasa_cambio'")->fetchColumn();
if (!$hasTasa) {
    $pdo->exec('ALTER TABLE reportes_pago_asociacion ADD COLUMN tasa_cambio DECIMAL(14,4) DEFAULT NULL COMMENT \'Tasa BCV USD/VES al reportar\' AFTER monto');
    echo "Columna tasa_cambio OK\n";
} else {
    echo "Columna tasa_cambio ya existe\n";
}
