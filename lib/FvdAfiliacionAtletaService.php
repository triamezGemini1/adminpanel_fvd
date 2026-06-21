<?php

declare(strict_types=1);

require_once __DIR__ . '/FinanzasAsociacionData.php';
require_once __DIR__ . '/FvdMovimientoTorneoHelper.php';
require_once __DIR__ . '/FvdDelegadoMovimientoService.php';
require_once __DIR__ . '/ClubHelper.php';

/**
 * Alta y actualización de atletas (equivalente a admin_fvd AfiliacionAtleta).
 */
final class FvdAfiliacionAtletaService
{
    /**
     * Normaliza sexo de BD (M/F, 1/2, texto) al valor del formulario: 1=M, 2=F.
     */
    public static function normalizarSexoForm($sexo): int
    {
        $s = strtoupper(trim((string) $sexo));
        if ($s === '2' || $s === 'F' || $s === 'FEMENINO' || $s === 'FEM') {
            return 2;
        }

        return 1;
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function buscarPorCedula(PDO $pdo, string $cedula): ?array
    {
        $cedula = FvdMovimientoTorneoHelper::normalizarCedula($cedula);
        if ($cedula === '') {
            return null;
        }
        $cols = self::columnasUsuarioSelect($pdo);
        $st = $pdo->prepare(
            'SELECT ' . implode(', ', $cols) . ' FROM usuarios WHERE cedula = ? LIMIT 1'
        );
        $st->execute([$cedula]);
        $row = $st->fetch(PDO::FETCH_ASSOC);

        return $row === false ? null : self::prepararUsuarioParaFormulario($row);
    }

    /**
     * @param array<string, mixed> $row
     */
    public static function usuarioPerteneceAClubOperativo(array $row, ?array $clubOperativo): bool
    {
        if ($clubOperativo === null) {
            return false;
        }
        $codigoOp = ClubHelper::codigoAsociacionDesdeClubRow($clubOperativo);
        $opClubId = (int) ($clubOperativo['id'] ?? 0);
        $userEntidad = (int) ($row['entidad'] ?? 0);
        $userClub = (int) ($row['club_id'] ?? 0);

        if ($codigoOp > 0 && $userEntidad > 0 && $userEntidad === $codigoOp) {
            return true;
        }
        if ($opClubId > 0 && $userClub > 0 && $userClub === $opClubId) {
            return true;
        }
        if ($userClub < 1 && $userEntidad < 1) {
            return false;
        }

        return false;
    }

    /**
     * Datos de asociación/club de un usuario (para avisos en formulario de afiliación).
     *
     * @param array<string, mixed> $row
     * @return array{club_id: int, entidad: int, asociacion_nombre: string, asociacion_etiqueta: string}
     */
    public static function infoAsociacionUsuario(PDO $pdo, array $row): array
    {
        $clubId = (int) ($row['club_id'] ?? 0);
        $entidad = (int) ($row['entidad'] ?? 0);
        $clubRow = null;

        if ($clubId > 0) {
            $st = $pdo->prepare('SELECT id, nombre, entidad FROM clubes WHERE id = ? LIMIT 1');
            $st->execute([$clubId]);
            $clubRow = $st->fetch(PDO::FETCH_ASSOC) ?: null;
        }
        if ($clubRow === null && $entidad > 0) {
            $st = $pdo->prepare(
                'SELECT id, nombre, entidad FROM clubes WHERE entidad = ? AND estatus = 1 ORDER BY id ASC LIMIT 1'
            );
            $st->execute([$entidad]);
            $clubRow = $st->fetch(PDO::FETCH_ASSOC) ?: null;
        }

        if ($clubRow === null) {
            $codigo = $entidad > 0 ? $entidad : ($clubId > 0 ? $clubId : 0);
            if ($codigo > 0) {
                return [
                    'club_id' => $clubId,
                    'entidad' => $entidad,
                    'asociacion_nombre' => ClubHelper::nombreAsociacionCanonico($codigo, ''),
                    'asociacion_etiqueta' => ClubHelper::etiquetaAsociacion($codigo, ''),
                ];
            }

            return [
                'club_id' => 0,
                'entidad' => 0,
                'asociacion_nombre' => 'Asociación no identificada',
                'asociacion_etiqueta' => 'Asociación no identificada',
            ];
        }

        $codigo = ClubHelper::codigoAsociacionDesdeClubRow($clubRow);
        $ref = $codigo > 0 ? $codigo : (int) ($clubRow['id'] ?? 0);
        $nombreDb = trim((string) ($clubRow['nombre'] ?? ''));

        return [
            'club_id' => (int) ($clubRow['id'] ?? 0),
            'entidad' => (int) ($clubRow['entidad'] ?? 0),
            'asociacion_nombre' => ClubHelper::nombreAsociacionCanonico($ref, $nombreDb),
            'asociacion_etiqueta' => ClubHelper::etiquetaAsociacion($ref, $nombreDb),
        ];
    }

    /** Club de origen del atleta (para traspasos). */
    public static function clubIdOrigenUsuario(PDO $pdo, array $userRow): int
    {
        $info = self::infoAsociacionUsuario($pdo, $userRow);
        if ($info['club_id'] > 0) {
            return $info['club_id'];
        }
        $entidad = (int) ($userRow['entidad'] ?? 0);
        if ($entidad > 0) {
            if (!class_exists('AsociacionAdminHelper', false)) {
                require_once __DIR__ . '/AsociacionAdminHelper.php';
            }

            return (int) (AsociacionAdminHelper::resolverClubIdDesdeEntidad($pdo, $entidad) ?? $entidad);
        }

        return (int) ($userRow['club_id'] ?? 0);
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    public static function prepararUsuarioConAsociacion(PDO $pdo, array $row): array
    {
        $preparado = self::prepararUsuarioParaFormulario($row);
        $info = self::infoAsociacionUsuario($pdo, $row);
        $preparado['asociacion_nombre'] = $info['asociacion_nombre'];
        $preparado['asociacion_etiqueta'] = $info['asociacion_etiqueta'];
        $preparado['asociacion_club_id'] = $info['club_id'];

        return $preparado;
    }

    public static function mensajeAfiliadoOtraAsociacion(string $asociacionNombre): string
    {
        $nombre = trim($asociacionNombre);
        if ($nombre === '') {
            $nombre = 'otra asociación';
        }

        return 'Pertenece a ' . $nombre . '. No puede modificar ni afiliar desde esta asociación.';
    }

    public static function mensajeAfiliadoPerteneceAsociacion(string $asociacionNombre): string
    {
        $nombre = trim($asociacionNombre);
        if ($nombre === '') {
            $nombre = 'su asociación';
        }

        return 'Pertenece a ' . $nombre . '. Puede actualizar los datos del afiliado.';
    }

    public static function mensajeAdminAfiliadoOtraAsociacion(string $asociacionNombre): string
    {
        $nombre = trim($asociacionNombre);
        if ($nombre === '') {
            $nombre = 'otra asociación';
        }

        return 'Pertenece actualmente a ' . $nombre . '. Puede cambiar la asociación y guardar los cambios.';
    }

    /**
     * @return array{
     *   allowed: bool,
     *   user?: array<string, mixed>|null,
     *   message?: string,
     *   otra_asociacion?: bool,
     *   misma_asociacion?: bool,
     *   asociacion_nombre?: string,
     *   asociacion_etiqueta?: string
     * }
     */
    public static function verificarAccesoUsuario(PDO $pdo, array $row, ?array $clubOperativo, bool $esAdminGeneral): array
    {
        $usuario = self::prepararUsuarioConAsociacion($pdo, $row);
        $info = self::infoAsociacionUsuario($pdo, $row);
        $pertenece = $clubOperativo !== null && self::usuarioPerteneceAClubOperativo($row, $clubOperativo);

        if ($esAdminGeneral) {
            if ($clubOperativo !== null && !$pertenece) {
                return [
                    'allowed' => true,
                    'user' => $usuario,
                    'otra_asociacion' => true,
                    'asociacion_nombre' => $info['asociacion_nombre'],
                    'asociacion_etiqueta' => $info['asociacion_etiqueta'],
                    'message' => self::mensajeAdminAfiliadoOtraAsociacion($info['asociacion_nombre']),
                ];
            }

            return [
                'allowed' => true,
                'user' => $usuario,
                'misma_asociacion' => $pertenece,
                'asociacion_nombre' => $info['asociacion_nombre'],
                'asociacion_etiqueta' => $info['asociacion_etiqueta'],
                'message' => $pertenece
                    ? self::mensajeAfiliadoPerteneceAsociacion($info['asociacion_nombre'])
                    : '',
            ];
        }
        if ($clubOperativo === null) {
            return ['allowed' => false, 'user' => null, 'message' => 'Sin asociación asignada.'];
        }
        if ($pertenece) {
            return [
                'allowed' => true,
                'user' => $usuario,
                'misma_asociacion' => true,
                'asociacion_nombre' => $info['asociacion_nombre'],
                'asociacion_etiqueta' => $info['asociacion_etiqueta'],
                'message' => self::mensajeAfiliadoPerteneceAsociacion($info['asociacion_nombre']),
            ];
        }

        return [
            'allowed' => false,
            'user' => $usuario,
            'otra_asociacion' => true,
            'asociacion_nombre' => $info['asociacion_nombre'],
            'asociacion_etiqueta' => $info['asociacion_etiqueta'],
            'message' => self::mensajeAfiliadoOtraAsociacion($info['asociacion_nombre']),
        ];
    }

    /**
     * @return array{allowed: bool, user?: array<string, mixed>|null, message?: string}
     */
    public static function verificarAccesoPorId(PDO $pdo, int $userId, ?array $clubOperativo, bool $esAdminGeneral): array
    {
        if ($userId < 1) {
            return ['allowed' => false, 'user' => null, 'message' => 'Usuario no indicado.'];
        }
        $cols = self::columnasUsuarioSelect($pdo);
        $st = $pdo->prepare('SELECT ' . implode(', ', $cols) . ' FROM usuarios WHERE id = ? LIMIT 1');
        $st->execute([$userId]);
        $row = $st->fetch(PDO::FETCH_ASSOC);
        if ($row === false) {
            return ['allowed' => false, 'user' => null, 'message' => 'Afiliado no encontrado.'];
        }

        return self::verificarAccesoUsuario($pdo, $row, $clubOperativo, $esAdminGeneral);
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function buscarPorId(PDO $pdo, int $userId): ?array
    {
        if ($userId < 1) {
            return null;
        }
        $cols = self::columnasUsuarioSelect($pdo);
        $st = $pdo->prepare(
            'SELECT ' . implode(', ', $cols) . ' FROM usuarios WHERE id = ? LIMIT 1'
        );
        $st->execute([$userId]);
        $row = $st->fetch(PDO::FETCH_ASSOC);

        return $row === false ? null : self::prepararUsuarioParaFormulario($row);
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    public static function prepararUsuarioParaFormulario(array $row): array
    {
        $row['sexo'] = self::normalizarSexoForm($row['sexo'] ?? 1);
        $foto = trim((string) ($row['urlimgfoto'] ?? $row['photo_path'] ?? ''));
        $cedulaImg = trim((string) ($row['urlimgcedula'] ?? $row['foto_cedula'] ?? ''));
        $row['foto_url'] = $foto;
        $row['cedula_img_url'] = $cedulaImg;

        return $row;
    }

    /**
     * @return list<string>
     */
    private static function columnasUsuarioSelect(PDO $pdo): array
    {
        $base = [
            'id', 'numfvd', 'cedula', 'sexo', 'nombre', 'nacionalidad', 'fechnac', 'email', 'celular',
            'username', 'role', 'status', 'club_id', 'entidad', 'categ', 'uuid',
        ];
        $imgCols = FvdMovimientoTorneoHelper::columnasUsuarioImagen($pdo);
        foreach (['photo_path', 'urlimgfoto', 'urlimgcedula', 'foto_cedula'] as $col) {
            if (!empty($imgCols[$col])) {
                $base[] = $col;
            }
        }

        return $base;
    }

    /**
     * Resuelve fila club para verificar acceso (contexto organizaciones u operativo de sesión).
     *
     * @return array<string, mixed>|null
     */
    public static function resolverClubContexto(PDO $pdo, ?array $clubOperativo, int $clubContextId): ?array
    {
        if ($clubContextId < 1) {
            return $clubOperativo;
        }
        if ($clubOperativo !== null && (int) ($clubOperativo['id'] ?? 0) === $clubContextId) {
            return $clubOperativo;
        }
        $st = $pdo->prepare('SELECT id, nombre, entidad FROM clubes WHERE id = ? LIMIT 1');
        $st->execute([$clubContextId]);
        $row = $st->fetch(PDO::FETCH_ASSOC);

        return $row === false ? $clubOperativo : $row;
    }

    /**
     * Payload JSON unificado para consultas de afiliado (cédula / id).
     *
     * @param array{
     *   allowed: bool,
     *   user?: array<string, mixed>|null,
     *   message?: string,
     *   otra_asociacion?: bool,
     *   asociacion_nombre?: string,
     *   asociacion_etiqueta?: string
     * } $ver
     * @return array<string, mixed>
     */
    public static function respuestaConsultaApi(array $ver): array
    {
        if (!$ver['allowed'] && empty($ver['otra_asociacion'])) {
            return [
                'ok' => false,
                'message' => $ver['message'] ?? 'Acceso denegado',
            ];
        }

        $u = $ver['user'] ?? null;
        $otraAsoc = !empty($ver['otra_asociacion']);
        $payload = [
            'ok' => true,
            'exists' => $u !== null,
            'allowed' => (bool) ($ver['allowed'] ?? false),
            'otra_asociacion' => $otraAsoc,
            'misma_asociacion' => !empty($ver['misma_asociacion']),
            'form_readonly' => $otraAsoc && empty($ver['allowed']),
            'asociacion_nombre' => (string) ($ver['asociacion_nombre'] ?? ($u['asociacion_nombre'] ?? '')),
            'asociacion_etiqueta' => (string) ($ver['asociacion_etiqueta'] ?? ($u['asociacion_etiqueta'] ?? '')),
            'message' => (string) ($ver['message'] ?? ''),
            'user' => $u,
        ];
        if ($payload['message'] === '' && $payload['asociacion_nombre'] !== '') {
            if ($payload['otra_asociacion'] && !($payload['allowed'] ?? false)) {
                $payload['message'] = self::mensajeAfiliadoOtraAsociacion($payload['asociacion_nombre']);
            } elseif ($payload['misma_asociacion']) {
                $payload['message'] = self::mensajeAfiliadoPerteneceAsociacion($payload['asociacion_nombre']);
            }
        }

        return $payload;
    }

    /**
     * @return array{allowed: bool, user?: array<string, mixed>|null, message?: string}
     */
    public static function verificarAccesoConsultaCedula(PDO $pdo, string $cedula, ?array $clubOperativo, bool $esAdminGeneral): array
    {
        $row = self::buscarPorCedula($pdo, $cedula);
        if ($row === null) {
            return ['allowed' => true, 'user' => null];
        }

        return self::verificarAccesoUsuario($pdo, $row, $clubOperativo, $esAdminGeneral);
    }

    /**
     * @param array<string, mixed> $post
     * @param array{foto: ?string, cedula_img: ?string} $rutas
     * @return array{user_id: int, movimiento_tridente: bool, torneo_id: int, movimiento_id: int}
     */
    public static function guardar(
        PDO $pdo,
        array $post,
        array $rutas,
        ?array $clubOperativo,
        bool $esAdminGeneral
    ): array {
        $cedula = FvdMovimientoTorneoHelper::normalizarCedula((string) ($post['cedula'] ?? ''));
        if ($cedula === '') {
            throw new InvalidArgumentException('La cédula es obligatoria.');
        }
        $userId = (int) ($post['user_id'] ?? 0);
        $isUpdate = $userId > 0;
        $nombre = trim((string) ($post['nombre'] ?? ''));
        $email = trim((string) ($post['email'] ?? ''));
        $fechnac = trim((string) ($post['fechnac'] ?? ''));
        $fechnac = $fechnac === '' ? null : $fechnac;
        $sexo = self::normalizarSexoForm($post['sexo'] ?? 0);
        $celular = trim((string) ($post['celular'] ?? ''));
        $celular = $celular === '' ? null : $celular;
        $numfvdPost = $esAdminGeneral ? (int) ($post['numfvd'] ?? 0) : 0;
        $soloActualizar = !empty($post['solo_actualizar']) && (string) $post['solo_actualizar'] === '1';
        if ($nombre === '' || $email === '') {
            throw new InvalidArgumentException('Nombre y email son obligatorios.');
        }

        $imgCols = FvdMovimientoTorneoHelper::columnasUsuarioImagen($pdo);
        $torneoId = self::resolverTorneoId($pdo, $post);
        $pdo->beginTransaction();
        try {
            $movimientoCreado = false;
            $clubMov = 0;
            if ($isUpdate) {
                $row = self::obtenerParaEdicion($pdo, $userId, $clubOperativo, $esAdminGeneral);
                if ($row === null) {
                    throw new InvalidArgumentException('Usuario no encontrado o sin permiso.');
                }
                if (FvdMovimientoTorneoHelper::normalizarCedula((string) $row['cedula']) !== $cedula) {
                    throw new InvalidArgumentException('No puede cambiar la cédula del registro.');
                }
                $numfvdFinal = $esAdminGeneral ? $numfvdPost : (int) ($row['numfvd'] ?? 0);
                $numfvdAntes = (int) ($row['numfvd'] ?? 0);
                self::actualizarUsuario($pdo, $userId, $nombre, $fechnac, $sexo, $email, $celular, $numfvdFinal, $rutas, $imgCols);
                $uid = $userId;
                $clubMov = (int) ($row['club_id'] ?? 0);
                if ($esAdminGeneral) {
                    $clubDestino = self::resolverClubDestinoAdmin($pdo, $post, $clubOperativo);
                    if ($clubDestino > 0) {
                        $clubRowDest = self::clubRowPorId($pdo, $clubDestino);
                        if ($clubRowDest !== null && !self::usuarioPerteneceAClubOperativo($row, $clubRowDest)) {
                            self::actualizarAsociacionUsuario($pdo, $userId, $clubDestino);
                        }
                        $clubMov = $clubDestino;
                    }
                }
            } else {
                $existente = self::buscarPorCedula($pdo, $cedula);
                if ($existente !== null) {
                    if (!$esAdminGeneral
                        && $clubOperativo !== null
                        && !self::usuarioPerteneceAClubOperativo($existente, $clubOperativo)) {
                        $info = self::infoAsociacionUsuario($pdo, $existente);
                        throw new InvalidArgumentException(
                            self::mensajeAfiliadoOtraAsociacion($info['asociacion_nombre'])
                                . '. No puede registrar una nueva afiliación con esta cédula.'
                        );
                    }
                    throw new InvalidArgumentException('Ya existe un usuario con esta cédula. Consulte la cédula y use actualizar.');
                }
                $clubId = $esAdminGeneral
                    ? max(0, (int) ($post['club_id'] ?? 0))
                    : (int) ($clubOperativo['id'] ?? 0);
                if (!$esAdminGeneral && $clubId < 1) {
                    throw new InvalidArgumentException('Asociación no asignada.');
                }
                $uid = self::insertarUsuario($pdo, $cedula, $nombre, $fechnac, $sexo, $email, $celular, $esAdminGeneral ? $numfvdPost : 0, $clubId, $rutas, $imgCols);
                $numfvdAntes = 0;
                $numfvdFinal = $esAdminGeneral ? $numfvdPost : 0;
                $clubMov = $clubId;
            }

            $clubMov = self::resolverClubIdMovimiento($clubMov, $clubOperativo, $post, $esAdminGeneral);
            self::asegurarClubEnUsuario($pdo, $uid, $clubMov);

            $movimientoId = 0;
            if (!$soloActualizar || !$isUpdate) {
                if (!FvdMovimientoTorneoHelper::tablaDisponible($pdo)) {
                    throw new RuntimeException('La tabla movimiento_torneo no está disponible. Ejecute la migración SQL del módulo FVD.');
                }
                if ($torneoId < 1) {
                    throw new InvalidArgumentException(
                        'No hay torneo activo. Abra el panel de asociación con un torneo seleccionado e intente de nuevo.'
                    );
                }
                if ($clubMov < 1) {
                    throw new InvalidArgumentException(
                        'No se pudo determinar la asociación del atleta. Verifique que su usuario tenga club asignado.'
                    );
                }

                $aprobadoInmediato = $esAdminGeneral && $numfvdFinal > 0;
                $movimientoId = FvdDelegadoMovimientoService::registrarSolicitudAfiliacion(
                    $pdo,
                    $uid,
                    $torneoId,
                    $clubMov,
                    $aprobadoInmediato
                );
                if ($movimientoId < 1) {
                    throw new RuntimeException('No se pudo registrar el movimiento de afiliación en movimiento_torneo.');
                }
                $movimientoCreado = true;
            }

            $pdo->commit();

            return [
                'user_id' => $uid,
                'movimiento_tridente' => $movimientoCreado,
                'torneo_id' => $torneoId,
                'movimiento_id' => $movimientoId,
            ];
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    private static function resolverTorneoId(PDO $pdo, array $post): int
    {
        $tid = (int) ($post['torneo_id'] ?? 0);
        if ($tid < 1) {
            $tid = (int) (FvdMovimientoTorneoHelper::torneoActivoId($pdo) ?? 0);
        }
        if ($tid < 1 && FinanzasAsociacionData::tablaExiste($pdo, 'tournaments')) {
            $hasFechator = $pdo->query("SHOW COLUMNS FROM tournaments LIKE 'fechator'")->fetch(PDO::FETCH_ASSOC);
            $order = $hasFechator ? 'fechator DESC, id DESC' : 'id DESC';
            $tid = (int) ($pdo->query("SELECT id FROM tournaments ORDER BY {$order} LIMIT 1")->fetchColumn() ?: 0);
        }

        return $tid;
    }

    private static function resolverClubIdMovimiento(
        int $clubDesdeUsuario,
        ?array $clubOperativo,
        array $post,
        bool $esAdminGeneral
    ): int {
        if ($clubOperativo !== null) {
            $op = (int) ($clubOperativo['id'] ?? 0);
            if ($op > 0) {
                return $op;
            }
        }
        if ($clubDesdeUsuario > 0) {
            return $clubDesdeUsuario;
        }
        if ($esAdminGeneral) {
            return max(0, (int) ($post['club_id'] ?? 0));
        }

        return 0;
    }

    private static function asegurarClubEnUsuario(PDO $pdo, int $userId, int $clubId): void
    {
        if ($userId < 1 || $clubId < 1) {
            return;
        }
        $pdo->prepare(
            'UPDATE usuarios SET club_id = ? WHERE id = ? AND (club_id IS NULL OR club_id = 0)'
        )->execute([$clubId, $userId]);
    }

    /**
     * @return array<string, mixed>|null
     */
    private static function clubRowPorId(PDO $pdo, int $clubId): ?array
    {
        if ($clubId < 1) {
            return null;
        }
        $st = $pdo->prepare('SELECT id, nombre, entidad FROM clubes WHERE id = ? LIMIT 1');
        $st->execute([$clubId]);
        $row = $st->fetch(PDO::FETCH_ASSOC);

        return $row === false ? null : $row;
    }

    /**
     * @param array<string, mixed> $post
     */
    private static function resolverClubDestinoAdmin(PDO $pdo, array $post, ?array $clubOperativo): int
    {
        $clubDestino = max(0, (int) ($post['club_destino_id'] ?? 0));
        if ($clubDestino < 1) {
            $clubDestino = max(0, (int) ($post['club_id'] ?? 0));
        }
        if ($clubDestino < 1 && $clubOperativo !== null) {
            $clubDestino = (int) ($clubOperativo['id'] ?? 0);
        }

        return $clubDestino;
    }

    public static function actualizarAsociacionUsuario(PDO $pdo, int $userId, int $clubDestinoId): void
    {
        if ($userId < 1 || $clubDestinoId < 1) {
            throw new InvalidArgumentException('Datos insuficientes para cambiar la asociación.');
        }
        $club = self::clubRowPorId($pdo, $clubDestinoId);
        if ($club === null) {
            throw new InvalidArgumentException('La asociación destino no existe.');
        }
        $entidad = ClubHelper::codigoAsociacionDesdeClubRow($club);
        $hasEntidad = false;
        try {
            $hasEntidad = (bool) $pdo->query("SHOW COLUMNS FROM usuarios LIKE 'entidad'")->fetch(PDO::FETCH_ASSOC);
        } catch (Throwable $ignored) {
            $hasEntidad = false;
        }
        if ($hasEntidad && $entidad > 0) {
            $pdo->prepare('UPDATE usuarios SET club_id = ?, entidad = ? WHERE id = ? LIMIT 1')
                ->execute([$clubDestinoId, $entidad, $userId]);
        } else {
            $pdo->prepare('UPDATE usuarios SET club_id = ? WHERE id = ? LIMIT 1')
                ->execute([$clubDestinoId, $userId]);
        }
    }

    /**
     * @param array{foto: ?string, cedula_img: ?string} $rutas
     * @param array<string, bool> $imgCols
     */
    private static function actualizarUsuario(
        PDO $pdo,
        int $userId,
        string $nombre,
        ?string $fechnac,
        int $sexo,
        string $email,
        ?string $celular,
        int $numfvd,
        array $rutas,
        array $imgCols
    ): void {
        $sets = ['nombre = ?', 'fechnac = ?', 'sexo = ?', 'email = ?', 'celular = ?', 'numfvd = ?'];
        $params = [$nombre, $fechnac, $sexo, $email, $celular, $numfvd];
        if ($rutas['foto'] !== null) {
            if ($imgCols['urlimgfoto']) {
                $sets[] = 'urlimgfoto = ?';
                $params[] = $rutas['foto'];
            } elseif ($imgCols['photo_path']) {
                $sets[] = 'photo_path = ?';
                $params[] = $rutas['foto'];
            }
        }
        if ($rutas['cedula_img'] !== null) {
            if ($imgCols['urlimgcedula']) {
                $sets[] = 'urlimgcedula = ?';
                $params[] = $rutas['cedula_img'];
            } elseif ($imgCols['foto_cedula']) {
                $sets[] = 'foto_cedula = ?';
                $params[] = $rutas['cedula_img'];
            }
        }
        $params[] = $userId;
        $pdo->prepare('UPDATE usuarios SET ' . implode(', ', $sets) . ' WHERE id = ? LIMIT 1')->execute($params);
    }

    /**
     * @param array{foto: ?string, cedula_img: ?string} $rutas
     * @param array<string, bool> $imgCols
     */
    private static function insertarUsuario(
        PDO $pdo,
        string $cedula,
        string $nombre,
        ?string $fechnac,
        int $sexo,
        string $email,
        ?string $celular,
        int $numfvd,
        int $clubId,
        array $rutas,
        array $imgCols
    ): int {
        $plain = bin2hex(random_bytes(12));
        $hash = password_hash($plain, PASSWORD_DEFAULT);
        if ($hash === false) {
            throw new RuntimeException('No se pudo generar contraseña.');
        }
        $username = self::usernameUnico($pdo, $cedula);
        $cols = ['cedula', 'nombre', 'fechnac', 'sexo', 'email', 'celular', 'username', 'password_hash', 'role', 'status', 'club_id', 'numfvd'];
        $vals = [$cedula, $nombre, $fechnac, $sexo, $email, $celular, $username, $hash, 'usuario', FvdMovimientoTorneoHelper::STATUS_USUARIO_PENDIENTE_ANUALIDAD, $clubId > 0 ? $clubId : null, $numfvd];
        if ($rutas['foto'] !== null) {
            if ($imgCols['urlimgfoto']) {
                $cols[] = 'urlimgfoto';
                $vals[] = $rutas['foto'];
            } elseif ($imgCols['photo_path']) {
                $cols[] = 'photo_path';
                $vals[] = $rutas['foto'];
            }
        }
        if ($rutas['cedula_img'] !== null) {
            if ($imgCols['urlimgcedula']) {
                $cols[] = 'urlimgcedula';
                $vals[] = $rutas['cedula_img'];
            } elseif ($imgCols['foto_cedula']) {
                $cols[] = 'foto_cedula';
                $vals[] = $rutas['cedula_img'];
            }
        }
        $ph = implode(',', array_fill(0, count($cols), '?'));
        $pdo->prepare('INSERT INTO usuarios (' . implode(',', $cols) . ') VALUES (' . $ph . ')')->execute($vals);

        return (int) $pdo->lastInsertId();
    }

    private static function usernameUnico(PDO $pdo, string $cedula): string
    {
        $base = 'afiliado_' . preg_replace('/\D/', '', $cedula);
        if ($base === 'afiliado_') {
            $base = 'afiliado_' . substr(sha1($cedula), 0, 12);
        }
        $u = $base;
        for ($n = 0; $n < 50; $n++) {
            $st = $pdo->prepare('SELECT 1 FROM usuarios WHERE username = ? LIMIT 1');
            $st->execute([$u]);
            if (!$st->fetchColumn()) {
                return $u;
            }
            $u = $base . '_' . ($n + 1);
        }

        return $base . '_' . bin2hex(random_bytes(4));
    }

    /**
     * @return array<string, mixed>|null
     */
    private static function obtenerParaEdicion(PDO $pdo, int $id, ?array $clubOperativo, bool $esAdminGeneral): ?array
    {
        $st = $pdo->prepare('SELECT * FROM usuarios WHERE id = ? LIMIT 1');
        $st->execute([$id]);
        $row = $st->fetch(PDO::FETCH_ASSOC);
        if (!$row) {
            return null;
        }
        if (!$esAdminGeneral) {
            $clubId = (int) ($clubOperativo['id'] ?? 0);
            $uClub = (int) ($row['club_id'] ?? 0);
            if ($clubOperativo !== null && self::usuarioPerteneceAClubOperativo($row, $clubOperativo)) {
                return $row;
            }
            if ($clubId > 0 && $uClub > 0 && $uClub !== $clubId) {
                return null;
            }
        }

        return $row;
    }
}
