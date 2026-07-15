<?php

declare(strict_types=1);

/**
 * Sirve imágenes locales (upload/, uploads/, lib/Assets/) de forma segura.
 * Uso: api/media/image.php?path=upload/organizaciones/….
 */

$path = isset($_GET['path']) ? (string) $_GET['path'] : '';
$path = str_replace(['../', '..\\'], '', $path);
$path = str_replace('\\', '/', ltrim($path, '/\\'));
if (str_starts_with($path, 'public/')) {
    $path = substr($path, 7);
}

$allowedPrefixes = ['upload/', 'uploads/', 'lib/Assets/'];
$allowed = false;
foreach ($allowedPrefixes as $prefix) {
    if (str_starts_with($path, $prefix)) {
        $allowed = true;
        break;
    }
}

if (!$allowed || $path === '') {
    http_response_code(404);
    header('Content-Type: text/plain; charset=UTF-8');
    echo 'Imagen no encontrada';
    exit;
}

$baseDir = dirname(__DIR__, 3);
$fullPath = $baseDir . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $path);
$realBase = realpath($baseDir);
$realPath = realpath($fullPath);

if ($realPath === false || $realBase === false || !str_starts_with($realPath, $realBase) || !is_file($realPath)) {
    http_response_code(404);
    header('Content-Type: text/plain; charset=UTF-8');
    echo 'Imagen no encontrada';
    exit;
}

$ext = strtolower(pathinfo($realPath, PATHINFO_EXTENSION));
$mimes = [
    'jpg' => 'image/jpeg',
    'jpeg' => 'image/jpeg',
    'png' => 'image/png',
    'gif' => 'image/gif',
    'webp' => 'image/webp',
];
$mime = $mimes[$ext] ?? null;
if ($mime === null) {
    http_response_code(415);
    header('Content-Type: text/plain; charset=UTF-8');
    echo 'Tipo de imagen no permitido';
    exit;
}

header('Content-Type: ' . $mime);
header('Content-Length: ' . (string) filesize($realPath));
header('Cache-Control: public, max-age=86400');
readfile($realPath);
exit;
