<?php

declare(strict_types=1);

namespace V2\Core;

use PDO;
use RuntimeException;

/**
 * Panel del atleta / usuario_comun — perfil + categoría + historial de participaciones.
 */
final class DashboardUsuario
{
    public function __construct(
        private readonly PDO $pdo,
        private readonly Atleta $atleta,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function dashboardData(int $userId): array
    {
        if ($userId <= 0) {
            throw new RuntimeException('Usuario no autenticado.', 401);
        }

        $perfil = $this->perfilConCategoria($userId);
        $historial = $this->historialParticipaciones($userId);

        return [
            'fecha' => date('d/m/Y'),
            'perfil' => $perfil,
            'historial' => $historial,
            'kpis' => [
                'participaciones' => count($historial),
                'categoria' => (string) ($perfil['categoria'] ?? ''),
                'numfvd' => (int) ($perfil['numfvd'] ?? 0),
                'activo' => !empty($perfil['activo']) ? 1 : 0,
            ],
            'badges' => [],
            'matriz' => $this->matrizOperativa(count($historial)),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function perfilConCategoria(int $userId): array
    {
        $row = $this->atleta->encontrarPorId($userId);
        if ($row === null) {
            // Fallback: puede ser admin_club actuando como usuario_comun
            $st = $this->pdo->prepare(
                'SELECT id, nombre, username, email, cedula, nacionalidad, sexo, fechnac,
                        numfvd, categ, club_id, entidad, status, is_active, role, celular
                 FROM usuarios WHERE id = ? LIMIT 1'
            );
            $st->execute([$userId]);
            $fetched = $st->fetch(PDO::FETCH_ASSOC);
            if (!is_array($fetched)) {
                throw new RuntimeException('Perfil de usuario no encontrado.', 404);
            }
            $row = $fetched;
        }

        $fechnac = trim((string) ($row['fechnac'] ?? ''));
        $categoria = '';
        $categoria_code = (int) ($row['categ'] ?? 0);
        if ($fechnac !== '') {
            try {
                $categoria = $this->atleta->calcularCategoria($fechnac);
                $categoria_code = $this->atleta->codigoCategoria($categoria);
            } catch (\Throwable) {
                $categoria = '';
            }
        }

        return [
            'user_id' => (int) ($row['id'] ?? $userId),
            'nombre' => trim((string) ($row['nombre'] ?? '')),
            'username' => trim((string) ($row['username'] ?? '')),
            'email' => trim((string) ($row['email'] ?? '')),
            'cedula' => trim((string) ($row['cedula'] ?? '')),
            'nacionalidad' => trim((string) ($row['nacionalidad'] ?? '')),
            'sexo' => trim((string) ($row['sexo'] ?? '')),
            'fechnac' => $fechnac,
            'celular' => trim((string) ($row['celular'] ?? '')),
            'numfvd' => (int) ($row['numfvd'] ?? 0),
            'club_id' => (int) ($row['club_id'] ?? 0),
            'entidad' => (int) ($row['entidad'] ?? 0),
            'categoria' => $categoria,
            'categoria_code' => $categoria_code,
            'status' => (int) ($row['status'] ?? 0),
            'activo' => ((int) ($row['status'] ?? 0) === Atleta::STATUS_ACTIVO),
            'db_role' => trim((string) ($row['role'] ?? '')),
        ];
    }

    /**
     * Historial desde movimiento_torneo del usuario.
     *
     * @return list<array<string, mixed>>
     */
    public function historialParticipaciones(int $userId, int $limite = 100): array
    {
        $limite = max(1, min(200, $limite));
        $out = [];

        try {
            $st = $this->pdo->prepare(
                "SELECT m.id, m.tipo, m.estatus, m.torneo_id, m.asociacion_id, m.created_at,
                        m.cedula, m.numfvd, m.sexo,
                        t.nombre AS torneo_nombre, t.fechator AS torneo_fecha
                 FROM movimiento_torneo m
                 LEFT JOIN tournaments t ON t.id = m.torneo_id
                 WHERE m.id_usuario = ?
                 ORDER BY m.id DESC
                 LIMIT {$limite}"
            );
            $st->execute([$userId]);
            foreach ($st->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
                $out[] = [
                    'id' => (int) ($row['id'] ?? 0),
                    'tipo' => trim((string) ($row['tipo'] ?? '')),
                    'estatus' => (int) ($row['estatus'] ?? 0),
                    'torneo_id' => (int) ($row['torneo_id'] ?? 0),
                    'torneo_nombre' => trim((string) ($row['torneo_nombre'] ?? '')),
                    'torneo_fecha' => trim((string) ($row['torneo_fecha'] ?? '')),
                    'asociacion_id' => (int) ($row['asociacion_id'] ?? 0),
                    'created_at' => trim((string) ($row['created_at'] ?? '')),
                ];
            }
        } catch (\Throwable) {
            /* tabla/columnas variables */
        }

        return $out;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function matrizOperativa(int $participaciones): array
    {
        return [
            [
                'id' => 'mi_cuenta',
                'titulo' => 'Mi cuenta',
                'items' => [
                    $this->item([
                        'id' => 'perfil_atleta',
                        'label' => 'Mi perfil y categoría',
                        'action' => 'perfil_atleta',
                        'page' => 'mi_perfil',
                        'api' => 'api/usuario_comun/dashboard_data.php',
                        'params' => [],
                        'status' => 'active',
                        'renderer' => 'perfil_atleta',
                        'highlight' => true,
                    ]),
                    $this->item([
                        'id' => 'historial',
                        'label' => 'Historial de participaciones',
                        'action' => 'perfil_atleta',
                        'page' => 'mis_torneos',
                        'api' => 'api/usuario_comun/dashboard_data.php',
                        'params' => ['vista' => 'historial'],
                        'status' => 'active',
                        'renderer' => 'perfil_atleta',
                        'badge' => $participaciones > 0 ? $participaciones : null,
                    ]),
                ],
            ],
            [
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
                    ]),
                    $this->item([
                        'id' => 'ranking',
                        'label' => 'Ranking NUMFVD',
                        'action' => 'ranking_numfvd',
                        'page' => 'ranking',
                        'api' => 'api/finanzas/ranking_listar.php',
                        'params' => ['limite' => 100, 'sexo' => 'F'],
                        'status' => 'active',
                        'renderer' => 'ranking_numfvd',
                    ]),
                    $this->item([
                        'id' => 'solicitar_carnet',
                        'label' => 'Solicitar carnet',
                        'action' => 'solicitar_carnet',
                        'page' => 'carnet',
                        'api' => null,
                        'status' => 'pending',
                    ]),
                    $this->item([
                        'id' => 'notificaciones',
                        'label' => 'Notificaciones masivas',
                        'action' => 'notificaciones',
                        'page' => 'notificaciones',
                        'api' => null,
                        'status' => 'disabled',
                        'enabled' => false,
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
}
