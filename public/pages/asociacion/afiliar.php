<?php

declare(strict_types=1);

/**
 * Formulario de afiliación (CRUD afiliados) embebido en el workspace SPA.
 */

require_once dirname(__DIR__, 3) . DIRECTORY_SEPARATOR . 'lib' . DIRECTORY_SEPARATOR . 'V2LegacyBridge.php';

V2LegacyBridge::boot(true);

$legacyBase = '/adminpanel_fvd/public_legacy';
$module = dirname(__DIR__, 3) . DIRECTORY_SEPARATOR . 'modules' . DIRECTORY_SEPARATOR . 'asociacion' . DIRECTORY_SEPARATOR . 'afiliar_atleta.php';

if (!is_file($module)) {
    http_response_code(500);
    echo '<p>Formulario de afiliación no encontrado.</p>';
    exit;
}

?><!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Afiliación de atleta</title>
  <link href="<?= htmlspecialchars($legacyBase) ?>/assets/vendor/bootstrap/css/bootstrap.min.css" rel="stylesheet">
  <link href="<?= htmlspecialchars($legacyBase) ?>/assets/vendor/fontawesome/css/all.min.css" rel="stylesheet">
  <style>
    html, body {
      margin: 0;
      padding: 0;
      height: 100%;
      overflow: hidden;
      background: #e8edf3;
    }
    body.fvd-embed {
      overflow-y: auto;
      height: 100%;
      padding: 0.65rem 0.75rem 1rem;
      background: #e8edf3;
    }
    body.fvd-embed .breadcrumb,
    body.fvd-embed .afiliacion-list-pane {
      display: none !important;
    }
    body.fvd-embed .afiliacion-page-split {
      grid-template-columns: 1fr !important;
    }
    body.fvd-embed .fvd-afiliacion-wrap {
      max-width: 100%;
      margin: 0;
      padding: 0;
      background: transparent;
    }
    body.fvd-embed .afiliacion-card--celeste {
      max-width: 100%;
    }
    body.fvd-embed .afiliacion-form-cols {
      grid-template-columns: minmax(0, 1.2fr) minmax(14rem, 0.8fr) !important;
    }
    @media (max-width: 640px) {
      body.fvd-embed .afiliacion-form-cols {
        grid-template-columns: 1fr !important;
      }
    }
  </style>
</head>
<body class="fvd-embed">
<?php require $module; ?>
<script src="<?= htmlspecialchars($legacyBase) ?>/assets/vendor/bootstrap/js/bootstrap.bundle.min.js" defer></script>
</body>
</html>
