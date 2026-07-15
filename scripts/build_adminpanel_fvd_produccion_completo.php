<?php

declare(strict_types=1);

/**
 * Paquete COMPLETO para producción — adminpanel_fvd
 * Instalación desde cero en public_html/adminpanel_fvd/
 *
 * Uso: php scripts/build_adminpanel_fvd_produccion_completo.php
 */

$root = dirname(__DIR__);
$distDir = $root . DIRECTORY_SEPARATOR . 'dist';
$timestamp = date('Y-m-d_His');
$zipName = "adminpanel_fvd_produccion_completo_{$timestamp}.zip";
$zipPath = $distDir . DIRECTORY_SEPARATOR . $zipName;

$excludeDirNames = [
    '.git',
    '.github',
    'node_modules',
    'tests',
    '.idea',
    '.vscode',
    'dist',
    'coverage',
    'PROD_MISTORNEOS',
    '_LEGACY_RAW',
];

$excludeFilePatterns = [
    '/^\.env$/',
    '/^\.env\.local$/',
    '/^\.env\.development$/',
    '/^\.env\.ftp\.local/',
    '/^vendor \(2\)\.zip$/i',
    '/^vendor\.zip$/i',
];

$excludePathPatterns = [
    '#(^|/)config/config\.development\.php$#i',
    '#(^|/)config/env\.production\.php$#i',
    '#(^|/)storage/cache/.+\.json$#i',
    '#(^|/)storage/logs/.+\.log$#i',
    '#(^|/)scripts/test_.+\.php$#i',
    '#(^|/)scripts/build_.+\.php$#i',
    '#(^|/)scripts/empaquetar_produccion\.php$#i',
    '#(^|/)upload/.+#',
    '#(^|/)uploads/.+#',
    '#(^|/)public/check_mysql\.php$#i',
    '#(^|/)public/start_mysql_guide\.php$#i',
];

$forceInclude = [
    'upload/.gitkeep',
    'uploads/.gitkeep',
    'storage/cache/.gitkeep',
    'storage/logs/.gitkeep',
    'storage/sessions/.gitkeep',
    'storage/rate_limits/.gitkeep',
    '.env.production.example',
];

function normalizeRel(string $root, string $path): string
{
    return str_replace('\\', '/', substr($path, strlen($root) + 1));
}

function shouldExclude(string $rel, array $excludeDirNames, array $excludeFilePatterns, array $excludePathPatterns, array $forceInclude): bool
{
    if (in_array($rel, $forceInclude, true)) {
        return false;
    }

    $parts = explode('/', $rel);
    foreach ($parts as $part) {
        if (in_array($part, $excludeDirNames, true)) {
            return true;
        }
    }

    $base = basename($rel);
    foreach ($excludeFilePatterns as $pat) {
        if (preg_match($pat, $base)) {
            return true;
        }
    }

    foreach ($excludePathPatterns as $pat) {
        if (preg_match($pat, $rel)) {
            return false === in_array($rel, $forceInclude, true);
        }
    }

    if (preg_match('#\.env(\.|$)#', $rel) && !preg_match('#\.env\.production\.example$#', $rel)) {
        return true;
    }

    if (substr($rel, -4) === '.zip' || substr($rel, -4) === '.bak') {
        return true;
    }

    return false;
}

echo "=== Paquete completo adminpanel_fvd ===\n\n";

$packageJson = $root . '/package.json';
if (is_file($packageJson)) {
    echo "Compilando assets (npm run build:assets)...\n";
    passthru('npm run build:assets 2>&1', $npmCode);
    if ($npmCode !== 0) {
        fwrite(STDERR, "Advertencia: build:assets falló. Ejecuta: npm ci && npm run build:assets\n");
    }
}

if (!is_file($root . '/vendor/autoload.php')) {
    echo "Instalando dependencias (composer install --no-dev)...\n";
    passthru('composer install --no-dev --optimize-autoloader --no-interaction 2>&1', $code);
    if ($code !== 0 || !is_file($root . '/vendor/autoload.php')) {
        fwrite(STDERR, "Error: ejecuta manualmente: composer install --no-dev\n");
        exit(1);
    }
}

if (!is_dir($distDir) && !@mkdir($distDir, 0755, true) && !is_dir($distDir)) {
    fwrite(STDERR, "No se pudo crear dist/\n");
    exit(1);
}

if (is_file($zipPath)) {
    @unlink($zipPath);
}

$zip = new ZipArchive();
if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
    fwrite(STDERR, "No se pudo crear el ZIP\n");
    exit(1);
}

$iterator = new RecursiveIteratorIterator(
    new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS),
    RecursiveIteratorIterator::SELF_FIRST
);

$added = 0;
$skipped = 0;

foreach ($iterator as $file) {
    /** @var SplFileInfo $file */
    $full = $file->getPathname();
    $rel = normalizeRel($root, $full);

    if ($rel === '' || strpos($rel, 'dist/') === 0) {
        continue;
    }

    if (shouldExclude($rel, $excludeDirNames, $excludeFilePatterns, $excludePathPatterns, $forceInclude)) {
        $skipped++;
        continue;
    }

    if ($file->isDir()) {
        $zip->addEmptyDir(str_replace('\\', '/', $rel));
        continue;
    }

    $zip->addFile($full, str_replace('\\', '/', $rel));
    $added++;
}

$build = 'desconocido';
$deployFile = $root . '/config/deploy_build.php';
if (is_file($deployFile) && preg_match("/FVD_DEPLOY_BUILD',\s*'([^']+)'/", (string) file_get_contents($deployFile), $m)) {
    $build = $m[1];
}

$fixPermisos = <<<'SH'
#!/bin/bash
set -e
cd "$(dirname "$0")"
find . -type d -exec chmod 755 {} \;
find . -type f -exec chmod 644 {} \;
chmod -R 775 storage upload uploads 2>/dev/null || true
echo "Permisos OK en $(pwd)"
SH;

$readme = <<<TXT
ADMINPANEL FVD — Paquete COMPLETO de producción
===============================================
Build: {$build}

INSTALACIÓN DESDE CERO
----------------------
1. Extraer TODO en: public_html/adminpanel_fvd/
   (debe quedar: config/, lib/, modules/, public/, vendor/, etc.)

2. Crear .env en la raíz del servidor:
   Copiar .env.production.example → .env
   Completar DB_USERNAME, DB_PASSWORD, CSRF_KEY, APP_KEY

3. Permisos:
   Carpetas 755 | Archivos 644 | storage/, upload/, uploads/ 775
   O ejecutar: bash fix_permisos_adminpanel_fvd.sh

4. SQL en phpMyAdmin (BD mistorneos_fvd) si aplica:
   - sql/create_reportes_pago_asociacion.sql
   - sql/alter_reportes_pago_asociacion_tasa.sql
   - sql/create_gastos_torneo.sql
   - sql/alter_gastos_torneo_add_tipo.sql

5. cPanel → PHP → Reset OPcache

6. Verificar:
   https://laestaciondeldominohoy.com/adminpanel_fvd/public/login.php
   https://laestaciondeldominohoy.com/adminpanel_fvd/public/verificar_produccion.php
   (eliminar verificar_produccion.php y diagnostico_db.php después)

NO INCLUYE
----------
- .env (crear en servidor)
- config/env.production.php (credenciales locales)
- Contenido de upload/ y uploads/

URL: https://laestaciondeldominohoy.com/adminpanel_fvd/public/
Ver: DEPLOY_ADMINPANEL_FVD.md
TXT;

$zip->addFromString('fix_permisos_adminpanel_fvd.sh', $fixPermisos);
$zip->addFromString('LEEME_DESPLIEGUE_ADMINPANEL_FVD.txt', $readme);
$added += 2;

$zip->close();

$sizeMb = round(filesize($zipPath) / 1024 / 1024, 2);
echo "\nZIP creado:\n  {$zipPath}\n";
echo "Archivos: {$added} | Omitidos: {$skipped} | Tamaño: {$sizeMb} MB\n";
echo "\n>>> Extraer en: public_html/adminpanel_fvd/ <<<\n";

exit(0);
