<?php

declare(strict_types=1);

require_once __DIR__ . '/../config/auth.php';
require_once __DIR__ . '/../lib/app_helpers.php';
require_once __DIR__ . '/../lib/FvdInstitutionalScope.php';

if (!FvdInstitutionalScope::isEnabled()) {
    header('Location: ' . AppHelpers::dashboard('tournaments', ['action' => 'list']));
    exit;
}

Auth::requireRole(['admin_general']);

if (!defined('FVD_CAMPEONATOS_HUB')) {
    define('FVD_CAMPEONATOS_HUB', true);
}

$action = trim((string) ($_GET['action'] ?? ''));

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && in_array($action, ['save', 'update'], true)) {
    require __DIR__ . '/tournaments.php';
    return;
}

if (in_array($action, ['new', 'edit', 'view', 'delete'], true)) {
    require __DIR__ . '/tournaments.php';
    return;
}

require_once __DIR__ . '/../lib/DashboardData.php';

$current_user = Auth::user();
$fvd_torneos_dias_ventana = 15;
$torneosLinea = DashboardData::torneosLineaParaHome('admin_general', is_array($current_user) ? $current_user : []);
$fvd_torneos_tabla = DashboardData::filtrarTorneosHomeDashboard(
    $torneosLinea['en_proceso'] ?? [],
    $torneosLinea['por_realizar'] ?? [],
    $fvd_torneos_dias_ventana
);
$fvd_torneos_hide_ver_todos = true;
$fvd_torneos_institutional = true;

$success_message = $_GET['success'] ?? null;
$error_message = $_GET['error'] ?? null;
$urlPanel = AppHelpers::dashboard('home');
$urlNuevoTorneo = AppHelpers::tournamentsAdminPage(['action' => 'new', 'clase' => 1]);
?>
<div class="fvd-dashboard-stats fvd-campeonatos-page w-full max-w-full p-3 md:p-4 fade-in">
    <nav aria-label="breadcrumb" class="mb-3">
        <ol class="breadcrumb breadcrumb--fvd mb-0">
            <li class="breadcrumb-item"><a href="<?= htmlspecialchars($urlPanel) ?>">Panel</a></li>
            <li class="breadcrumb-item active">Campeonatos y torneos</li>
        </ol>
    </nav>

    <?php if (!empty($success_message)): ?>
        <div class="alert alert-success alert-dismissible fade show text-sm py-2 mb-2" role="alert">
            <i class="fas fa-check-circle me-2"></i><?= htmlspecialchars((string) $success_message) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <?php if (!empty($error_message)): ?>
        <div class="alert alert-danger alert-dismissible fade show text-sm py-2 mb-2" role="alert">
            <i class="fas fa-exclamation-triangle me-2"></i><?= htmlspecialchars((string) $error_message) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <?php include __DIR__ . '/../public/includes/views/dashboard/_fvd_campeonatos_programados.php'; ?>
</div>
