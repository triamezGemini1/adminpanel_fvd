<?php

declare(strict_types=1);

require_once __DIR__ . '/../../config/bootstrap.php';
require_once __DIR__ . '/../../lib/TasaCambioService.php';

header('Content-Type: application/json; charset=UTF-8');

echo json_encode(TasaCambioService::obtenerTasaActual(), JSON_UNESCAPED_UNICODE);
