<?php

declare(strict_types=1);

/**
 * Inscripción al torneo activo embebida en el SPA.
 * Individual → inscribir-sitio (2 cols).
 * Parejas / equipos / parejas fijas → inscribir_equipo_sitio (2 cols).
 */

require_once dirname(__DIR__, 3) . DIRECTORY_SEPARATOR . 'lib' . DIRECTORY_SEPARATOR . 'V2LegacyBridge.php';

$bridge = V2LegacyBridge::boot(true);

if (!defined('TORNEO_GESTION_SKIP_AUTH')) {
    define('TORNEO_GESTION_SKIP_AUTH', true);
}
if (!defined('TORNEO_GESTION_SKIP_ROUTER')) {
    define('TORNEO_GESTION_SKIP_ROUTER', true);
}

require_once dirname(__DIR__, 3) . DIRECTORY_SEPARATOR . 'modules' . DIRECTORY_SEPARATOR . 'torneo_gestion.php';
require_once dirname(__DIR__, 3) . DIRECTORY_SEPARATOR . 'lib' . DIRECTORY_SEPARATOR . 'FvdMovimientoTorneoHelper.php';
require_once dirname(__DIR__, 3) . DIRECTORY_SEPARATOR . 'lib' . DIRECTORY_SEPARATOR . 'AsociacionAdminHelper.php';

$pdo = DB::pdo();
$userId = (int) (Auth::id() ?? 0);
$isAdminGeneral = Auth::isAdminGeneral();

$torneoId = isset($_GET['torneo_id']) ? (int) $_GET['torneo_id'] : 0;
if ($torneoId <= 0) {
    $torneoId = (int) (FvdMovimientoTorneoHelper::torneoActivoId($pdo) ?? 0);
}

$legacyBase = '/adminpanel_fvd/public_legacy';
if (defined('URL_BASE') && is_string(URL_BASE) && URL_BASE !== '') {
    $legacyBase = preg_replace('#/public/?$#', '/public_legacy', rtrim((string) URL_BASE, '/')) ?: $legacyBase;
}
if (!defined('FVD_EMBED_LEGACY_PUBLIC')) {
    define('FVD_EMBED_LEGACY_PUBLIC', rtrim($legacyBase, '/'));
}
if (!defined('FVD_INSCRIBIR_EMBED')) {
    define('FVD_INSCRIBIR_EMBED', true);
}

$legacyCss = FVD_EMBED_LEGACY_PUBLIC . '/assets';
$legacyVendor = FVD_EMBED_LEGACY_PUBLIC . '/assets/vendor';

?><!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Inscripciones · torneo activo</title>
  <link href="<?= htmlspecialchars($legacyVendor) ?>/bootstrap/css/bootstrap.min.css" rel="stylesheet">
  <link href="<?= htmlspecialchars($legacyVendor) ?>/fontawesome/css/all.min.css" rel="stylesheet">
  <link href="<?= htmlspecialchars($legacyCss) ?>/css/inscripcion.css" rel="stylesheet">
  <style>
    html, body {
      margin: 0;
      padding: 0;
      height: 100%;
      background: #e8edf3;
    }
    body.fvd-embed {
      overflow-y: auto;
      padding: 0.45rem 0.55rem 0.75rem;
    }
    body.fvd-embed .breadcrumb,
    body.fvd-embed .breadcrumb-modern {
      display: none !important;
    }
    body.fvd-embed .ds-inscripcion,
    body.fvd-embed .page-inscripcion-sitio,
    body.fvd-embed .container-fluid {
      max-width: 100% !important;
      padding-left: 0 !important;
      padding-right: 0 !important;
    }
    body.fvd-embed .page-inscripcion-sitio .row-inscripcion-dos-columnas {
      --bs-gutter-x: 0.65rem;
    }
    .fvd-embed-empty {
      margin: 1rem;
      padding: 1rem 1.15rem;
      border-radius: 10px;
      background: #fff;
      border: 1px solid #c5d4e8;
      color: #334155;
      font-family: system-ui, sans-serif;
    }
  </style>
</head>
<body class="fvd-embed">
<?php
try {
    if ($torneoId <= 0) {
        echo '<div class="fvd-embed-empty"><strong>No hay torneo activo.</strong> Espere a que la FVD habilite el evento para inscribir.</div>';
    } else {
        if (!Auth::canAccessTournament($torneoId)) {
            echo '<div class="fvd-embed-empty"><strong>Sin permiso</strong> para operar este torneo desde su asociación.</div>';
        } else {
            $stMod = $pdo->prepare('SELECT id, nombre, modalidad, pareclub, locked, finalizado FROM tournaments WHERE id = ? LIMIT 1');
            $stMod->execute([$torneoId]);
            $tMeta = $stMod->fetch(PDO::FETCH_ASSOC) ?: [];
            $modalidad = (int) ($tMeta['modalidad'] ?? 1);

            if ($modalidad === 2 || $modalidad === 3 || $modalidad === 4) {
                $view_file = dirname(__DIR__, 3) . DIRECTORY_SEPARATOR . 'modules' . DIRECTORY_SEPARATOR
                    . 'gestion_torneos' . DIRECTORY_SEPARATOR . 'inscribir_equipo_sitio.php';
                $view_data = obtenerDatosInscribirEquipoSitio($torneoId);
            } else {
                $view_file = dirname(__DIR__, 3) . DIRECTORY_SEPARATOR . 'modules' . DIRECTORY_SEPARATOR
                    . 'gestion_torneos' . DIRECTORY_SEPARATOR . 'inscribir-sitio.php';
                $view_data = obtenerDatosInscribirSitio($torneoId, $userId, $isAdminGeneral);
            }

            if (!is_file($view_file)) {
                echo '<div class="fvd-embed-empty">Formulario de inscripción no encontrado.</div>';
            } else {
                extract($view_data, EXTR_SKIP);
                require $view_file;
                if (isset($_GET['focus']) && (string) $_GET['focus'] === 'inscritos') {
                    echo '<script>document.addEventListener("DOMContentLoaded",function(){var t=document.getElementById("count_inscritos")||document.querySelector(".col-insc-equipos,.card-header.bg-success");if(t){t.scrollIntoView({behavior:"smooth",block:"start"});}});</script>';
                }
            }
        }
    }
} catch (Throwable $e) {
    echo '<div class="fvd-embed-empty"><strong>Error:</strong> ' . htmlspecialchars($e->getMessage()) . '</div>';
}
?>
<script src="<?= htmlspecialchars($legacyVendor) ?>/bootstrap/js/bootstrap.bundle.min.js" defer></script>
</body>
</html>
