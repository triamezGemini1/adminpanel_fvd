<?php

declare(strict_types=1);

namespace V2\Core;

use PDO;
use RuntimeException;

/**
 * Panel operativo regional — solo alcance de la asociación en sesión.
 */
final class DashboardAsociacion
{
    public function __construct(
        private readonly PDO $pdo,
        private readonly Atleta $atleta,
        private readonly Solicitud $solicitud,
        private readonly Finanzas $finanzas,
    ) {
    }

    /**
     * Resuelve asociación exclusivamente desde el perfil de sesión (nunca GET/POST).
     */
    public static function asociacionIdFromProfile(array $profile): int
    {
        $clubId = (int) ($profile['club_id'] ?? 0);
        if ($clubId > 0) {
            return $clubId;
        }

        return (int) ($profile['entidad'] ?? 0);
    }

    /**
     * @return array<string, mixed>
     */
    public function dashboardData(int $asociacionId): array
    {
        if ($asociacionId <= 0) {
            throw new RuntimeException('El admin de asociación no tiene entidad vinculada en sesión.', 403);
        }

        $kpis = $this->kpisRegionales($asociacionId);
        $badges = $this->badgesTramites($asociacionId);

        return [
            'asociacion_id' => $asociacionId,
            'asociacion_nombre' => $this->nombreAsociacion($asociacionId),
            'fecha' => date('d/m/Y'),
            'kpis' => $kpis,
            'badges' => $badges,
            'matriz' => $this->matrizOperativa($badges, $asociacionId),
        ];
    }

    /**
     * Listado regional para RENDERERS.gestion_regional (sesión acotada).
     *
     * @return array<string, mixed>
     */
    public function gestionRegional(int $asociacionId): array
    {
        if ($asociacionId <= 0) {
            throw new RuntimeException('Asociación no vinculada.', 403);
        }

        $kpis = $this->kpisRegionales($asociacionId);
        $tramites = $this->solicitud->listar(Solicitud::ESTATUS_PENDIENTE, $asociacionId, 'todas', 100);
        $atletas = $this->listarAtletasLocales($asociacionId, 150);

        return [
            'asociacion_id' => $asociacionId,
            'asociacion_nombre' => $this->nombreAsociacion($asociacionId),
            'kpis' => $kpis,
            'atletas' => $atletas,
            'tramites_pendientes' => $tramites,
            'contadores' => $this->solicitud->contadoresPendientes($asociacionId),
        ];
    }

    /**
     * @return array{
     *   atletas_activos:int,
     *   hombres_activos:int,
     *   mujeres_activas:int,
     *   atletas_inactivos:int,
     *   tramites_pendientes:int,
     *   deuda_saldo:float,
     *   deuda_pendiente_verificacion:float
     * }
     */
    private function kpisRegionales(int $asociacionId): array
    {
        try {
            $st = $this->pdo->prepare(
                "SELECT
                    SUM(CASE WHEN role = 'usuario' AND status = 0 THEN 1 ELSE 0 END) AS activos,
                    SUM(CASE WHEN role = 'usuario' AND status = 0
                        AND (sexo = 'M' OR UPPER(TRIM(sexo)) = 'M' OR sexo = '1') THEN 1 ELSE 0 END) AS hombres_activos,
                    SUM(CASE WHEN role = 'usuario' AND status = 0
                        AND (sexo = 'F' OR UPPER(TRIM(sexo)) = 'F' OR sexo = '2') THEN 1 ELSE 0 END) AS mujeres_activas,
                    SUM(CASE WHEN role = 'usuario' AND status <> 0 THEN 1 ELSE 0 END) AS inactivos
                 FROM usuarios
                 WHERE (club_id = :a1 OR entidad = :a2)"
            );
            $st->execute(['a1' => $asociacionId, 'a2' => $asociacionId]);
            $u = $st->fetch(PDO::FETCH_ASSOC) ?: [];

            $cont = $this->solicitud->contadoresPendientes($asociacionId);
            $saldo = 0.0;
            $pendienteVerif = 0.0;
            try {
                $estado = $this->finanzas->obtenerEstadoCuentaAsociacion($asociacionId);
                $saldo = (float) ($estado['totales']['saldo'] ?? 0);
                $pendienteVerif = (float) ($estado['totales']['pendiente_verificacion'] ?? 0);
            } catch (\Throwable) {
                /* deuda opcional */
            }

            $activos = (int) ($u['activos'] ?? 0);
            $hombres = (int) ($u['hombres_activos'] ?? 0);
            $mujeres = (int) ($u['mujeres_activas'] ?? 0);
            $inactivos = (int) ($u['inactivos'] ?? 0);

            $hombresInact = 0;
            $mujeresInact = 0;
            try {
                $stSex = $this->pdo->prepare(
                    "SELECT
                        SUM(CASE WHEN role = 'usuario' AND status <> 0
                            AND (sexo = 'M' OR UPPER(TRIM(sexo)) = 'M' OR sexo = '1') THEN 1 ELSE 0 END) AS hombres_i,
                        SUM(CASE WHEN role = 'usuario' AND status <> 0
                            AND (sexo = 'F' OR UPPER(TRIM(sexo)) = 'F' OR sexo = '2') THEN 1 ELSE 0 END) AS mujeres_i
                     FROM usuarios
                     WHERE (club_id = :a1 OR entidad = :a2)"
                );
                $stSex->execute(['a1' => $asociacionId, 'a2' => $asociacionId]);
                $sx = $stSex->fetch(PDO::FETCH_ASSOC) ?: [];
                $hombresInact = (int) ($sx['hombres_i'] ?? 0);
                $mujeresInact = (int) ($sx['mujeres_i'] ?? 0);
            } catch (\Throwable) {
                /* opcional */
            }

            $torneosActivos = 0;
            $proximos = 0;
            try {
                $stTor = $this->pdo->prepare(
                    "SELECT
                        SUM(CASE WHEN estatus = 1 THEN 1 ELSE 0 END) AS activos,
                        SUM(CASE WHEN estatus = 1 AND fechator IS NOT NULL AND fechator > CURDATE() THEN 1 ELSE 0 END) AS proximos
                     FROM tournaments
                     WHERE entidad = :e OR club_responsable = :c OR club_responsable = :c2"
                );
                $stTor->execute(['e' => $asociacionId, 'c' => $asociacionId, 'c2' => $asociacionId]);
                $t = $stTor->fetch(PDO::FETCH_ASSOC) ?: [];
                $torneosActivos = (int) ($t['activos'] ?? 0);
                $proximos = (int) ($t['proximos'] ?? 0);
            } catch (\Throwable) {
                /* opcionales */
            }

            return [
                /* Alias legado (gestión / emulación) */
                'atletas_activos' => $activos,
                'atletas_inactivos' => $inactivos,
                'tramites_pendientes' => (int) ($cont['pendiente'] ?? 0),
                'deuda_saldo' => $saldo,
                'deuda_pendiente_verificacion' => $pendienteVerif,
                /* Mismos keys que Admin General (home SPA unificado) */
                'activos' => $activos,
                'hombres_activos' => $hombres,
                'mujeres_activas' => $mujeres,
                'total_atletas' => $activos + $inactivos,
                'asociaciones' => 1,
                'inactivos' => $inactivos,
                'hombres_inactivos' => $hombresInact,
                'mujeres_inactivas' => $mujeresInact,
                'torneos_activos' => $torneosActivos,
                'proximos_eventos' => $proximos,
            ];
        } catch (\Throwable $e) {
            throw new RuntimeException('No se pudieron calcular KPIs regionales: ' . $e->getMessage(), 0, $e);
        }
    }

    /**
     * @return array{afiliacion:int,carnet:int,traspaso:int}
     */
    private function badgesTramites(int $asociacionId): array
    {
        $c = $this->solicitud->contadoresPendientes($asociacionId);

        return [
            'afiliacion' => (int) ($c['afiliacion'] ?? 0),
            'carnet' => (int) ($c['carnet'] ?? 0),
            'traspaso' => (int) ($c['traspaso'] ?? 0),
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function listarAtletasLocales(int $asociacionId, int $limite = 150): array
    {
        $limite = max(1, min(300, $limite));
        $st = $this->pdo->prepare(
            "SELECT id, nombre, username, email, cedula, sexo, fechnac, numfvd, categ,
                    club_id, entidad, status, is_active
             FROM usuarios
             WHERE role = 'usuario' AND (club_id = :a1 OR entidad = :a2)
             ORDER BY nombre ASC
             LIMIT {$limite}"
        );
        $st->execute(['a1' => $asociacionId, 'a2' => $asociacionId]);
        $rows = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];

        $out = [];
        foreach ($rows as $row) {
            $categoria = '';
            $fechnac = trim((string) ($row['fechnac'] ?? ''));
            if ($fechnac !== '') {
                try {
                    $categoria = $this->atleta->calcularCategoria($fechnac);
                } catch (\Throwable) {
                    $categoria = '';
                }
            }
            $out[] = [
                'id' => (int) ($row['id'] ?? 0),
                'nombre' => trim((string) ($row['nombre'] ?? '')),
                'cedula' => trim((string) ($row['cedula'] ?? '')),
                'sexo' => trim((string) ($row['sexo'] ?? '')),
                'numfvd' => (int) ($row['numfvd'] ?? 0),
                'categoria' => $categoria,
                'status' => (int) ($row['status'] ?? 0),
                'activo' => ((int) ($row['status'] ?? 0) === 0),
            ];
        }

        return $out;
    }

    /**
     * Matriz alineada al panel admin general (4 bloques pastel + misma navegación SPA).
     *
     * @param array{afiliacion:int,carnet:int,traspaso:int} $badges
     * @return list<array<string, mixed>>
     */
    private function matrizOperativa(array $badges, int $asociacionId): array
    {
        $asocParams = ['asociacion_id' => $asociacionId];

        return [
            [
                'id' => 'servicios',
                'titulo' => 'Servicios',
                'items' => [
                    $this->item([
                        'id' => 'calendario',
                        'label' => 'Calendario',
                        'action' => 'calendario',
                        'page' => 'calendario',
                        'api' => 'api/campeonatos/calendario.php',
                        'params' => [],
                        'status' => 'active',
                        'renderer' => 'calendario',
                        'highlight' => true,
                    ]),
                    $this->item([
                        'id' => 'mi_organizacion',
                        'label' => 'Mi organización',
                        'action' => 'mi_asociacion',
                        'page' => 'organizaciones',
                        'api' => 'api/admin_general/asociacion_detalle.php',
                        'params' => ['id' => $asociacionId],
                        'status' => 'active',
                        'renderer' => 'mi_asociacion',
                    ]),
                ],
            ],
            [
                'id' => 'solicitudes',
                'titulo' => 'Solicitudes',
                'items' => [
                    $this->item([
                        'id' => 'afiliaciones',
                        'label' => 'Afiliación',
                        'action' => 'solicitudes',
                        'page' => 'afiliar_atleta',
                        'api' => 'api/solicitudes/listar.php',
                        'src' => 'pages/asociacion/afiliar.php',
                        'params' => array_merge($asocParams, [
                            'tipo' => 'afiliacion',
                            'estatus' => 'todas',
                            'page' => 1,
                            'per_page' => 15,
                            'q' => '',
                        ]),
                        'status' => 'active',
                        'renderer' => 'solicitudes',
                        'badge' => $badges['afiliacion'],
                    ]),
                    $this->item([
                        'id' => 'carnets',
                        'label' => 'Carnets',
                        'action' => 'solicitudes',
                        'page' => 'solicitud_carnet',
                        'api' => 'api/solicitudes/listar.php',
                        'params' => array_merge($asocParams, [
                            'tipo' => 'carnet',
                            'estatus' => 'todas',
                            'page' => 1,
                            'per_page' => 15,
                            'q' => '',
                        ]),
                        'status' => 'active',
                        'renderer' => 'solicitudes',
                        'badge' => $badges['carnet'],
                    ]),
                    $this->item([
                        'id' => 'traspasos',
                        'label' => 'Traspasos',
                        'action' => 'solicitudes',
                        'page' => 'solicitud_traspaso',
                        'api' => 'api/solicitudes/listar.php',
                        'params' => array_merge($asocParams, [
                            'tipo' => 'traspaso',
                            'estatus' => 'todas',
                            'page' => 1,
                            'per_page' => 15,
                            'q' => '',
                        ]),
                        'status' => 'active',
                        'renderer' => 'solicitudes',
                        'badge' => $badges['traspaso'],
                    ]),
                ],
            ],
            [
                'id' => 'operaciones',
                'titulo' => 'Operaciones',
                'items' => [
                    $this->item([
                        'id' => 'inscripciones',
                        'label' => 'Inscripciones',
                        'action' => 'inscripciones',
                        'page' => 'inscripciones_torneo',
                        'api' => null,
                        'src' => 'pages/asociacion/inscribir.php',
                        'params' => $asocParams,
                        'status' => 'active',
                        'renderer' => 'iframe_embed',
                    ]),
                    $this->item([
                        'id' => 'gestion_inscritos',
                        'label' => 'Gestión de inscritos',
                        'action' => 'gestion_inscritos',
                        'page' => 'gestion_inscritos',
                        'api' => null,
                        'src' => 'pages/asociacion/inscribir.php',
                        'params' => array_merge($asocParams, ['focus' => 'inscritos']),
                        'status' => 'active',
                        'renderer' => 'iframe_embed',
                    ]),
                ],
            ],
            [
                'id' => 'finanzas',
                'titulo' => 'Finanzas',
                'items' => [
                    $this->item([
                        'id' => 'estado_cuentas',
                        'label' => 'Estado de cuentas',
                        'action' => 'finanzas_resumen',
                        'page' => 'finanzas/resumen_asociacion',
                        'api' => 'api/finanzas/resumen_asociacion.php',
                        'params' => $asocParams,
                        'status' => 'active',
                        'renderer' => 'finanzas_resumen',
                    ]),
                    $this->item([
                        'id' => 'registro_gastos',
                        'label' => 'Registro de gastos',
                        'action' => 'finanzas_gastos',
                        'page' => 'finanzas/registro_gastos',
                        'api' => 'api/finanzas/registro_gastos.php',
                        'params' => $asocParams,
                        'status' => 'active',
                        'renderer' => 'finanzas_gastos',
                    ]),
                    $this->item([
                        'id' => 'ranking_numfvd',
                        'label' => 'Ranking NUMFVD',
                        'action' => 'ranking_numfvd',
                        'page' => 'ranking_numfvd_admin',
                        'api' => 'api/finanzas/ranking_listar.php',
                        'params' => ['limite' => 100, 'sexo' => 'F'],
                        'status' => 'active',
                        'renderer' => 'ranking_numfvd',
                    ]),
                ],
            ],
        ];
    }

    /**
     * @param array<string, mixed> $cfg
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
            'src' => isset($cfg['src']) && trim((string) $cfg['src']) !== ''
                ? trim((string) $cfg['src'])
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

    private function nombreAsociacion(int $asociacionId): string
    {
        try {
            $st = $this->pdo->prepare(
                'SELECT nombre FROM clubes WHERE id = ? OR entidad = ? ORDER BY id ASC LIMIT 1'
            );
            $st->execute([$asociacionId, $asociacionId]);
            $n = preg_replace('/\s+/u', ' ', trim((string) ($st->fetchColumn() ?: ''))) ?? '';
            if ($n !== '') {
                return $n;
            }
        } catch (\Throwable) {
            /* ignore */
        }

        return 'Asociación #' . $asociacionId;
    }
}
