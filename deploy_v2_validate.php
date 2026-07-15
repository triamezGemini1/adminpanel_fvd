<?php

declare(strict_types=1);

/**
 * Validador de migración final v2_sandbox → raíz del proyecto.
 *
 * Uso (PHP 8.2+):
 *   C:\wamp64\bin\php\php8.2.18\php.exe v2_sandbox/deploy.php
 *   C:\wamp64\bin\php\php8.2.18\php.exe v2_sandbox/deploy.php --json
 *
 * NO mueve archivos: solo verifica que el sandbox esté completo y desacoplado.
 * Exit 0 = listo para migración manual/asistida; Exit 1 = bloqueantes.
 */

$root = __DIR__;
$asJson = in_array('--json', $argv ?? [], true);

$required = [
    // Config
    'config/bootstrap.php',
    'config/database.php',
    'config/EnvLoader.php',
    'config/app.php',
    'config/env.example.php',
    // Core
    'core/Auth.php',
    'core/Atleta.php',
    'core/Solicitud.php',
    'core/Torneo.php',
    'core/Finanzas.php',
    'core/Support/JsonResponse.php',
    // Public HTML
    'public/index.html',
    'public/solicitudes.html',
    'public/campeonatos.html',
    'public/finanzas.html',
    // Assets
    'public/assets/css/main.css',
    'public/assets/css/solicitudes.css',
    'public/assets/css/campeonatos.css',
    'public/assets/css/finanzas.css',
    'public/assets/js/auth.js',
    'public/assets/js/solicitudes.js',
    'public/assets/js/campeonatos.js',
    'public/assets/js/finanzas.js',
    // API Auth
    'public/api/_bootstrap.php',
    'public/api/auth/csrf.php',
    'public/api/auth/login.php',
    'public/api/auth/logout.php',
    'public/api/auth/me.php',
    'public/api/auth/switch_role.php',
    // API Solicitudes
    'public/api/solicitudes/listar.php',
    'public/api/solicitudes/procesar.php',
    // API Campeonatos
    'public/api/campeonatos/listar.php',
    'public/api/campeonatos/inscribir_atleta.php',
    // API Finanzas
    'public/api/finanzas/resumen_asociacion.php',
    'public/api/finanzas/registro_gastos.php',
    'public/api/finanzas/resultado_evento.php',
];

$errors = [];
$warnings = [];
$okFiles = [];

foreach ($required as $rel) {
    $path = $root . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $rel);
    if (!is_file($path)) {
        $errors[] = "Falta archivo obligatorio: {$rel}";
        continue;
    }
    if (filesize($path) < 20) {
        $errors[] = "Archivo vacío o incompleto: {$rel}";
        continue;
    }
    $okFiles[] = $rel;
}

// HTML estático puro
$htmlFiles = glob($root . '/public/*.html') ?: [];
foreach ($htmlFiles as $htmlFile) {
    $content = (string) file_get_contents($htmlFile);
    if (str_contains($content, '<?php') || str_contains($content, '<?=')) {
        $errors[] = 'HTML con PHP incrustado: ' . basename($htmlFile);
    }
    if (preg_match('/jquery|bootstrap\.min|datatables/i', $content) === 1) {
        $errors[] = 'HTML con dependencia prohibida: ' . basename($htmlFile);
    }
}

// Prohibiciones de acoplamiento legacy / librerías pesadas en assets JS
$jsFiles = glob($root . '/public/assets/js/*.js') ?: [];
foreach ($jsFiles as $jsFile) {
    $content = (string) file_get_contents($jsFile);
    if (preg_match('/jquery|bootstrap\.min|datatables|ReactDOM|createRoot/i', $content) === 1) {
        $errors[] = 'JS con dependencia prohibida: ' . basename($jsFile);
    }
}

$phpCore = new RecursiveIteratorIterator(
    new RecursiveDirectoryIterator($root . '/core', FilesystemIterator::SKIP_DOTS)
);
foreach ($phpCore as $file) {
    if ($file->getExtension() !== 'php') {
        continue;
    }
    $content = (string) file_get_contents($file->getPathname());
    $rel = str_replace($root . DIRECTORY_SEPARATOR, '', $file->getPathname());
    if (!str_contains($content, 'declare(strict_types=1)')) {
        $errors[] = "Sin strict_types: {$rel}";
    }
    if (preg_match('#\.\./\.\./(lib|modules|config)/#', $content) === 1) {
        $errors[] = "Dependencia legacy detectada en {$rel}";
    }
    if (!str_contains($content, 'namespace V2\\')) {
        $warnings[] = "Sin namespace V2\\: {$rel}";
    }
}

$apiFiles = new RecursiveIteratorIterator(
    new RecursiveDirectoryIterator($root . '/public/api', FilesystemIterator::SKIP_DOTS)
);
foreach ($apiFiles as $file) {
    if ($file->getExtension() !== 'php') {
        continue;
    }
    $content = (string) file_get_contents($file->getPathname());
    $rel = str_replace($root . DIRECTORY_SEPARATOR, '', $file->getPathname());
    if (str_starts_with(basename($file->getPathname()), '_')) {
        continue;
    }
    if (!str_contains($content, 'JsonResponse') && !str_contains($content, 'application/json')) {
        $warnings[] = "Endpoint sin JsonResponse explícito: {$rel}";
    }
    if (preg_match('#\.\./\.\./\.\./(lib|modules)/#', $content) === 1) {
        $errors[] = "API acoplada a legacy: {$rel}";
    }
}

// Bootstrap smoke (autoload + PDO + SELECT 1)
$bootOk = false;
$bootMsg = '';
try {
    require $root . '/config/bootstrap.php';
    $pdo = V2\Config\Database::primaryValidated();
    $bootOk = true;
    $bootMsg = 'bootstrap + PDO SELECT 1 OK';
} catch (Throwable $e) {
    $errors[] = 'Bootstrap/PDO falló: ' . $e->getMessage();
    $bootMsg = $e->getMessage();
}

// Clases core cargables
$classes = [
    V2\Core\Auth::class,
    V2\Core\Atleta::class,
    V2\Core\Solicitud::class,
    V2\Core\Torneo::class,
    V2\Core\Finanzas::class,
    V2\Core\Support\JsonResponse::class,
];
foreach ($classes as $class) {
    if ($bootOk && !class_exists($class)) {
        // forzar autoload
        $short = substr($class, strrpos($class, '\\') + 1);
        $candidates = [
            $root . '/core/' . $short . '.php',
            $root . '/core/Support/' . $short . '.php',
        ];
        foreach ($candidates as $cpath) {
            if (is_file($cpath)) {
                require_once $cpath;
            }
        }
    }
    if (!class_exists($class)) {
        $errors[] = "Clase no cargable: {$class}";
    }
}

$ready = $errors === [];
$report = [
    'ready' => $ready,
    'sandbox' => $root,
    'files_ok' => count($okFiles),
    'files_required' => count($required),
    'bootstrap' => $bootMsg,
    'errors' => $errors,
    'warnings' => $warnings,
    'next_steps' => $ready
        ? [
            'Respaldar el árbol legacy (modules/, lib/, resources/).',
            'Apuntar el DocumentRoot / vhost a v2_sandbox/public/.',
            'Migrar o fusionar config/env.local.php con credenciales de producción.',
            'Ejecutar smoke de auth, solicitudes, campeonatos y finanzas en staging.',
            'Solo entonces retirar rutas legacy del front.',
          ]
        : [
            'Corregir los errores listados antes de cualquier cutover.',
          ],
];

if ($asJson) {
    echo json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . PHP_EOL;
    exit($ready ? 0 : 1);
}

echo "=== FVD v2_sandbox deploy validator ===\n";
echo 'Sandbox: ' . $root . PHP_EOL;
echo 'Archivos OK: ' . count($okFiles) . '/' . count($required) . PHP_EOL;
echo 'Bootstrap: ' . $bootMsg . PHP_EOL;
echo $ready ? "ESTADO: LISTO PARA MIGRACIÓN\n" : "ESTADO: BLOQUEADO\n";

if ($errors !== []) {
    echo "\nErrores:\n";
    foreach ($errors as $e) {
        echo '  - ' . $e . PHP_EOL;
    }
}
if ($warnings !== []) {
    echo "\nAdvertencias:\n";
    foreach ($warnings as $w) {
        echo '  - ' . $w . PHP_EOL;
    }
}
echo "\nPróximos pasos:\n";
foreach ($report['next_steps'] as $step) {
    echo '  * ' . $step . PHP_EOL;
}

exit($ready ? 0 : 1);
