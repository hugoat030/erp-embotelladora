<?php

declare(strict_types=1);

namespace App\Repositories\Terceros;

use App\Repositories\BaseRepository;
use PDO;

class TerceroRepository extends BaseRepository
{
    /**
     * Lista terceros paginados en servidor con filtros y carga en lote de roles (sin N+1).
     *
     * @param array{q?: string, rol?: string, tipo_persona?: string, estado?: string} $filtros
     * @return array{
     *     items: array<int, array<string, mixed>>,
     *     meta: array{page: int, per_page: int, total: int, last_page: int},
     *     resumen: array{
     *         total: int,
     *         activos: int,
     *         inactivos: int,
     *         clientes: int,
     *         proveedores: int,
     *         distribuidores: int,
     *         empleados: int
     *     }
     * }
     */
    public function paginar(int $empresaId, array $filtros, int $page, int $perPage): array
    {
        $pag = $this->normalizarPaginacion($page, $perPage);
        $where = ['t.empresa_id = :empresa_id', 't.deleted_at IS NULL'];
        $params = ['empresa_id' => $empresaId];

        $q = trim((string) ($filtros['q'] ?? ''));
        if ($q !== '') {
            $where[] = "(COALESCE(t.numero_documento, '') LIKE :q_doc
                OR COALESCE(t.codigo_interno, '') LIKE :q_cod
                OR t.nombre_completo LIKE :q_nom
                OR COALESCE(t.razon_social, '') LIKE :q_rs
                OR COALESCE(t.nombre_comercial, '') LIKE :q_nc
                OR COALESCE(t.telefono, '') LIKE :q_tel
                OR COALESCE(t.correo, '') LIKE :q_cor)";
            $like = '%' . $q . '%';
            $params['q_doc'] = $like;
            $params['q_cod'] = $like;
            $params['q_nom'] = $like;
            $params['q_rs'] = $like;
            $params['q_nc'] = $like;
            $params['q_tel'] = $like;
            $params['q_cor'] = $like;
        }

        $rol = strtoupper(trim((string) ($filtros['rol'] ?? '')));
        if (in_array($rol, ['CLIENTE', 'EMPLEADO', 'PROVEEDOR', 'DISTRIBUIDOR'], true)) {
            $where[] = "EXISTS (
                SELECT 1
                FROM tercero_roles trf
                WHERE trf.tercero_id = t.id
                  AND trf.empresa_id = t.empresa_id
                  AND trf.rol = :filtro_rol
                  AND trf.estado = 'ACTIVO'
            )";
            $params['filtro_rol'] = $rol;
        }

        $tipoPersona = strtoupper(trim((string) ($filtros['tipo_persona'] ?? '')));
        if (in_array($tipoPersona, ['NATURAL', 'JURIDICA'], true)) {
            $where[] = 't.tipo_persona = :tipo_persona';
            $params['tipo_persona'] = $tipoPersona;
        }

        $estado = strtoupper(trim((string) ($filtros['estado'] ?? '')));
        if (in_array($estado, ['ACTIVO', 'INACTIVO'], true)) {
            $where[] = 't.estado = :estado';
            $params['estado'] = $estado;
        }

        if (!empty($filtros['solo_sin_doc']) || strtoupper(trim((string) ($filtros['tipo_documento'] ?? ''))) === 'SIN_DOC') {
            $where[] = "t.tipo_documento = 'SIN_DOC'";
        }

        $whereSql = implode(' AND ', $where);

        $stmtTotal = $this->pdo->prepare("SELECT COUNT(*) FROM terceros t WHERE {$whereSql}");
        $stmtTotal->execute($params);
        $total = (int) $stmtTotal->fetchColumn();

        $meta = $this->construirMetaPaginacion($pag['page'], $pag['per_page'], $total);
        $offset = ($meta['page'] - 1) * $meta['per_page'];

        $sql = "SELECT
                    t.id,
                    t.empresa_id,
                    t.sucursal_id,
                    t.lista_precio_id,
                    t.tipo_persona,
                    t.tipo_documento,
                    t.codigo_doc_sunat,
                    t.numero_documento,
                    t.codigo_interno,
                    t.requiere_regularizacion_fiscal,
                    t.nombres,
                    t.apellido_paterno,
                    t.apellido_materno,
                    t.razon_social,
                    t.nombre_comercial,
                    t.nombre_completo,
                    t.direccion,
                    t.ubigeo,
                    t.departamento,
                    t.provincia,
                    t.distrito,
                    t.telefono,
                    t.correo,
                    t.observaciones,
                    t.origen_datos,
                    t.estado_sunat,
                    t.condicion_sunat,
                    t.ultima_consulta_doc_at,
                    t.estado,
                    t.created_at,
                    s.nombre AS sucursal_nombre
                FROM terceros t
                LEFT JOIN sucursales s ON s.id = t.sucursal_id AND s.deleted_at IS NULL
                WHERE {$whereSql}
                ORDER BY COALESCE(t.updated_at, t.created_at) DESC, t.id DESC
                LIMIT :limit OFFSET :offset";

        $stmt = $this->pdo->prepare($sql);
        foreach ($params as $key => $value) {
            $stmt->bindValue(':' . $key, $value);
        }
        $stmt->bindValue(':limit', $meta['per_page'], PDO::PARAM_INT);
        $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
        $stmt->execute();

        $items = $stmt->fetchAll(PDO::FETCH_ASSOC);

        // Carga en lote de roles y referencias operativas por tercero (evita consultas N+1)
        $ids = array_map(static fn (array $r): int => (int) $r['id'], $items);
        $rolesPorTercero = $this->obtenerRolesPorTerceros($ids);
        $refsPorTercero = $this->contarReferenciasPorTerceros($ids);
        foreach ($items as &$item) {
            $tid = (int) $item['id'];
            $item['roles_detalle'] = $rolesPorTercero[$tid] ?? [];
            $item['referencias_total'] = $refsPorTercero[$tid] ?? 0;
        }
        unset($item);

        $resumen = $this->obtenerResumenEmpresa($empresaId);

        return [
            'items'   => $items,
            'meta'    => $meta,
            'resumen' => $resumen,
        ];
    }

    /**
     * Obtiene un tercero específico con su detalle completo de roles.
     *
     * @return array<string, mixed>|null
     */
    public function buscarPorId(int $id, int $empresaId): ?array
    {
        $sql = 'SELECT
                    t.*,
                    s.nombre AS sucursal_nombre
                FROM terceros t
                LEFT JOIN sucursales s ON s.id = t.sucursal_id AND s.deleted_at IS NULL
                WHERE t.id = :id
                  AND t.empresa_id = :empresa_id
                  AND t.deleted_at IS NULL
                LIMIT 1';

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([
            'id'         => $id,
            'empresa_id' => $empresaId,
        ]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($row === false) {
            return null;
        }

        $rolesMap = $this->obtenerRolesPorTerceros([(int) $row['id']]);
        $row['roles_detalle'] = $rolesMap[(int) $row['id']] ?? [];

        return $row;
    }

    /**
     * Busca un tercero no eliminado por documento exacto dentro de la empresa.
     *
     * @return array<string, mixed>|null
     */
    public function buscarPorDocumento(
        int $empresaId,
        string $tipoDocumento,
        ?string $numeroDocumento,
        ?int $excluirId = null
    ): ?array {
        if ($tipoDocumento === 'SIN_DOC' || $numeroDocumento === null || trim($numeroDocumento) === '') {
            return null;
        }

        $sql = 'SELECT id, tipo_persona, tipo_documento, numero_documento, codigo_interno, nombre_completo, nombre_comercial, estado
                FROM terceros
                WHERE empresa_id = :empresa_id
                  AND tipo_documento = :tipo_documento
                  AND numero_documento = :numero_documento
                  AND deleted_at IS NULL';
        $params = [
            'empresa_id'       => $empresaId,
            'tipo_documento'   => $tipoDocumento,
            'numero_documento' => $numeroDocumento,
        ];

        if ($excluirId !== null && $excluirId > 0) {
            $sql .= ' AND id <> :excluir_id';
            $params['excluir_id'] = $excluirId;
        }

        $sql .= ' LIMIT 1';

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($row === false) {
            return null;
        }

        $rolesMap = $this->obtenerRolesPorTerceros([(int) $row['id']]);
        $row['roles_detalle'] = $rolesMap[(int) $row['id']] ?? [];

        return $row;
    }

    /**
     * Detecta posible equivalencia DNI <-> RUC 10 dentro de la misma empresa (evita duplicados peruanos comunes).
     *
     * @return array<string, mixed>|null
     */
    public function buscarPosibleRelacionadoDniRuc10(
        int $empresaId,
        string $tipoDocumento,
        string $numeroDocumento,
        ?int $excluirId = null
    ): ?array {
        $sql = null;
        $params = ['empresa_id' => $empresaId];

        if ($tipoDocumento === 'DNI' && preg_match('/^\d{8}$/', $numeroDocumento)) {
            $sql = "SELECT id, tipo_documento, numero_documento, nombre_completo, estado
                    FROM terceros
                    WHERE empresa_id = :empresa_id
                      AND tipo_documento = 'RUC'
                      AND numero_documento LIKE :ruc_patron
                      AND deleted_at IS NULL";
            $params['ruc_patron'] = '10' . $numeroDocumento . '_';
        } elseif ($tipoDocumento === 'RUC' && preg_match('/^10(\d{8})\d$/', $numeroDocumento, $m)) {
            $sql = "SELECT id, tipo_documento, numero_documento, nombre_completo, estado
                    FROM terceros
                    WHERE empresa_id = :empresa_id
                      AND tipo_documento = 'DNI'
                      AND numero_documento = :dni
                      AND deleted_at IS NULL";
            $params['dni'] = $m[1];
        }

        if ($sql === null) {
            return null;
        }

        if ($excluirId !== null && $excluirId > 0) {
            $sql .= ' AND id <> :excluir_id';
            $params['excluir_id'] = $excluirId;
        }

        $sql .= ' LIMIT 1';

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($row === false) {
            return null;
        }

        $rolesMap = $this->obtenerRolesPorTerceros([(int) $row['id']]);
        $row['roles_detalle'] = $rolesMap[(int) $row['id']] ?? [];

        return $row;
    }

    /**
     * Genera el siguiente código interno correlativo único para terceros SIN_DOC (ej. CLI-000001).
     * Debe invocarse dentro de una transacción activa.
     */
    public function generarSiguienteCodigoInterno(int $empresaId): string
    {
        $stmt = $this->pdo->prepare(
            "SELECT codigo_interno
             FROM terceros
             WHERE empresa_id = :empresa_id
               AND codigo_interno LIKE 'CLI-%'
             ORDER BY id DESC
             LIMIT 1
             FOR UPDATE"
        );
        $stmt->execute(['empresa_id' => $empresaId]);
        $ultimo = $stmt->fetchColumn();

        $siguiente = 1;
        if (is_string($ultimo) && preg_match('/^CLI-(\d+)$/', $ultimo, $m)) {
            $siguiente = ((int) $m[1]) + 1;
        }

        $candidato = 'CLI-' . str_pad((string) $siguiente, 6, '0', STR_PAD_LEFT);
        $stmtChk = $this->pdo->prepare(
            'SELECT 1 FROM terceros WHERE empresa_id = :empresa_id AND codigo_interno = :cod LIMIT 1'
        );
        $intentos = 0;
        while ($intentos < 50) {
            $stmtChk->execute(['empresa_id' => $empresaId, 'cod' => $candidato]);
            if ($stmtChk->fetchColumn() === false) {
                return $candidato;
            }
            $siguiente++;
            $candidato = 'CLI-' . str_pad((string) $siguiente, 6, '0', STR_PAD_LEFT);
            $intentos++;
        }

        return 'CLI-' . strtoupper(substr(uniqid(), -6));
    }

    /**
     * Busca posibles duplicados operativos (mismo teléfono, dirección o nombre/alias similar)
     * para advertir antes de crear un tercero SIN_DOC.
     *
     * @return array<int, array<string, mixed>>
     */
    public function buscarPosiblesDuplicadosSinDoc(
        int $empresaId,
        ?string $nombreCompleto,
        ?string $nombreComercial,
        ?string $telefono,
        ?string $direccion,
        ?int $excluirId = null
    ): array {
        $condiciones = [];
        $params = ['empresa_id' => $empresaId];

        $alias = trim((string) ($nombreComercial ?? ''));
        $nombre = trim((string) ($nombreCompleto ?? ''));
        $tel = trim((string) ($telefono ?? ''));
        $dir = trim((string) ($direccion ?? ''));

        if ($tel !== '' && strlen(preg_replace('/\D+/', '', $tel) ?? '') >= 6) {
            $condiciones[] = 't.telefono = :dup_tel';
            $params['dup_tel'] = $tel;
        }
        if ($dir !== '' && mb_strlen($dir, 'UTF-8') >= 6) {
            $condiciones[] = 't.direccion = :dup_dir';
            $params['dup_dir'] = $dir;
        }
        if ($alias !== '' && mb_strlen($alias, 'UTF-8') >= 3) {
            $condiciones[] = "(COALESCE(t.nombre_comercial, '') LIKE :dup_alias OR t.nombre_completo LIKE :dup_alias2)";
            $params['dup_alias'] = '%' . $alias . '%';
            $params['dup_alias2'] = '%' . $alias . '%';
        }
        if ($nombre !== '' && mb_strlen($nombre, 'UTF-8') >= 3 && strcasecmp($nombre, $alias) !== 0) {
            $condiciones[] = "(t.nombre_completo LIKE :dup_nom OR COALESCE(t.nombre_comercial, '') LIKE :dup_nom2)";
            $params['dup_nom'] = '%' . $nombre . '%';
            $params['dup_nom2'] = '%' . $nombre . '%';
        }

        if (empty($condiciones)) {
            return [];
        }

        $sql = sprintf(
            'SELECT t.id, t.tipo_documento, t.numero_documento, t.codigo_interno,
                    t.nombre_completo, t.nombre_comercial, t.telefono, t.direccion, t.estado
             FROM terceros t
             WHERE t.empresa_id = :empresa_id
               AND t.deleted_at IS NULL
               AND (%s)
               %s
             ORDER BY t.id DESC
             LIMIT 5',
            implode(' OR ', $condiciones),
            ($excluirId !== null && $excluirId > 0) ? 'AND t.id <> :excluir_id' : ''
        );

        if ($excluirId !== null && $excluirId > 0) {
            $params['excluir_id'] = $excluirId;
        }

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Búsqueda acotada y rápida para selectores remotos (`createRemoteSelect` en Tom Select).
     *
     * @return array<int, array<string, mixed>>
     */
    public function buscarParaSelector(int $empresaId, string $q = '', string $rol = '', int $limit = 20): array
    {
        $limiteSeguro = max(1, min(50, $limit));
        $busqueda = trim($q);
        $rolUpper = strtoupper(trim($rol));

        $where = [
            't.empresa_id = :empresa_id',
            "t.estado = 'ACTIVO'",
            't.deleted_at IS NULL',
        ];
        $params = ['empresa_id' => $empresaId];

        if (in_array($rolUpper, ['CLIENTE', 'EMPLEADO', 'PROVEEDOR', 'DISTRIBUIDOR'], true)) {
            $where[] = "EXISTS (
                SELECT 1
                FROM tercero_roles tr
                WHERE tr.tercero_id = t.id
                  AND tr.empresa_id = t.empresa_id
                  AND tr.rol = :rol
                  AND tr.estado = 'ACTIVO'
            )";
            $params['rol'] = $rolUpper;
        }

        if ($busqueda !== '') {
            $where[] = "(COALESCE(t.numero_documento, '') LIKE :q_doc
                OR COALESCE(t.codigo_interno, '') LIKE :q_cod
                OR COALESCE(t.telefono, '') LIKE :q_tel
                OR t.nombre_completo LIKE :q_nom
                OR COALESCE(t.nombre_comercial, '') LIKE :q_nc)";
            $like = '%' . $busqueda . '%';
            $params['q_doc'] = $like;
            $params['q_cod'] = $like;
            $params['q_tel'] = $like;
            $params['q_nom'] = $like;
            $params['q_nc'] = $like;
        }

        $sql = sprintf(
            'SELECT t.id, t.tipo_documento, t.numero_documento, t.codigo_interno,
                    t.requiere_regularizacion_fiscal, t.nombre_completo, t.nombre_comercial,
                    t.telefono, t.direccion
             FROM terceros t
             WHERE %s
             ORDER BY t.nombre_completo ASC
             LIMIT :limite',
            implode(' AND ', $where)
        );

        $stmt = $this->pdo->prepare($sql);
        foreach ($params as $key => $value) {
            $stmt->bindValue(':' . $key, $value);
        }
        $stmt->bindValue(':limite', $limiteSeguro, PDO::PARAM_INT);
        $stmt->execute();

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Búsqueda remota acotada de colaboradores elegibles para crear cuenta de usuario:
     * personas naturales activas con rol `EMPLEADO` activo que aún no tienen usuario asignado.
     *
     * @return array<int, array<string, mixed>>
     */
    public function buscarEmpleadosDisponiblesParaUsuario(int $empresaId, string $q = '', int $limit = 20): array
    {
        $limiteSeguro = max(1, min(50, $limit));
        $busqueda = trim($q);

        $where = [
            't.empresa_id = :empresa_id',
            "t.estado = 'ACTIVO'",
            "t.tipo_persona = 'NATURAL'",
            't.deleted_at IS NULL',
            "EXISTS (
                SELECT 1
                FROM tercero_roles tr
                WHERE tr.tercero_id = t.id
                  AND tr.empresa_id = t.empresa_id
                  AND tr.rol = 'EMPLEADO'
                  AND tr.estado = 'ACTIVO'
            )",
            'NOT EXISTS (
                SELECT 1
                FROM usuarios u
                WHERE u.tercero_id = t.id
                  AND u.deleted_at IS NULL
            )',
        ];
        $params = ['empresa_id' => $empresaId];

        if ($busqueda !== '') {
            $where[] = "(t.numero_documento LIKE :q_doc
                OR t.nombre_completo LIKE :q_nom
                OR COALESCE(t.nombres, '') LIKE :q_nombres
                OR COALESCE(t.apellido_paterno, '') LIKE :q_apep
                OR COALESCE(t.apellido_materno, '') LIKE :q_apem
                OR COALESCE(t.correo, '') LIKE :q_cor
                OR COALESCE(t.telefono, '') LIKE :q_tel)";
            $like = '%' . $busqueda . '%';
            $params['q_doc'] = $like;
            $params['q_nom'] = $like;
            $params['q_nombres'] = $like;
            $params['q_apep'] = $like;
            $params['q_apem'] = $like;
            $params['q_cor'] = $like;
            $params['q_tel'] = $like;
        }

        $sql = sprintf(
            'SELECT
                 t.id,
                 t.tipo_persona,
                 t.tipo_documento,
                 t.numero_documento,
                 t.nombres,
                 t.apellido_paterno,
                 t.apellido_materno,
                 t.nombre_completo,
                 t.correo,
                 t.telefono,
                 t.origen_datos
             FROM terceros t
             WHERE %s
             ORDER BY t.nombre_completo ASC, t.id DESC
             LIMIT :limite',
            implode(' AND ', $where)
        );

        $stmt = $this->pdo->prepare($sql);
        foreach ($params as $key => $value) {
            $stmt->bindValue(':' . $key, $value);
        }
        $stmt->bindValue(':limite', $limiteSeguro, PDO::PARAM_INT);
        $stmt->execute();

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Devuelve el usuario ACTIVO vinculado a un tercero (si existe) para proteger
     * la desactivación del tercero o el retiro de su rol Empleado.
     *
     * @return array{id: int, usuario: string, estado: string}|null
     */
    public function buscarUsuarioActivoVinculado(int $terceroId, int $empresaId): ?array
    {
        $stmt = $this->pdo->prepare(
            "SELECT id, usuario, estado
             FROM usuarios
             WHERE tercero_id = :tercero_id
               AND empresa_id = :empresa_id
               AND estado = 'ACTIVO'
               AND deleted_at IS NULL
             LIMIT 1"
        );
        $stmt->execute([
            'tercero_id' => $terceroId,
            'empresa_id' => $empresaId,
        ]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($row === false) {
            return null;
        }

        return [
            'id'      => (int) $row['id'],
            'usuario' => (string) $row['usuario'],
            'estado'  => (string) $row['estado'],
        ];
    }

    /**
     * Cuenta en un solo query los usuarios no eliminados vinculados a un lote de terceros (sin N+1).
     *
     * @param array<int, int> $terceroIds
     * @return array<int, int>
     */
    public function contarUsuariosVinculadosPorTerceros(array $terceroIds): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $terceroIds), static fn (int $id): bool => $id > 0)));
        if (empty($ids)) {
            return [];
        }

        $placeholders = implode(', ', array_fill(0, count($ids), '?'));
        $stmt = $this->pdo->prepare(
            "SELECT tercero_id, COUNT(*) AS total
             FROM usuarios
             WHERE tercero_id IN ({$placeholders})
               AND deleted_at IS NULL
             GROUP BY tercero_id"
        );
        $stmt->execute($ids);

        $map = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $map[(int) $row['tercero_id']] = (int) $row['total'];
        }

        return $map;
    }

    /**
     * Cuenta en lote las referencias operativas totales (usuarios, Kardex y envases) por tercero sin N+1.
     *
     * @param array<int, int> $terceroIds
     * @return array<int, int>
     */
    public function contarReferenciasPorTerceros(array $terceroIds): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $terceroIds), static fn (int $id): bool => $id > 0)));
        if (empty($ids)) {
            return [];
        }

        $map = array_fill_keys($ids, 0);
        $placeholders = implode(', ', array_fill(0, count($ids), '?'));

        $queries = [
            "SELECT tercero_id, COUNT(*) AS total FROM usuarios WHERE tercero_id IN ({$placeholders}) AND deleted_at IS NULL GROUP BY tercero_id",
            "SELECT tercero_id, COUNT(*) AS total FROM kardex_documentos WHERE tercero_id IN ({$placeholders}) GROUP BY tercero_id",
            "SELECT tercero_id, COUNT(*) AS total FROM kardex_movimientos WHERE tercero_id IN ({$placeholders}) GROUP BY tercero_id",
            "SELECT tercero_id, COUNT(*) AS total FROM envases_retornables_terceros WHERE tercero_id IN ({$placeholders}) GROUP BY tercero_id",
            "SELECT tercero_id, COUNT(*) AS total FROM envases_retornables_movimientos WHERE tercero_id IN ({$placeholders}) GROUP BY tercero_id",
            "SELECT tercero_id, COUNT(*) AS total FROM compras WHERE tercero_id IN ({$placeholders}) AND deleted_at IS NULL GROUP BY tercero_id",
        ];

        foreach ($queries as $sql) {
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute($ids);
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
                $tid = (int) $row['tercero_id'];
                if (isset($map[$tid])) {
                    $map[$tid] += (int) $row['total'];
                }
            }
        }

        return $map;
    }

    /**
     * Punto centralizado de conteo de referencias operativas del tercero.
     * Suma usuarios vinculados, documentos/movimientos de Kardex y movimientos/saldos de envases retornables.
     *
     * @return array{total: int, usuarios: int, kardex: int, envases: int}
     */
    public function contarReferenciasTotales(int $terceroId): array
    {
        if ($terceroId <= 0) {
            return ['total' => 0, 'usuarios' => 0, 'kardex' => 0, 'envases' => 0];
        }

        $stmt = $this->pdo->prepare(
            'SELECT COUNT(*)
             FROM usuarios
             WHERE tercero_id = :tercero_id
               AND deleted_at IS NULL'
        );
        $stmt->execute(['tercero_id' => $terceroId]);
        $usuarios = (int) $stmt->fetchColumn();

        $stmtKx = $this->pdo->prepare(
            'SELECT (
                (SELECT COUNT(*) FROM kardex_documentos WHERE tercero_id = :t1)
                + (SELECT COUNT(*) FROM kardex_movimientos WHERE tercero_id = :t2)
            )'
        );
        $stmtKx->execute(['t1' => $terceroId, 't2' => $terceroId]);
        $kardex = (int) $stmtKx->fetchColumn();

        $stmtEnv = $this->pdo->prepare(
            'SELECT (
                (SELECT COUNT(*) FROM envases_retornables_terceros WHERE tercero_id = :t1)
                + (SELECT COUNT(*) FROM envases_retornables_movimientos WHERE tercero_id = :t2)
            )'
        );
        $stmtEnv->execute(['t1' => $terceroId, 't2' => $terceroId]);
        $envases = (int) $stmtEnv->fetchColumn();

        $stmtCmp = $this->pdo->prepare('SELECT COUNT(*) FROM compras WHERE tercero_id = :tid AND deleted_at IS NULL');
        $stmtCmp->execute(['tid' => $terceroId]);
        $compras = (int) $stmtCmp->fetchColumn();

        return [
            'total'    => $usuarios + $kardex + $envases + $compras,
            'usuarios' => $usuarios,
            'kardex'   => $kardex,
            'envases'  => $envases,
            'compras'  => $compras,
        ];
    }

    /**
     * @param array<string, mixed> $data
     */
    public function crear(array $data): int
    {
        $sql = "INSERT INTO terceros (
                    empresa_id, sucursal_id, lista_precio_id, tipo_persona, tipo_documento, codigo_doc_sunat,
                    numero_documento, codigo_interno, requiere_regularizacion_fiscal,
                    nombres, apellido_paterno, apellido_materno,
                    razon_social, nombre_comercial, nombre_completo,
                    direccion, ubigeo, departamento, provincia, distrito,
                    telefono, correo, observaciones,
                    origen_datos, estado_sunat, condicion_sunat, ultima_consulta_doc_at,
                    estado, created_by, updated_by
                ) VALUES (
                    :empresa_id, :sucursal_id, :lista_precio_id, :tipo_persona, :tipo_documento, :codigo_doc_sunat,
                    :numero_documento, :codigo_interno, :requiere_regularizacion_fiscal,
                    :nombres, :apellido_paterno, :apellido_materno,
                    :razon_social, :nombre_comercial, :nombre_completo,
                    :direccion, :ubigeo, :departamento, :provincia, :distrito,
                    :telefono, :correo, :observaciones,
                    :origen_datos, :estado_sunat, :condicion_sunat, :ultima_consulta_doc_at,
                    'ACTIVO', :created_by, :updated_by
                )";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([
            'empresa_id'                     => $data['empresa_id'],
            'sucursal_id'                    => $data['sucursal_id'],
            'lista_precio_id'                => $data['lista_precio_id'] ?? null,
            'tipo_persona'                   => $data['tipo_persona'],
            'tipo_documento'                 => $data['tipo_documento'],
            'codigo_doc_sunat'               => $data['codigo_doc_sunat'],
            'numero_documento'               => $data['numero_documento'],
            'codigo_interno'                 => $data['codigo_interno'] ?? null,
            'requiere_regularizacion_fiscal' => (int) ($data['requiere_regularizacion_fiscal'] ?? 0),
            'nombres'                        => $data['nombres'],
            'apellido_paterno'       => $data['apellido_paterno'],
            'apellido_materno'       => $data['apellido_materno'],
            'razon_social'           => $data['razon_social'],
            'nombre_comercial'       => $data['nombre_comercial'],
            'nombre_completo'        => $data['nombre_completo'],
            'direccion'              => $data['direccion'],
            'ubigeo'                 => $data['ubigeo'],
            'departamento'           => $data['departamento'],
            'provincia'              => $data['provincia'],
            'distrito'               => $data['distrito'],
            'telefono'               => $data['telefono'],
            'correo'                 => $data['correo'],
            'observaciones'          => $data['observaciones'],
            'origen_datos'           => $data['origen_datos'],
            'estado_sunat'           => $data['estado_sunat'],
            'condicion_sunat'        => $data['condicion_sunat'],
            'ultima_consulta_doc_at' => $data['ultima_consulta_doc_at'] ?? null,
            'created_by'             => $data['created_by'],
            'updated_by'             => $data['created_by'],
        ]);

        return (int) $this->pdo->lastInsertId();
    }

    /**
     * @param array<string, mixed> $data
     */
    public function actualizar(int $id, int $empresaId, array $data): void
    {
        $sql = 'UPDATE terceros
                SET sucursal_id = :sucursal_id,
                    lista_precio_id = :lista_precio_id,
                    tipo_persona = :tipo_persona,
                    tipo_documento = :tipo_documento,
                    codigo_doc_sunat = :codigo_doc_sunat,
                    numero_documento = :numero_documento,
                    codigo_interno = :codigo_interno,
                    requiere_regularizacion_fiscal = :requiere_regularizacion_fiscal,
                    nombres = :nombres,
                    apellido_paterno = :apellido_paterno,
                    apellido_materno = :apellido_materno,
                    razon_social = :razon_social,
                    nombre_comercial = :nombre_comercial,
                    nombre_completo = :nombre_completo,
                    direccion = :direccion,
                    ubigeo = :ubigeo,
                    departamento = :departamento,
                    provincia = :provincia,
                    distrito = :distrito,
                    telefono = :telefono,
                    correo = :correo,
                    observaciones = :observaciones,
                    origen_datos = :origen_datos,
                    estado_sunat = :estado_sunat,
                    condicion_sunat = :condicion_sunat,
                    ultima_consulta_doc_at = :ultima_consulta_doc_at,
                    updated_by = :updated_by
                WHERE id = :id
                  AND empresa_id = :empresa_id
                  AND deleted_at IS NULL';

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([
            'sucursal_id'            => $data['sucursal_id'],
            'lista_precio_id'        => $data['lista_precio_id'] ?? null,
            'tipo_persona'           => $data['tipo_persona'],
            'tipo_documento'                 => $data['tipo_documento'],
            'codigo_doc_sunat'               => $data['codigo_doc_sunat'],
            'numero_documento'               => $data['numero_documento'],
            'codigo_interno'                 => $data['codigo_interno'] ?? null,
            'requiere_regularizacion_fiscal' => (int) ($data['requiere_regularizacion_fiscal'] ?? 0),
            'nombres'                        => $data['nombres'],
            'apellido_paterno'               => $data['apellido_paterno'],
            'apellido_materno'               => $data['apellido_materno'],
            'razon_social'                   => $data['razon_social'],
            'nombre_comercial'               => $data['nombre_comercial'],
            'nombre_completo'                => $data['nombre_completo'],
            'direccion'                      => $data['direccion'],
            'ubigeo'                         => $data['ubigeo'],
            'departamento'                   => $data['departamento'],
            'provincia'                      => $data['provincia'],
            'distrito'                       => $data['distrito'],
            'telefono'                       => $data['telefono'],
            'correo'                         => $data['correo'],
            'observaciones'                  => $data['observaciones'],
            'origen_datos'                   => $data['origen_datos'],
            'estado_sunat'                   => $data['estado_sunat'],
            'condicion_sunat'                => $data['condicion_sunat'],
            'ultima_consulta_doc_at'         => $data['ultima_consulta_doc_at'] ?? null,
            'updated_by'                     => $data['updated_by'],
            'id'                             => $id,
            'empresa_id'                     => $empresaId,
        ]);
    }

    /**
     * Sincroniza los roles del tercero activando/desactivando registros en `tercero_roles` sin borrado físico.
     *
     * @param array<int, string> $rolesDeseados
     * @return array{
     *     anteriores_activos: array<int, string>,
     *     nuevos_activos: array<int, string>,
     *     activados: array<int, string>,
     *     desactivados: array<int, string>
     * }
     */
    public function sincronizarRoles(int $terceroId, int $empresaId, array $rolesDeseados, int $actorId): array
    {
        $stmtExistentes = $this->pdo->prepare(
            'SELECT id, rol, estado FROM tercero_roles WHERE tercero_id = :tercero_id'
        );
        $stmtExistentes->execute(['tercero_id' => $terceroId]);
        $existentes = $stmtExistentes->fetchAll(PDO::FETCH_ASSOC);

        $mapaExistentes = [];
        $anterioresActivos = [];
        foreach ($existentes as $row) {
            $rol = (string) $row['rol'];
            $mapaExistentes[$rol] = [
                'id'     => (int) $row['id'],
                'estado' => (string) $row['estado'],
            ];
            if ($row['estado'] === 'ACTIVO') {
                $anterioresActivos[] = $rol;
            }
        }

        $stmtInsert = $this->pdo->prepare(
            "INSERT INTO tercero_roles (empresa_id, tercero_id, rol, estado, desactivado_at, created_by, updated_by)
             VALUES (:empresa_id, :tercero_id, :rol, 'ACTIVO', NULL, :created_by, :updated_by)"
        );

        $stmtActivar = $this->pdo->prepare(
            "UPDATE tercero_roles
             SET estado = 'ACTIVO', desactivado_at = NULL, updated_by = :updated_by
             WHERE id = :id"
        );

        $stmtDesactivar = $this->pdo->prepare(
            "UPDATE tercero_roles
             SET estado = 'INACTIVO', desactivado_at = NOW(), updated_by = :updated_by
             WHERE id = :id"
        );

        $activados = [];
        $desactivados = [];

        foreach ($rolesDeseados as $rol) {
            if (!isset($mapaExistentes[$rol])) {
                $stmtInsert->execute([
                    'empresa_id' => $empresaId,
                    'tercero_id' => $terceroId,
                    'rol'        => $rol,
                    'created_by' => $actorId,
                    'updated_by' => $actorId,
                ]);
                $activados[] = $rol;
            } elseif ($mapaExistentes[$rol]['estado'] !== 'ACTIVO') {
                $stmtActivar->execute([
                    'updated_by' => $actorId,
                    'id'         => $mapaExistentes[$rol]['id'],
                ]);
                $activados[] = $rol;
            }
        }

        foreach ($mapaExistentes as $rol => $info) {
            if ($info['estado'] === 'ACTIVO' && !in_array($rol, $rolesDeseados, true)) {
                $stmtDesactivar->execute([
                    'updated_by' => $actorId,
                    'id'         => $info['id'],
                ]);
                $desactivados[] = $rol;
            }
        }

        sort($anterioresActivos);
        $nuevosActivos = array_values(array_unique($rolesDeseados));
        sort($nuevosActivos);
        sort($activados);
        sort($desactivados);

        return [
            'anteriores_activos' => $anterioresActivos,
            'nuevos_activos'     => $nuevosActivos,
            'activados'          => $activados,
            'desactivados'       => $desactivados,
        ];
    }

    public function cambiarEstado(int $id, int $empresaId, string $estado, int $updatedBy): void
    {
        $sql = 'UPDATE terceros
                SET estado = :estado,
                    updated_by = :updated_by
                WHERE id = :id
                  AND empresa_id = :empresa_id
                  AND deleted_at IS NULL';

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([
            'estado'     => $estado,
            'updated_by' => $updatedBy,
            'id'         => $id,
            'empresa_id' => $empresaId,
        ]);
    }

    /**
     * Borrado lógico (Soft Delete) archivando el número de documento para liberar el índice UNIQUE.
     */
    public function eliminarLogico(int $id, int $empresaId, ?string $documentoArchivado, int $updatedBy, ?string $codigoInternoArchivado = null): void
    {
        $sqlTercero = "UPDATE terceros
                       SET numero_documento = :doc_archivado,
                           codigo_interno = COALESCE(:cod_archivado, codigo_interno),
                           estado = 'INACTIVO',
                           deleted_at = NOW(),
                           updated_by = :updated_by
                       WHERE id = :id
                         AND empresa_id = :empresa_id
                         AND deleted_at IS NULL";

        $stmtTercero = $this->pdo->prepare($sqlTercero);
        $stmtTercero->execute([
            'doc_archivado' => $documentoArchivado,
            'cod_archivado' => $codigoInternoArchivado,
            'updated_by'    => $updatedBy,
            'id'            => $id,
            'empresa_id'    => $empresaId,
        ]);

        $sqlRoles = "UPDATE tercero_roles
                     SET estado = 'INACTIVO',
                         desactivado_at = COALESCE(desactivado_at, NOW()),
                         updated_by = :updated_by
                     WHERE tercero_id = :tercero_id
                       AND empresa_id = :empresa_id
                       AND estado = 'ACTIVO'";

        $stmtRoles = $this->pdo->prepare($sqlRoles);
        $stmtRoles->execute([
            'updated_by' => $updatedBy,
            'tercero_id' => $id,
            'empresa_id' => $empresaId,
        ]);
    }

    /**
     * Carga los roles de un conjunto de terceros en una única consulta SQL.
     *
     * @param array<int, int> $terceroIds
     * @return array<int, array<int, array{rol: string, estado: string, desactivado_at: ?string}>>
     */
    private function obtenerRolesPorTerceros(array $terceroIds): array
    {
        if (empty($terceroIds)) {
            return [];
        }

        $placeholders = [];
        $params = [];
        foreach (array_values($terceroIds) as $idx => $tid) {
            $ph = ':tid_' . $idx;
            $placeholders[] = $ph;
            $params['tid_' . $idx] = $tid;
        }

        $sql = sprintf(
            'SELECT tercero_id, rol, estado, desactivado_at
             FROM tercero_roles
             WHERE tercero_id IN (%s)
             ORDER BY estado ASC, rol ASC',
            implode(', ', $placeholders)
        );

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);

        $agrupados = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $tid = (int) $row['tercero_id'];
            $agrupados[$tid][] = [
                'rol'            => (string) $row['rol'],
                'estado'         => (string) $row['estado'],
                'desactivado_at' => $row['desactivado_at'] !== null ? (string) $row['desactivado_at'] : null,
            ];
        }

        return $agrupados;
    }

    /**
     * Calcula los KPIs globales del directorio para la empresa actual.
     *
     * @return array{
     *     total: int,
     *     activos: int,
     *     inactivos: int,
     *     clientes: int,
     *     proveedores: int,
     *     distribuidores: int,
     *     empleados: int
     * }
     */
    private function obtenerResumenEmpresa(int $empresaId): array
    {
        $stmtBase = $this->pdo->prepare(
            "SELECT
                COUNT(*) AS total,
                SUM(CASE WHEN estado = 'ACTIVO' THEN 1 ELSE 0 END) AS activos,
                SUM(CASE WHEN estado = 'INACTIVO' THEN 1 ELSE 0 END) AS inactivos,
                SUM(CASE WHEN tipo_documento = 'SIN_DOC' THEN 1 ELSE 0 END) AS sin_doc
             FROM terceros
             WHERE empresa_id = :empresa_id
               AND deleted_at IS NULL"
        );
        $stmtBase->execute(['empresa_id' => $empresaId]);
        $baseRow = $stmtBase->fetch(PDO::FETCH_ASSOC) ?: [];

        $stmtRoles = $this->pdo->prepare(
            "SELECT
                tr.rol,
                COUNT(*) AS total
             FROM tercero_roles tr
             INNER JOIN terceros t ON t.id = tr.tercero_id
             WHERE tr.empresa_id = :empresa_id
               AND tr.estado = 'ACTIVO'
               AND t.estado = 'ACTIVO'
               AND t.deleted_at IS NULL
             GROUP BY tr.rol"
        );
        $stmtRoles->execute(['empresa_id' => $empresaId]);

        $conteoRoles = [
            'CLIENTE'      => 0,
            'PROVEEDOR'    => 0,
            'DISTRIBUIDOR' => 0,
            'EMPLEADO'     => 0,
        ];
        foreach ($stmtRoles->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $rol = (string) $row['rol'];
            if (array_key_exists($rol, $conteoRoles)) {
                $conteoRoles[$rol] = (int) $row['total'];
            }
        }

        return [
            'total'          => (int) ($baseRow['total'] ?? 0),
            'activos'        => (int) ($baseRow['activos'] ?? 0),
            'inactivos'      => (int) ($baseRow['inactivos'] ?? 0),
            'sin_doc'        => (int) ($baseRow['sin_doc'] ?? 0),
            'clientes'       => $conteoRoles['CLIENTE'],
            'proveedores'    => $conteoRoles['PROVEEDOR'],
            'distribuidores' => $conteoRoles['DISTRIBUIDOR'],
            'empleados'      => $conteoRoles['EMPLEADO'],
        ];
    }
}
