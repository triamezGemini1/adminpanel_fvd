<?php
/**
 * Punto de entrada raíz.
 * Redirige al panel administrativo bajo adminpanel_fvd.
 * Ej.: http://localhost/adminpanel_fvd/ → /adminpanel_fvd/public/index.php
 */
require_once __DIR__ . '/lib/FvdConfig.php';

$target = rtrim(FvdConfig::BASE_PATH, '/') . '/index.php';
if (!headers_sent()) {
    header('Location: ' . $target, true, 302);
}
exit;
