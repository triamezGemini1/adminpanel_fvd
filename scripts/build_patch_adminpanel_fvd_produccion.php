<?php

declare(strict_types=1);

/**
 * Parche producción: public_html/adminpanel_fvd/
 * - Corrige Permission denied en lib/Psr/Log/ (login, landing, index)
 * - Despliegue adminpanel_fvd en laestaciondeldominohoy.com
 *
 * Uso: php scripts/build_patch_adminpanel_fvd_produccion.php
 */

$root = dirname(__DIR__);
$distDir = $root . DIRECTORY_SEPARATOR . 'dist';
$timestamp = date('Y-m-d_His');
$zipName = "adminpanel_fvd_patch_produccion_{$timestamp}.zip";
$zipPath = $distDir . DIRECTORY_SEPARATOR . $zipName;

$files = [
  'config/deploy_build.php',
  'config/bootstrap.php',
  'config/config.production.php',
  'config/env.production.example',
  'config/session_install.php',
  'config/app.example.php',
  '.htaccess',
  'index.php',
  'lib/Log.php',
  'lib/Psr/Log/LoggerInterface.php',
  'lib/Psr/Log/LogLevel.php',
  'lib/Logger/Logger.php',
  'lib/Logger/FileHandler.php',
  'lib/Logger/AuditLogger.php',
  'lib/Logger/DatabaseHandler.php',
  'lib/FvdConfig.php',
  'lib/IntegralUrl.php',
  'lib/app_helpers.php',
  'lib/image_helper.php',
  'lib/tournament_file_helper.php',
  'lib/whatsapp_sender.php',
  'lib/InvitationPDFGenerator.php',
  'includes/header.php',
  'core/includes/header_meta.php',
  'public/.htaccess',
  'public/api/.htaccess',
  'public/diagnostico_db.php',
  'public/verificar_produccion.php',
  'public/verificar_despliegue_version.php',
  'modules/admin_clubs/send_notification.php',
  'modules/affiliate_requests/list.php',
  'modules/affiliate_requests/send_whatsapp.php',
  'modules/clubs/invitation_link.php',
  'modules/clubs/send_friend_invitation.php',
  'modules/gestion_torneos/inscribir_equipo_sitio.php',
  'modules/gestion_torneos/inscribir_pareja_sitio.php',
  'modules/notificaciones_masivas/list.php',
  'modules/notificaciones_masivas/send.php',
  'modules/tournament_admin/send_whatsapp_invitations.php',
  'resources/views/tournament/parts/inscribir_equipo_sitio.php',
  'resources/views/tournament/parts/inscribir_pareja_sitio.php',
  '.env.production.example',
  'DEPLOY_ADMINPANEL_FVD.md',
];

if (!is_dir($distDir) && !@mkdir($distDir, 0755, true) && !is_dir($distDir)) {
    fwrite(STDERR, "No se pudo crear dist/\n");
    exit(1);
}

$zip = new ZipArchive();
if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
    fwrite(STDERR, "No se pudo crear el ZIP\n");
    exit(1);
}

$added = 0;
$missing = [];

foreach ($files as $rel) {
    $full = $root . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $rel);
    if (!is_file($full)) {
        $missing[] = $rel;
        continue;
    }
    $zip->addFile($full, $rel);
    ++$added;
}

$fixPermisos = <<<'SH'
#!/bin/bash
# Ejecutar en SSH dentro de public_html/adminpanel_fvd/
set -e
cd "$(dirname "$0")"
find . -type d -exec chmod 755 {} \;
find . -type f -exec chmod 644 {} \;
chmod -R 775 storage upload uploads 2>/dev/null || true
echo "Permisos aplicados en $(pwd)"
ls -la lib/Psr/Log/
SH;
$zip->addFromString('fix_permisos_adminpanel_fvd.sh', $fixPermisos);
++$added;

$build = 'desconocido';
$deployFile = $root . '/config/deploy_build.php';
if (is_file($deployFile) && preg_match("/FVD_DEPLOY_BUILD',\s*'([^']+)'/", (string) file_get_contents($deployFile), $m)) {
    $build = $m[1];
}

$readme = <<<TXT
ADMINPANEL FVD — Parche producción
==================================
Build: {$build}

EXTRAER EN:
  public_html/adminpanel_fvd/

(debe quedar: adminpanel_fvd/lib/Psr/Log/LoggerInterface.php, etc.)

CORRIGE
-------
1) Permission denied en lib/Psr/Log/LoggerInterface.php (login, landing, index caídos)
2) Rutas y URLs para /adminpanel_fvd/ en laestaciondeldominohoy.com

NO SOBRESCRIBIR (si ya existen y funcionan):
- .env
- config/env.production.php (credenciales reales del servidor)

PASOS
-----
1. Backup del sitio y base de datos
2. Extraer ZIP en public_html/adminpanel_fvd/
3. Permisos (cPanel o SSH):
   - Carpetas: 755 | Archivos: 644
   - storage/, upload/, uploads/: 775
   - O ejecutar: bash fix_permisos_adminpanel_fvd.sh
4. Limpiar OPcache en cPanel (PHP → Reset OPcache)
5. Verificar login:
   https://laestaciondeldominohoy.com/adminpanel_fvd/public/login.php
6. Diagnóstico BD (eliminar después):
   .../public/diagnostico_db.php
7. Versión desplegada:
   .../public/verificar_despliegue_version.php

.env EN SERVIDOR (si aún no existe)
-----------------------------------
Copiar .env.production.example → .env y completar:
  APP_URL=https://laestaciondeldominohoy.com/adminpanel_fvd
  BASE_PATH=/adminpanel_fvd/public/
  DB_DATABASE=mistorneos_fvd
  DB_USERNAME=usuario_cpanel
  DB_PASSWORD="..."
  SESSION_NAME=adminpanel_fvd_session

VER MÁS: DEPLOY_ADMINPANEL_FVD.md
TXT;

$zip->addFromString('LEEME_PARCHE_ADMINPANEL_FVD.txt', $readme);
++$added;

$zip->close();

if ($missing !== []) {
    fwrite(STDERR, "Faltan archivos:\n  - " . implode("\n  - ", $missing) . "\n");
}

if (!is_file($zipPath)) {
    fwrite(STDERR, "El ZIP no se generó.\n");
    exit(1);
}

$sizeKb = round(filesize($zipPath) / 1024, 1);
echo "ZIP creado:\n  {$zipPath}\n";
echo "Archivos: {$added}\n";
echo "Tamaño: {$sizeKb} KB\n";
echo "\n>>> Extraer en: public_html/adminpanel_fvd/ <<<\n";

exit($missing !== [] ? 2 : 0);
