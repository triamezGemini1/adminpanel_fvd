<?php

declare(strict_types=1);

namespace V2\Core;

use PDO;
use RuntimeException;
use V2\Config\EnvLoader;

/**
 * Resumen nacional del panel admin general (KPIs + badges supervisión + matriz operativa).
 */
final class Dashboard
{
    private const FVD_ORG_ID = 1;

    public function __construct(private readonly PDO $pdo)
    {
    }

    /**
     * @return array{
     *   activos:int,
     *   hombres_activos:int,
     *   mujeres_activas:int,
     *   total_atletas:int,
     *   asociaciones:int,
     *   inactivos:int,
     *   hombres_inactivos:int,
     *   mujeres_inactivas:int,
     *   torneos_activos:int,
     *   proximos_eventos:int,
     *   solicitudes:array{afiliacion:int,carnet:int,traspaso:int}
     * }
     */
    public function resumenNacional(): array
    {
        try {
            $st = $this->pdo->query(
                "SELECT
                    SUM(CASE WHEN role = 'usuario' AND status = 0 THEN 1 ELSE 0 END) AS activos,
                    SUM(CASE WHEN role = 'usuario' AND status = 0
                        AND (sexo = 'M' OR UPPER(TRIM(sexo)) = 'M' OR sexo = '1') THEN 1 ELSE 0 END) AS hombres_activos,
                    SUM(CASE WHEN role = 'usuario' AND status = 0
                        AND (sexo = 'F' OR UPPER(TRIM(sexo)) = 'F' OR sexo = '2') THEN 1 ELSE 0 END) AS mujeres_activas,
                    SUM(CASE WHEN role = 'usuario' THEN 1 ELSE 0 END) AS total_atletas,
                    SUM(CASE WHEN role = 'usuario' AND status <> 0 THEN 1 ELSE 0 END) AS inactivos,
                    SUM(CASE WHEN role = 'usuario' AND status <> 0
                        AND (sexo = 'M' OR UPPER(TRIM(sexo)) = 'M' OR sexo = '1') THEN 1 ELSE 0 END) AS hombres_inactivos,
                    SUM(CASE WHEN role = 'usuario' AND status <> 0
                        AND (sexo = 'F' OR UPPER(TRIM(sexo)) = 'F' OR sexo = '2') THEN 1 ELSE 0 END) AS mujeres_inactivas
                 FROM usuarios"
            );
            $u = $st->fetch(PDO::FETCH_ASSOC) ?: [];

            $asociaciones = (int) $this->pdo->query(
                'SELECT COUNT(*) FROM clubes WHERE estatus = 1'
            )->fetchColumn();

            $torneosActivos = 0;
            $proximos = 0;
            try {
                $torneosActivos = (int) $this->pdo->query(
                    'SELECT COUNT(*) FROM tournaments WHERE estatus = 1'
                )->fetchColumn();
                $proximos = (int) $this->pdo->query(
                    "SELECT COUNT(*) FROM tournaments
                     WHERE estatus = 1 AND fechator IS NOT NULL AND fechator > CURDATE()"
                )->fetchColumn();
            } catch (\Throwable) {
                /* columnas/tabla opcionales */
            }

            return [
                'activos' => (int) ($u['activos'] ?? 0),
                'hombres_activos' => (int) ($u['hombres_activos'] ?? 0),
                'mujeres_activas' => (int) ($u['mujeres_activas'] ?? 0),
                'total_atletas' => (int) ($u['total_atletas'] ?? 0),
                'asociaciones' => $asociaciones,
                'inactivos' => (int) ($u['inactivos'] ?? 0),
                'hombres_inactivos' => (int) ($u['hombres_inactivos'] ?? 0),
                'mujeres_inactivas' => (int) ($u['mujeres_inactivas'] ?? 0),
                'torneos_activos' => $torneosActivos,
                'proximos_eventos' => $proximos,
                'solicitudes' => $this->panelBadges(),
            ];
        } catch (\Throwable $e) {
            throw new RuntimeException('No se pudo calcular el resumen nacional: ' . $e->getMessage(), 0, $e);
        }
    }

    /**
     * Contadores de trámites pendientes (Supervisión).
     *
     * @return array{afiliacion:int,carnet:int,traspaso:int,comentarios:int}
     */
    public function panelBadges(): array
    {
        $solicitudes = [
            'afiliacion' => 0,
            'carnet' => 0,
            'traspaso' => 0,
            'comentarios' => 0,
        ];

        try {
            $qs = $this->pdo->query(
                "SELECT tipo, COUNT(*) AS n
                 FROM movimiento_torneo
                 WHERE estatus = 0
                   AND tipo IN ('afiliacion','carnet','traspaso')
                 GROUP BY tipo"
            );
            foreach ($qs->fetchAll(PDO::FETCH_ASSOC) as $row) {
                $tipo = trim((string) ($row['tipo'] ?? ''));
                if (isset($solicitudes[$tipo])) {
                    $solicitudes[$tipo] = (int) ($row['n'] ?? 0);
                }
            }
        } catch (\Throwable) {
            /* tabla movimiento_torneo puede variar */
        }

        try {
            $chk = $this->pdo->query("SHOW TABLES LIKE 'comentariossugerencias'");
            if ($chk && $chk->rowCount() > 0) {
                $solicitudes['comentarios'] = (int) $this->pdo->query(
                    "SELECT COUNT(*) FROM comentariossugerencias WHERE estatus = 'pendiente'"
                )->fetchColumn();
            }
        } catch (\Throwable) {
            /* tabla opcional */
        }

        return $solicitudes;
    }

    /**
     * Payload completo para el panel operativo del Admin General.
     *
     * @return array<string, mixed>
     */
    public function dashboardData(): array
    {
        $modulosExtendidos = $this->adminModulesEnabled();
        $institutional = $this->institutionalOnly();
        $badges = $this->panelBadges();
        $kpis = $this->resumenNacional();

        return [
            'fvd_org_id' => self::FVD_ORG_ID,
            'modulos_extendidos' => $modulosExtendidos,
            'institutional' => $institutional,
            'fecha' => date('d/m/Y'),
            'kpis' => [
                'activos' => $kpis['activos'],
                'hombres_activos' => $kpis['hombres_activos'],
                'mujeres_activas' => $kpis['mujeres_activas'],
                'total_atletas' => $kpis['total_atletas'],
                'asociaciones' => $kpis['asociaciones'],
                'inactivos' => $kpis['inactivos'],
                'hombres_inactivos' => $kpis['hombres_inactivos'],
                'mujeres_inactivas' => $kpis['mujeres_inactivas'],
                'torneos_activos' => $kpis['torneos_activos'],
                'proximos_eventos' => $kpis['proximos_eventos'],
            ],
            'badges' => [
                'solicitudes_afiliacion_pendiente' => $badges['afiliacion'],
                'solicitudes_carnet_pendiente' => $badges['carnet'],
                'solicitudes_traspaso_pendiente' => $badges['traspaso'],
                'comentarios_pendientes' => $badges['comentarios'],
            ],
            'matriz' => $this->matrizOperativa($modulosExtendidos, $institutional, $badges),
        ];
    }

    /**
     * Matriz de accesos SPA: Servicios / Supervisión / Operaciones / Finanzas.
     * Cada ítem expone action + page legado + api JSON (nunca href PHP).
     *
     * status: active | pending | disabled
     *
     * @param array{afiliacion:int,carnet:int,traspaso:int,comentarios:int} $badges
     * @return list<array<string, mixed>>
     */
    private function matrizOperativa(bool $modulosExtendidos, bool $institutional, array $badges): array
    {
        $bloques = [];

        $servicios = [
            'id' => 'servicios',
            'titulo' => 'Servicios',
            'items' => [
                $this->item([
                    'id' => 'calendario',
                    'label' => 'Ver calendario',
                    'action' => 'calendario',
                    'page' => 'calendario',
                    'api' => 'api/campeonatos/calendario.php',
                    'params' => [],
                    'status' => 'active',
                    'renderer' => 'calendario',
                    'highlight' => true,
                ]),
                $this->item([
                    'id' => 'organizacion',
                    'label' => 'Mi organización',
                    'action' => 'organizacion',
                    'page' => 'organizaciones',
                    'api' => 'api/admin_general/organizacion_detalle.php',
                    'params' => [],
                    'status' => 'active',
                    'renderer' => 'organizacion',
                ]),
                $this->item([
                    'id' => 'asociaciones',
                    'label' => 'Asociaciones',
                    'action' => 'asociaciones',
                    'page' => 'clubs',
                    'api' => 'api/admin_general/asociaciones_listar.php',
                    'params' => ['page' => 1, 'per_page' => 15, 'estatus' => 'todos'],
                    'status' => 'active',
                    'renderer' => 'asociaciones',
                ]),
                $this->item([
                    'id' => 'usuarios',
                    'label' => 'Atletas y usuarios',
                    'action' => 'usuarios',
                    'page' => 'users',
                    'api' => 'api/usuarios/listar_atletas.php',
                    'params' => ['page' => 1, 'per_page' => 15, 'asociacion_id' => 0],
                    'status' => 'active',
                    'renderer' => 'usuarios',
                ]),
            ],
        ];
        if ($modulosExtendidos) {
            $servicios['items'][] = $this->item([
                'id' => 'asociacion_panel',
                'label' => 'Panel admin asoc',
                'action' => 'asociacion_panel',
                'page' => 'asociacion_panel',
                    'api' => 'api/admin_general/emular_asociacion.php',
                    'params' => ['asociacion_id' => 0],
                    'status' => 'active',
                    'renderer' => 'emular_asociacion',
                ]);
        }
        $bloques[] = $servicios;

        if ($modulosExtendidos) {
            $bloques[] = [
                'id' => 'supervision',
                'titulo' => 'Supervisión',
                'items' => [
                    $this->item([
                        'id' => 'afiliaciones',
                        'label' => 'Solicitudes afiliaciones',
                        'action' => 'solicitudes',
                        'page' => 'solicitudes_asociacion',
                        'api' => 'api/solicitudes/listar.php',
                        'params' => [
                            'tipo' => 'afiliacion',
                            'estatus' => 'pendiente',
                            'asociacion_id' => 0,
                            'page' => 1,
                            'per_page' => 15,
                        ],
                        'status' => 'active',
                        'badge' => $badges['afiliacion'],
                        'renderer' => 'solicitudes',
                    ]),
                    $this->item([
                        'id' => 'carnets',
                        'label' => 'Solicitudes carnets',
                        'action' => 'solicitudes',
                        'page' => 'solicitudes_asociacion',
                        'api' => 'api/solicitudes/listar.php',
                        'params' => [
                            'tipo' => 'carnet',
                            'estatus' => 'pendiente',
                            'asociacion_id' => 0,
                            'page' => 1,
                            'per_page' => 15,
                        ],
                        'status' => 'active',
                        'badge' => $badges['carnet'],
                        'renderer' => 'solicitudes',
                    ]),
                    $this->item([
                        'id' => 'traspasos',
                        'label' => 'Solicitudes traspasos',
                        'action' => 'solicitudes',
                        'page' => 'solicitudes_asociacion',
                        'api' => 'api/solicitudes/listar.php',
                        'params' => [
                            'tipo' => 'traspaso',
                            'estatus' => 'pendiente',
                            'asociacion_id' => 0,
                            'page' => 1,
                            'per_page' => 15,
                        ],
                        'status' => 'active',
                        'badge' => $badges['traspaso'],
                        'renderer' => 'solicitudes',
                    ]),
                ],
            ];
        }

        $opsItems = [];
        if ($institutional) {
            $opsItems[] = $this->item([
                'id' => 'campeonatos',
                'label' => 'Campeonatos y torneos',
                'action' => 'campeonatos',
                'page' => 'campeonatos',
                'api' => 'api/campeonatos/listar.php',
                'params' => [
                    'estatus' => 'todos',
                    'clase' => 'todas',
                    'page' => 1,
                    'per_page' => 15,
                    'q' => '',
                ],
                'status' => 'active',
                'highlight' => true,
                'renderer' => 'campeonatos',
            ]);
        } else {
            $opsItems[] = $this->item([
                'id' => 'torneos',
                'label' => 'Torneos',
                'action' => 'campeonatos',
                'page' => 'torneo_gestion',
                'api' => 'api/campeonatos/listar.php',
                'params' => [
                    'estatus' => 'todos',
                    'clase' => 'todas',
                    'page' => 1,
                    'per_page' => 15,
                    'q' => '',
                ],
                'status' => 'active',
                'renderer' => 'campeonatos',
            ]);
        }
        $opsItems[] = $this->item([
            'id' => 'notificaciones',
            'label' => 'Notificaciones masivas',
            'action' => 'notificaciones',
            'page' => 'notificaciones_masivas',
            'api' => null,
            'status' => 'disabled',
            'enabled' => false,
        ]);
        $bloques[] = [
            'id' => 'operaciones',
            'titulo' => 'Operaciones',
            'items' => $opsItems,
        ];

        if ($modulosExtendidos) {
            $bloques[] = [
                'id' => 'finanzas',
                'titulo' => 'Finanzas',
                'items' => [
                    $this->item([
                        'id' => 'estado_cuentas',
                        'label' => 'Estado de cuentas',
                        'action' => 'finanzas_resumen',
                        'page' => 'finanzas/resumen_asociacion',
                        'api' => 'api/finanzas/resumen_asociacion.php',
                        'params' => ['asociacion_id' => 0],
                        'status' => 'active',
                        'renderer' => 'finanzas_resumen',
                    ]),
                    $this->item([
                        'id' => 'registro_gastos',
                        'label' => 'Registro de gastos',
                        'action' => 'finanzas_gastos',
                        'page' => 'finanzas/registro_gastos',
                        'api' => 'api/finanzas/registro_gastos.php',
                        'params' => [],
                        'status' => 'active',
                        'renderer' => 'finanzas_gastos',
                    ]),
                    $this->item([
                        'id' => 'resultado_evento',
                        'label' => 'Resultado del evento',
                        'action' => 'finanzas_resultado',
                        'page' => 'finanzas/resultado_evento',
                        'api' => 'api/finanzas/resultado_evento.php',
                        'params' => [],
                        'status' => 'active',
                        'renderer' => 'finanzas_resultado',
                        'requires' => ['torneo_id'],
                    ]),
                    $this->item([
                        'id' => 'ranking_numfvd',
                        'label' => 'Ranking NUMFVD',
                        'action' => 'ranking_numfvd',
                        'page' => 'ranking_numfvd_admin',
                        'api' => 'api/finanzas/ranking_listar.php',
                        'params' => ['limite' => 200, 'sexo' => 'F'],
                        'status' => 'active',
                        'renderer' => 'ranking_numfvd',
                    ]),
                ],
            ];
        }

        return $bloques;
    }

    /**
     * @param array{
     *   id:string,
     *   label:string,
     *   action:string,
     *   page:string,
     *   api:?string,
     *   params?:array<string, scalar>|null,
     *   status?:string,
     *   highlight?:bool,
     *   enabled?:bool,
     *   badge?:int|null,
     *   renderer?:string|null,
     *   requires?:list<string>
     * } $cfg
     * @return array<string, mixed>
     */
    private function item(array $cfg): array
    {
        $status = trim((string) ($cfg['status'] ?? 'pending'));
        if (!in_array($status, ['active', 'pending', 'disabled'], true)) {
            $status = 'pending';
        }

        $enabled = array_key_exists('enabled', $cfg)
            ? (bool) $cfg['enabled']
            : ($status === 'active' || $status === 'pending');

        if ($status === 'disabled') {
            $enabled = false;
        }

        return [
            'id' => trim((string) $cfg['id']),
            'label' => trim((string) $cfg['label']),
            'action' => trim((string) $cfg['action']),
            'page' => trim((string) $cfg['page']),
            'api' => isset($cfg['api']) && $cfg['api'] !== null && trim((string) $cfg['api']) !== ''
                ? trim((string) $cfg['api'])
                : null,
            'params' => is_array($cfg['params'] ?? null) ? $cfg['params'] : [],
            'status' => $status,
            'enabled' => $enabled,
            'renderer' => isset($cfg['renderer']) && trim((string) $cfg['renderer']) !== ''
                ? trim((string) $cfg['renderer'])
                : null,
            'badge' => array_key_exists('badge', $cfg) && $cfg['badge'] !== null
                ? (int) $cfg['badge']
                : null,
            'requires' => array_values($cfg['requires'] ?? []),
            'highlight' => (bool) ($cfg['highlight'] ?? false),
        ];
    }

    private function adminModulesEnabled(): bool
    {
        $raw = EnvLoader::get('FVD_ADMIN_ENABLED', true);

        return filter_var($raw, FILTER_VALIDATE_BOOLEAN);
    }

    private function institutionalOnly(): bool
    {
        $raw = EnvLoader::get('FVD_INSTITUTIONAL_ONLY', true);

        return filter_var($raw, FILTER_VALIDATE_BOOLEAN);
    }
}
