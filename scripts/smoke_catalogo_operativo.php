<?php

declare(strict_types=1);

/**
 * Smoke test CLI — CatalogoOperativo + sintaxis de endpoints SPA activos.
 * Uso: C:\wamp64\bin\php\php8.2.18\php.exe scripts/smoke_catalogo_operativo.php
 */

require_once dirname(__DIR__) . DIRECTORY_SEPARATOR . 'config' . DIRECTORY_SEPARATOR . 'bootstrap.php';

use V2\Config\Database;
use V2\Core\CatalogoOperativo;
use V2\Core\Dashboard;

$php = PHP_BINARY;
$root = dirname(__DIR__);
$ok = 0;
$fail = 0;

$assert = static function (string $label, bool $pass, string $detail = '') use (&$ok, &$fail): void {
    if ($pass) {
        $ok++;
        echo "[OK] {$label}" . ($detail !== '' ? " — {$detail}" : '') . PHP_EOL;
        return;
    }
    $fail++;
    echo "[FAIL] {$label}" . ($detail !== '' ? " — {$detail}" : '') . PHP_EOL;
};

echo "=== Smoke CatalogoOperativo (PHP " . PHP_VERSION . ") ===" . PHP_EOL;

$endpoints = [
    'public/api/campeonatos/calendario.php',
    'public/api/admin_general/organizacion_detalle.php',
    'public/api/admin_general/asociaciones_listar.php',
    'public/api/usuarios/listar_atletas.php',
    'public/api/finanzas/ranking_listar.php',
    'public/api/admin_general/emular_asociacion.php',
    'core/CatalogoOperativo.php',
    'core/Dashboard.php',
    'public/assets/js/dashboard.js',
];

foreach ($endpoints as $rel) {
    $path = $root . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $rel);
    $assert('Existe ' . $rel, is_file($path), $path);
    if (str_ends_with($rel, '.php') && is_file($path)) {
        $out = [];
        $code = 0;
        exec(escapeshellarg($php) . ' -l ' . escapeshellarg($path) . ' 2>&1', $out, $code);
        $assert('Lint ' . $rel, $code === 0, implode(' ', $out));
    }
}

try {
    $pdo = Database::primaryValidated();
    $cat = new CatalogoOperativo($pdo);

    $cal = $cat->calendario(null, null, 50, true);
    $assert('calendario()', is_array($cal), 'eventos=' . count($cal));

    $org = $cat->organizacionDetalle(CatalogoOperativo::FVD_ORG_ID);
    $assert('organizacionDetalle()', isset($org['id'], $org['nombre']), (string) ($org['nombre'] ?? ''));

    $asoc = $cat->listarAsociaciones(20);
    $assert('listarAsociaciones()', is_array($asoc), 'n=' . count($asoc));

    $atl = $cat->listarAtletas('', 1, 10);
    $assert(
        'listarAtletas()',
        isset($atl['items'], $atl['total'], $atl['page']),
        'total=' . (int) $atl['total'] . ' page=' . (int) $atl['page']
    );

    $rank = $cat->rankingNumfvd(25, 'F');
    $assert('rankingNumfvd(F)', is_array($rank), 'n=' . count($rank));

    $dash = new Dashboard($pdo);
    $data = $dash->dashboardData();
    $assert('dashboardData()', isset($data['matriz'], $data['kpis']), 'bloques=' . count($data['matriz'] ?? []));

    $pending = [];
    foreach ($data['matriz'] as $bloque) {
        foreach ($bloque['items'] ?? [] as $item) {
            if (($item['status'] ?? '') === 'pending') {
                $pending[] = $item['id'] ?? $item['action'] ?? '?';
            }
        }
    }
    $assert(
        'matriz sin pending (vistas prioritarias)',
        $pending === [],
        $pending === [] ? 'todos active|disabled' : 'pending: ' . implode(', ', $pending)
    );

    $activosEsperados = ['calendario', 'organizacion', 'asociaciones', 'usuarios', 'ranking_numfvd'];
    $activos = [];
    foreach ($data['matriz'] as $bloque) {
        foreach ($bloque['items'] ?? [] as $item) {
            if (($item['status'] ?? '') === 'active' && !empty($item['api'])) {
                $activos[$item['id']] = $item['api'];
            }
        }
    }
    foreach ($activosEsperados as $id) {
        $assert('ítem active: ' . $id, isset($activos[$id]), $activos[$id] ?? 'ausente');
    }
} catch (Throwable $e) {
    $assert('Conexión / ejecución CatalogoOperativo', false, $e->getMessage());
}

echo PHP_EOL . "Resultado: {$ok} ok, {$fail} fail" . PHP_EOL;
exit($fail > 0 ? 1 : 0);
