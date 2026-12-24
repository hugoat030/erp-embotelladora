<?php

declare(strict_types=1);

namespace App\Repositories\Seguridad;

use App\Repositories\BaseRepository;
use PDO;

class UsuarioRepository extends BaseRepository
{
    private const SQL_SELECT_AUTH_BASE = "SELECT
                    u.id,
                    u.empresa_id,
                    u.tercero_id,
                    u.cargo_id,
                    u.usuario,
                    u.password_hash,
                    COALESCE(NULLIF(t.nombres, ''), u.nombres) AS nombres,
                    COALESCE(NULLIF(TRIM(CONCAT_WS(' ', t.apellido_paterno, t.apellido_materno)), ''), u.apellidos) AS apellidos,
                    CASE WHEN u.tercero_id IS NOT NULL THEN t.tipo_documento ELSE u.documento_tipo END AS documento_tipo,
                    CASE WHEN u.tercero_id IS NOT NULL THEN t.numero_documento ELSE u.documento_numero END AS documento_numero,
                    CASE WHEN u.tercero_id IS NOT NULL THEN t.correo ELSE u.correo END AS correo,
                    CASE WHEN u.tercero_id IS NOT NULL THEN t.telefono ELSE u.celular END AS celular,
                    t.origen_datos AS tercero_origen_datos,
                    t.estado AS tercero_estado,
                    u.estado,
                    u.acceso_todos_almacenes,
                    u.permisos_version,
                    u.debe_cambiar_clave,
                    u.intentos_fallidos,
                    u.bloqueado_hasta,
                    c.codigo AS cargo_codigo,
                    c.nombre AS cargo_nombre,
                    c.estado AS cargo_estado,
                    c.es_sistema AS cargo_es_sistema,
                    c.permisos_version AS cargo_permisos_version
                FROM usuarios u
                LEFT JOIN terceros t ON t.id = u.tercero_id AND t.deleted_at IS NULL
                LEFT JOIN cargos c ON c.id = u.cargo_id AND c.deleted_at IS NULL";

    /**
     * Busca un usuario activo o inactivo (no eliminado lógicamente) por su nombre de usuario.
     *
     * @return array<string, mixed>|null
     */
    public function buscarPorUsuario(string $usuario): ?array
    {
        $sql = self::SQL_SELECT_AUTH_BASE . '
                WHERE u.usuario = :usuario
                  AND u.deleted_at IS NULL
                LIMIT 1';

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute(['usuario' => $usuario]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row !== false ? $row : null;
    }

    /**
     * Busca un usuario para inicio de sesión por:
     *  1. Nombre de usuario (`u.usuario`), con prioridad exacta.
     *  2. Número de DNI (8 dígitos) del tercero vinculado (o documento DNI heredado si no tiene tercero).
     *  3. Correo electrónico (en silencio, solo si coincide con una única cuenta no eliminada).
     *
     * @return array<string, mixed>|null
     */
    public function buscarPorIdentificadorAcceso(string $identificador): ?array
    {
        $limpio = strtolower(trim($identificador));
        if ($limpio === '') {
            return null;
        }

        $porUsuario = $this->buscarPorUsuario($limpio);
        if ($porUsuario !== null) {
            return $porUsuario;
        }

        if (preg_match('/^[0-9]{8}$/', $limpio) === 1) {
            $sqlDni = self::SQL_SELECT_AUTH_BASE . "
                WHERE u.deleted_at IS NULL
                  AND (
                      (u.tercero_id IS NOT NULL AND t.tipo_documento = 'DNI' AND t.numero_documento = :dni_tercero)
                      OR (u.tercero_id IS NULL AND u.documento_tipo = 'DNI' AND u.documento_numero = :dni_legacy)
                  )
                ORDER BY CASE WHEN u.estado = 'ACTIVO' THEN 0 ELSE 1 END, u.id ASC
                LIMIT 2";

            $stmtDni = $this->pdo->prepare($sqlDni);
            $stmtDni->execute([
                'dni_tercero' => $limpio,
                'dni_legacy'  => $limpio,
            ]);
            $filasDni = $stmtDni->fetchAll(PDO::FETCH_ASSOC);

            if (count($filasDni) === 1) {
                return $filasDni[0];
            }
            if (count($filasDni) > 1) {
                $activos = array_values(array_filter(
                    $filasDni,
                    static fn (array $r): bool => ($r['estado'] ?? '') === 'ACTIVO'
                ));
                return count($activos) === 1 ? $activos[0] : null;
            }
        }

        if (str_contains($limpio, '@') && filter_var($limpio, FILTER_VALIDATE_EMAIL) !== false) {
            $sqlCorreo = self::SQL_SELECT_AUTH_BASE . '
                WHERE u.deleted_at IS NULL
                  AND (
                      (u.tercero_id IS NOT NULL AND LOWER(t.correo) = :correo_tercero)
                      OR (u.tercero_id IS NULL AND LOWER(u.correo) = :correo_legacy)
                  )
                LIMIT 2';

            $stmtCorreo = $this->pdo->prepare($sqlCorreo);
            $stmtCorreo->execute([
                'correo_tercero' => $limpio,
                'correo_legacy'  => $limpio,
            ]);
            $filasCorreo = $stmtCorreo->fetchAll(PDO::FETCH_ASSOC);

            if (count($filasCorreo) === 1) {
                return $filasCorreo[0];
            }
        }

        return null;
    }

    public function registrarIntentoFallido(int $usuarioId, int $intentos, ?string $bloqueadoHasta): void
    {
        $sql = 'UPDATE usuarios
                SET intentos_fallidos = :intentos,
                    bloqueado_hasta = :bloqueado_hasta
                WHERE id = :id';

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([
            'intentos'        => $intentos,
            'bloqueado_hasta' => $bloqueadoHasta,
            'id'              => $usuarioId,
        ]);
    }

    public function registrarAccesoExitoso(int $usuarioId, string $fechaActual): void
    {
        $sql = 'UPDATE usuarios
                SET intentos_fallidos = 0,
                    bloqueado_hasta = NULL,
                    ultimo_acceso_at = :ultimo_acceso_at
                WHERE id = :id';

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([
            'ultimo_acceso_at' => $fechaActual,
            'id'               => $usuarioId,
        ]);
    }

    /**
     * Busca un usuario por su ID con los datos de su cargo.
     *
     * @return array<string, mixed>|null
     */
    public function buscarPorId(int $id): ?array
    {
        $sql = "SELECT
                    u.id,
                    u.empresa_id,
                    u.tercero_id,
                    u.cargo_id,
                    u.usuario,
                    u.password_hash,
                    COALESCE(NULLIF(t.nombres, ''), u.nombres) AS nombres,
                    COALESCE(NULLIF(TRIM(CONCAT_WS(' ', t.apellido_paterno, t.apellido_materno)), ''), u.apellidos) AS apellidos,
                    CASE WHEN u.tercero_id IS NOT NULL THEN t.tipo_documento ELSE u.documento_tipo END AS documento_tipo,
                    CASE WHEN u.tercero_id IS NOT NULL THEN t.numero_documento ELSE u.documento_numero END AS documento_numero,
                    CASE WHEN u.tercero_id IS NOT NULL THEN t.correo ELSE u.correo END AS correo,
                    CASE WHEN u.tercero_id IS NOT NULL THEN t.telefono ELSE u.celular END AS celular,
                    t.origen_datos AS tercero_origen_datos,
                    t.estado AS tercero_estado,
                    u.estado,
                    u.acceso_todos_almacenes,
                    u.permisos_version,
                    u.debe_cambiar_clave,
                    u.intentos_fallidos,
                    u.bloqueado_hasta,
                    u.ultimo_acceso_at,
                    u.created_at,
                    c.codigo AS cargo_codigo,
                    c.nombre AS cargo_nombre,
                    c.estado AS cargo_estado,
                    c.es_sistema AS cargo_es_sistema,
                    c.permisos_version AS cargo_permisos_version
                FROM usuarios u
                LEFT JOIN terceros t ON t.id = u.tercero_id AND t.deleted_at IS NULL
                LEFT JOIN cargos c ON c.id = u.cargo_id AND c.deleted_at IS NULL
                WHERE u.id = :id
                  AND u.deleted_at IS NULL
                LIMIT 1";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row !== false ? $row : null;
    }

    /**
     * Busca un usuario verificando pertenencia a la empresa activa.
     *
     * @return array<string, mixed>|null
     */
    public function buscarPorIdEmpresa(int $id, int $empresaId): ?array
    {
        $sql = "SELECT
                    u.id,
                    u.empresa_id,
                    u.tercero_id,
                    u.cargo_id,
                    u.usuario,
                    COALESCE(NULLIF(t.nombres, ''), u.nombres) AS nombres,
                    COALESCE(NULLIF(TRIM(CONCAT_WS(' ', t.apellido_paterno, t.apellido_materno)), ''), u.apellidos) AS apellidos,
                    CASE WHEN u.tercero_id IS NOT NULL THEN t.tipo_documento ELSE u.documento_tipo END AS documento_tipo,
                    CASE WHEN u.tercero_id IS NOT NULL THEN t.numero_documento ELSE u.documento_numero END AS documento_numero,
                    CASE WHEN u.tercero_id IS NOT NULL THEN t.correo ELSE u.correo END AS correo,
                    CASE WHEN u.tercero_id IS NOT NULL THEN t.telefono ELSE u.celular END AS celular,
                    t.origen_datos AS tercero_origen_datos,
                    t.estado AS tercero_estado,
                    u.estado,
                    u.acceso_todos_almacenes,
                    u.permisos_version,
                    u.debe_cambiar_clave,
                    u.intentos_fallidos,
                    u.bloqueado_hasta,
                    u.ultimo_acceso_at,
                    u.created_at,
                    c.codigo AS cargo_codigo,
                    c.nombre AS cargo_nombre,
                    c.estado AS cargo_estado,
                    c.es_sistema AS cargo_es_sistema
                FROM usuarios u
                LEFT JOIN terceros t ON t.id = u.tercero_id AND t.deleted_at IS NULL
                LEFT JOIN cargos c ON c.id = u.cargo_id AND c.deleted_at IS NULL
                WHERE u.id = :id
                  AND u.empresa_id = :empresa_id
                  AND u.deleted_at IS NULL
                LIMIT 1";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([
            'id'         => $id,
            'empresa_id' => $empresaId,
        ]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row !== false ? $row : null;
    }

    /**
     * Lista usuarios paginados en servidor con filtros y conteo de sesiones activas (sin N+1).
     *
     * @param array{q?: string, cargo_id?: int, estado?: string} $filtros
     * @return array{
     *     items: array<int, array<string, mixed>>,
     *     meta: array{page: int, per_page: int, total: int, last_page: int},
     *     resumen: array{total: int, activos: int, inactivos: int, sesiones_activas: int}
     * }
     */
    public function paginar(
        int $empresaId,
        array $filtros,
        int $page,
        int $perPage,
        string $fechaLimiteSesion
    ): array {
        $pag = $this->normalizarPaginacion($page, $perPage);
        $where = ['u.empresa_id = :empresa_id', 'u.deleted_at IS NULL'];
        $params = ['empresa_id' => $empresaId];

        $q = trim((string) ($filtros['q'] ?? ''));
        if ($q !== '') {
            $where[] = "(u.usuario LIKE :q_user
                OR COALESCE(NULLIF(t.nombres, ''), u.nombres) LIKE :q_nom
                OR COALESCE(NULLIF(TRIM(CONCAT_WS(' ', t.apellido_paterno, t.apellido_materno)), ''), u.apellidos) LIKE :q_ape
                OR COALESCE(NULLIF(t.nombre_completo, ''), CONCAT(u.nombres, ' ', u.apellidos)) LIKE :q_full
                OR COALESCE(CASE WHEN u.tercero_id IS NOT NULL THEN t.numero_documento ELSE u.documento_numero END, '') LIKE :q_doc
                OR COALESCE(CASE WHEN u.tercero_id IS NOT NULL THEN t.correo ELSE u.correo END, '') LIKE :q_correo
                OR COALESCE(CASE WHEN u.tercero_id IS NOT NULL THEN t.telefono ELSE u.celular END, '') LIKE :q_cel)";
            $like = '%' . $q . '%';
            $params['q_user'] = $like;
            $params['q_nom'] = $like;
            $params['q_ape'] = $like;
            $params['q_full'] = $like;
            $params['q_doc'] = $like;
            $params['q_correo'] = $like;
            $params['q_cel'] = $like;
        }

        $cargoId = (int) ($filtros['cargo_id'] ?? 0);
        if ($cargoId > 0) {
            $where[] = 'EXISTS (SELECT 1 FROM usuario_cargos uc_f WHERE uc_f.usuario_id = u.id AND uc_f.cargo_id = :cargo_id)';
            $params['cargo_id'] = $cargoId;
        }

        $estado = strtoupper(trim((string) ($filtros['estado'] ?? '')));
        if (in_array($estado, ['ACTIVO', 'INACTIVO'], true)) {
            $where[] = 'u.estado = :estado';
            $params['estado'] = $estado;
        }

        $whereSql = implode(' AND ', $where);

        $stmtTotal = $this->pdo->prepare(
            "SELECT COUNT(*)
             FROM usuarios u
             LEFT JOIN terceros t ON t.id = u.tercero_id AND t.deleted_at IS NULL
             LEFT JOIN cargos c ON c.id = u.cargo_id AND c.deleted_at IS NULL
             WHERE {$whereSql}"
        );
        $stmtTotal->execute($params);
        $total = (int) $stmtTotal->fetchColumn();

        $meta = $this->construirMetaPaginacion($pag['page'], $pag['per_page'], $total);
        $offset = ($meta['page'] - 1) * $meta['per_page'];

        $sql = "SELECT
                    u.id,
                    u.empresa_id,
                    u.tercero_id,
                    u.cargo_id,
                    u.usuario,
                    COALESCE(NULLIF(t.nombres, ''), u.nombres) AS nombres,
                    COALESCE(NULLIF(TRIM(CONCAT_WS(' ', t.apellido_paterno, t.apellido_materno)), ''), u.apellidos) AS apellidos,
                    COALESCE(NULLIF(t.nombre_completo, ''), TRIM(CONCAT_WS(' ', u.nombres, u.apellidos))) AS nombre_completo_resuelto,
                    CASE WHEN u.tercero_id IS NOT NULL THEN t.tipo_documento ELSE u.documento_tipo END AS documento_tipo,
                    CASE WHEN u.tercero_id IS NOT NULL THEN t.numero_documento ELSE u.documento_numero END AS documento_numero,
                    CASE WHEN u.tercero_id IS NOT NULL THEN t.correo ELSE u.correo END AS correo,
                    CASE WHEN u.tercero_id IS NOT NULL THEN t.telefono ELSE u.celular END AS celular,
                    t.origen_datos AS tercero_origen_datos,
                    t.estado AS tercero_estado,
                    u.estado,
                    u.acceso_todos_almacenes,
                    u.permisos_version,
                    u.debe_cambiar_clave,
                    u.bloqueado_hasta,
                    u.ultimo_acceso_at,
                    u.created_at,
                    c.codigo AS cargo_codigo,
                    c.nombre AS cargo_nombre,
                    c.estado AS cargo_estado,
                    c.es_sistema AS cargo_es_sistema,
                    COALESCE(s_cnt.sesiones_activas, 0) AS sesiones_activas,
                    ua_grp.almacen_ids_csv
                FROM usuarios u
                LEFT JOIN terceros t ON t.id = u.tercero_id AND t.deleted_at IS NULL
                LEFT JOIN cargos c ON c.id = u.cargo_id AND c.deleted_at IS NULL
                LEFT JOIN (
                    SELECT usuario_id, COUNT(*) AS sesiones_activas
                    FROM user_sessions
                    WHERE revocada_at IS NULL
                      AND ultima_actividad >= :fecha_limite_sesion
                    GROUP BY usuario_id
                ) s_cnt ON s_cnt.usuario_id = u.id
                LEFT JOIN (
                    SELECT usuario_id, GROUP_CONCAT(almacen_id ORDER BY almacen_id ASC) AS almacen_ids_csv
                    FROM usuario_almacenes
                    GROUP BY usuario_id
                ) ua_grp ON ua_grp.usuario_id = u.id
                WHERE {$whereSql}
                ORDER BY u.estado ASC, COALESCE(c.es_sistema, 0) DESC, nombre_completo_resuelto ASC, u.usuario ASC, u.id ASC
                LIMIT :limit OFFSET :offset";

        $stmt = $this->pdo->prepare($sql);
        foreach ($params as $key => $value) {
            $stmt->bindValue(':' . $key, $value);
        }
        $stmt->bindValue(':fecha_limite_sesion', $fechaLimiteSesion);
        $stmt->bindValue(':limit', $meta['per_page'], PDO::PARAM_INT);
        $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
        $stmt->execute();

        $items = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $stmtResumen = $this->pdo->prepare(
            "SELECT
                COUNT(*) AS total,
                SUM(CASE WHEN estado = 'ACTIVO' THEN 1 ELSE 0 END) AS activos,
                SUM(CASE WHEN estado = 'INACTIVO' THEN 1 ELSE 0 END) AS inactivos
             FROM usuarios
             WHERE empresa_id = :empresa_id
               AND deleted_at IS NULL"
        );
        $stmtResumen->execute(['empresa_id' => $empresaId]);
        $resRow = $stmtResumen->fetch(PDO::FETCH_ASSOC) ?: [];

        $stmtSes = $this->pdo->prepare(
            'SELECT COUNT(*)
             FROM user_sessions
             WHERE empresa_id = :empresa_id
               AND revocada_at IS NULL
               AND ultima_actividad >= :fecha_limite'
        );
        $stmtSes->execute([
            'empresa_id'   => $empresaId,
            'fecha_limite' => $fechaLimiteSesion,
        ]);
        $sesionesActivasTotal = (int) $stmtSes->fetchColumn();

        return [
            'items'   => $items,
            'meta'    => $meta,
            'resumen' => [
                'total'            => (int) ($resRow['total'] ?? 0),
                'activos'          => (int) ($resRow['activos'] ?? 0),
                'inactivos'        => (int) ($resRow['inactivos'] ?? 0),
                'sesiones_activas' => $sesionesActivasTotal,
            ],
        ];
    }

    public function existeTerceroVinculado(int $terceroId, ?int $excluirUsuarioId = null): bool
    {
        $sql = 'SELECT COUNT(*) FROM usuarios WHERE tercero_id = :tercero_id AND deleted_at IS NULL';
        $params = ['tercero_id' => $terceroId];
        if ($excluirUsuarioId !== null && $excluirUsuarioId > 0) {
            $sql .= ' AND id <> :excluir_id';
            $params['excluir_id'] = $excluirUsuarioId;
        }

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);

        return (int) $stmt->fetchColumn() > 0;
    }

    public function existeUsuario(string $usuario, ?int $excluirId = null): bool
    {
        $sql = 'SELECT COUNT(*) FROM usuarios WHERE usuario = :usuario AND deleted_at IS NULL';
        $params = ['usuario' => $usuario];
        if ($excluirId !== null && $excluirId > 0) {
            $sql .= ' AND id <> :excluir_id';
            $params['excluir_id'] = $excluirId;
        }

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);

        return (int) $stmt->fetchColumn() > 0;
    }

    /**
     * Devuelve los nombres de usuario existentes (incluyendo registros históricos) que inician con el prefijo dado
     * para sugerir un nombre de usuario disponible sin colisionar con el índice UNIQUE `uq_usuarios_usuario`.
     *
     * @return array<int, string>
     */
    public function listarUsuariosConPrefijo(string $prefijo): array
    {
        $stmt = $this->pdo->prepare('SELECT usuario FROM usuarios WHERE usuario LIKE :prefijo');
        $stmt->execute(['prefijo' => $prefijo . '%']);

        return array_map(
            static fn ($u): string => strtolower((string) $u),
            $stmt->fetchAll(PDO::FETCH_COLUMN)
        );
    }

    public function existeCorreo(string $correo, ?int $excluirId = null): bool
    {
        $sql = 'SELECT COUNT(*) FROM usuarios WHERE correo = :correo AND deleted_at IS NULL';
        $params = ['correo' => $correo];
        if ($excluirId !== null && $excluirId > 0) {
            $sql .= ' AND id <> :excluir_id';
            $params['excluir_id'] = $excluirId;
        }

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);

        return (int) $stmt->fetchColumn() > 0;
    }

    public function existeDocumento(
        int $empresaId,
        string $documentoTipo,
        string $documentoNumero,
        ?int $excluirId = null
    ): bool {
        $sql = 'SELECT COUNT(*)
                FROM usuarios
                WHERE empresa_id = :empresa_id
                  AND documento_tipo = :documento_tipo
                  AND documento_numero = :documento_numero
                  AND deleted_at IS NULL';
        $params = [
            'empresa_id'       => $empresaId,
            'documento_tipo'   => $documentoTipo,
            'documento_numero' => $documentoNumero,
        ];
        if ($excluirId !== null && $excluirId > 0) {
            $sql .= ' AND id <> :excluir_id';
            $params['excluir_id'] = $excluirId;
        }

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);

        return (int) $stmt->fetchColumn() > 0;
    }

    /**
     * Busca usuarios con nombres y apellidos idénticos en la empresa (para alerta preventiva no bloqueante).
     *
     * @return array<int, array<string, mixed>>
     */
    public function buscarHomonimos(
        int $empresaId,
        string $nombres,
        string $apellidos,
        ?int $excluirId = null
    ): array {
        $sql = 'SELECT id, usuario, nombres, apellidos, documento_tipo, documento_numero, estado
                FROM usuarios
                WHERE empresa_id = :empresa_id
                  AND LOWER(TRIM(nombres)) = LOWER(TRIM(:nombres))
                  AND LOWER(TRIM(apellidos)) = LOWER(TRIM(:apellidos))
                  AND deleted_at IS NULL';
        $params = [
            'empresa_id' => $empresaId,
            'nombres'    => $nombres,
            'apellidos'  => $apellidos,
        ];
        if ($excluirId !== null && $excluirId > 0) {
            $sql .= ' AND id <> :excluir_id';
            $params['excluir_id'] = $excluirId;
        }
        $sql .= ' ORDER BY estado ASC, usuario ASC, id ASC LIMIT 5';

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function contarAdminsActivos(int $empresaId, ?int $excluirId = null): int
    {
        $sql = "SELECT COUNT(DISTINCT u.id)
                FROM usuarios u
                INNER JOIN usuario_cargos uc ON uc.usuario_id = u.id
                INNER JOIN cargos c ON c.id = uc.cargo_id
                WHERE u.empresa_id = :empresa_id
                  AND u.estado = 'ACTIVO'
                  AND u.deleted_at IS NULL
                  AND c.es_sistema = 1
                  AND c.estado = 'ACTIVO'
                  AND c.deleted_at IS NULL";
        $params = ['empresa_id' => $empresaId];

        if ($excluirId !== null && $excluirId > 0) {
            $sql .= ' AND u.id <> :excluir_id';
            $params['excluir_id'] = $excluirId;
        }

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);

        return (int) $stmt->fetchColumn();
    }

    /**
     * @param array{
     *     empresa_id: int,
     *     cargo_id: int,
     *     usuario: string,
     *     password_hash: string,
     *     nombres: string,
     *     apellidos: string,
     *     correo: ?string,
     *     celular: ?string,
     *     debe_cambiar_clave: bool,
     *     created_by: int
     * } $data
     */
    public function crear(array $data): int
    {
        $sql = "INSERT INTO usuarios (
                    empresa_id, tercero_id, cargo_id, usuario, password_hash, nombres, apellidos,
                    documento_tipo, documento_numero, correo, celular,
                    estado, acceso_todos_almacenes, permisos_version, debe_cambiar_clave,
                    intentos_fallidos, created_by, updated_by
                ) VALUES (
                    :empresa_id, :tercero_id, :cargo_id, :usuario, :password_hash, :nombres, :apellidos,
                    :documento_tipo, :documento_numero, :correo, :celular,
                    'ACTIVO', :acceso_todos_almacenes, 1, :debe_cambiar_clave,
                    0, :created_by, :updated_by
                )";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([
            'empresa_id'             => $data['empresa_id'],
            'tercero_id'             => $data['tercero_id'] ?? null,
            'cargo_id'               => $data['cargo_id'],
            'usuario'                => $data['usuario'],
            'password_hash'          => $data['password_hash'],
            'nombres'                => $data['nombres'],
            'apellidos'              => $data['apellidos'],
            'documento_tipo'         => $data['documento_tipo'] ?? null,
            'documento_numero'       => $data['documento_numero'] ?? null,
            'correo'                 => $data['correo'],
            'celular'                => $data['celular'],
            'acceso_todos_almacenes' => !empty($data['acceso_todos_almacenes']) ? 1 : 0,
            'debe_cambiar_clave'     => $data['debe_cambiar_clave'] ? 1 : 0,
            'created_by'             => $data['created_by'],
            'updated_by'             => $data['created_by'],
        ]);

        return (int) $this->pdo->lastInsertId();
    }

    /**
     * Actualiza exclusivamente los atributos de acceso (login, cargo y alcance) de un usuario vinculado a Tercero,
     * preservando `terceros` como única fuente de verdad de identidad y contacto.
     *
     * @param array{
     *     cargo_id: int,
     *     usuario: string,
     *     acceso_todos_almacenes: bool,
     *     updated_by: int
     * } $data
     */
    public function actualizarCuentaVinculada(int $id, int $empresaId, array $data): void
    {
        $sql = 'UPDATE usuarios
                SET cargo_id = :cargo_id,
                    usuario = :usuario,
                    acceso_todos_almacenes = :acceso_todos_almacenes,
                    updated_by = :updated_by
                WHERE id = :id
                  AND empresa_id = :empresa_id
                  AND deleted_at IS NULL';

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([
            'cargo_id'               => $data['cargo_id'],
            'usuario'                => $data['usuario'],
            'acceso_todos_almacenes' => !empty($data['acceso_todos_almacenes']) ? 1 : 0,
            'updated_by'             => $data['updated_by'],
            'id'                     => $id,
            'empresa_id'             => $empresaId,
        ]);
    }

    /**
     * @param array{
     *     cargo_id: int,
     *     usuario: string,
     *     nombres: string,
     *     apellidos: string,
     *     documento_tipo: ?string,
     *     documento_numero: ?string,
     *     correo: ?string,
     *     celular: ?string,
     *     acceso_todos_almacenes: bool,
     *     updated_by: int
     * } $data
     */
    public function actualizar(int $id, int $empresaId, array $data): void
    {
        $sql = 'UPDATE usuarios
                SET cargo_id = :cargo_id,
                    usuario = :usuario,
                    nombres = :nombres,
                    apellidos = :apellidos,
                    documento_tipo = :documento_tipo,
                    documento_numero = :documento_numero,
                    correo = :correo,
                    celular = :celular,
                    acceso_todos_almacenes = :acceso_todos_almacenes,
                    updated_by = :updated_by
                WHERE id = :id
                  AND empresa_id = :empresa_id
                  AND deleted_at IS NULL';

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([
            'cargo_id'               => $data['cargo_id'],
            'usuario'                => $data['usuario'],
            'nombres'                => $data['nombres'],
            'apellidos'              => $data['apellidos'],
            'documento_tipo'         => $data['documento_tipo'] ?? null,
            'documento_numero'       => $data['documento_numero'] ?? null,
            'correo'                 => $data['correo'],
            'celular'                => $data['celular'],
            'acceso_todos_almacenes' => !empty($data['acceso_todos_almacenes']) ? 1 : 0,
            'updated_by'             => $data['updated_by'],
            'id'                     => $id,
            'empresa_id'             => $empresaId,
        ]);
    }

    public function cambiarEstado(int $id, int $empresaId, string $estado, int $updatedBy): void
    {
        $sql = 'UPDATE usuarios
                SET estado = :estado,
                    intentos_fallidos = CASE WHEN :estado_reset = \'ACTIVO\' THEN 0 ELSE intentos_fallidos END,
                    bloqueado_hasta = CASE WHEN :estado_unlock = \'ACTIVO\' THEN NULL ELSE bloqueado_hasta END,
                    updated_by = :updated_by
                WHERE id = :id
                  AND empresa_id = :empresa_id
                  AND deleted_at IS NULL';

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([
            'estado'        => $estado,
            'estado_reset'  => $estado,
            'estado_unlock' => $estado,
            'updated_by'    => $updatedBy,
            'id'            => $id,
            'empresa_id'    => $empresaId,
        ]);
    }

    public function actualizarPassword(
        int $usuarioId,
        string $passwordHash,
        bool $debeCambiarClave,
        int $updatedBy
    ): void {
        $sql = 'UPDATE usuarios
                SET password_hash = :password_hash,
                    debe_cambiar_clave = :debe_cambiar_clave,
                    intentos_fallidos = 0,
                    bloqueado_hasta = NULL,
                    updated_by = :updated_by
                WHERE id = :id
                  AND deleted_at IS NULL';

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([
            'password_hash'      => $passwordHash,
            'debe_cambiar_clave' => $debeCambiarClave ? 1 : 0,
            'updated_by'         => $updatedBy,
            'id'                 => $usuarioId,
        ]);
    }
}
