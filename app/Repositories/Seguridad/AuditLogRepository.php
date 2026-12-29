<?php

declare(strict_types=1);

namespace App\Repositories\Seguridad;

use App\Repositories\BaseRepository;
use PDO;

class AuditLogRepository extends BaseRepository
{
    /**
     * Inserta un registro inmutable en `audit_logs`.
     *
     * @param array{
     *     empresa_id: int,
     *     usuario_id: ?int,
     *     ip_address: ?string,
     *     user_agent: ?string,
     *     accion: string,
     *     entidad: string,
     *     entidad_id: ?int,
     *     datos_anteriores: ?string,
     *     datos_nuevos: ?string
     * } $registro
     */
    public function registrar(array $registro): void
    {
        $sql = 'INSERT INTO audit_logs (
                    empresa_id,
                    usuario_id,
                    ip_address,
                    user_agent,
                    accion,
                    entidad,
                    entidad_id,
                    datos_anteriores,
                    datos_nuevos
                ) VALUES (
                    :empresa_id,
                    :usuario_id,
                    :ip_address,
                    :user_agent,
                    :accion,
                    :entidad,
                    :entidad_id,
                    :datos_anteriores,
                    :datos_nuevos
                )';

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([
            'empresa_id'       => $registro['empresa_id'],
            'usuario_id'       => $registro['usuario_id'],
            'ip_address'       => $registro['ip_address'],
            'user_agent'       => $registro['user_agent'],
            'accion'           => $registro['accion'],
            'entidad'          => $registro['entidad'],
            'entidad_id'       => $registro['entidad_id'],
            'datos_anteriores' => $registro['datos_anteriores'],
            'datos_nuevos'     => $registro['datos_nuevos'],
        ]);
    }

    /**
     * Lista eventos de auditoría paginados en servidor con filtros forenses (sin consultas N+1).
     *
     * @param array{
     *     q?: string,
     *     usuario_id?: int,
     *     entidad?: string,
     *     accion?: string,
     *     fecha_desde?: string,
     *     fecha_hasta?: string
     * } $filtros
     * @return array{
     *     items: array<int, array<string, mixed>>,
     *     meta: array{page: int, per_page: int, total: int, last_page: int},
     *     resumen: array{total: int, hoy: int, alertas_acceso: int, cambios_criticos: int}
     * }
     */
    public function paginar(
        int $empresaId,
        array $filtros,
        int $page,
        int $perPage,
        string $inicioHoy,
        string $inicioHace7Dias
    ): array {
        $pag = $this->normalizarPaginacion($page, $perPage);
        [$whereSql, $params] = $this->construirFiltrosWhere($empresaId, $filtros);

        $stmtTotal = $this->pdo->prepare(
            "SELECT COUNT(*)
             FROM audit_logs a
             LEFT JOIN usuarios u ON u.id = a.usuario_id
             WHERE {$whereSql}"
        );
        $stmtTotal->execute($params);
        $total = (int) $stmtTotal->fetchColumn();

        $meta = $this->construirMetaPaginacion($pag['page'], $pag['per_page'], $total);
        $offset = ($meta['page'] - 1) * $meta['per_page'];

        $sql = "SELECT
                    a.id,
                    a.empresa_id,
                    a.usuario_id,
                    a.ip_address,
                    a.user_agent,
                    a.accion,
                    a.entidad,
                    a.entidad_id,
                    a.datos_anteriores,
                    a.datos_nuevos,
                    a.created_at,
                    u.usuario AS actor_usuario,
                    u.nombres AS actor_nombres,
                    u.apellidos AS actor_apellidos,
                    c.nombre AS actor_cargo_nombre
                FROM audit_logs a
                LEFT JOIN usuarios u ON u.id = a.usuario_id
                LEFT JOIN cargos c ON c.id = u.cargo_id
                WHERE {$whereSql}
                ORDER BY a.created_at DESC, a.id DESC
                LIMIT :limit OFFSET :offset";

        $stmt = $this->pdo->prepare($sql);
        foreach ($params as $key => $value) {
            $stmt->bindValue(':' . $key, $value);
        }
        $stmt->bindValue(':limit', $meta['per_page'], PDO::PARAM_INT);
        $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
        $stmt->execute();

        $items = $stmt->fetchAll(PDO::FETCH_ASSOC);

        // KPIs globales de seguridad de la empresa
        $sqlResumen = "SELECT
                            COUNT(*) AS total,
                            SUM(CASE WHEN created_at >= :inicio_hoy THEN 1 ELSE 0 END) AS hoy,
                            SUM(CASE
                                WHEN created_at >= :hace_7d_alertas
                                 AND accion IN ('LOGIN_FALLIDO', 'CUENTA_BLOQUEADA', 'LOGIN_BLOQUEADO', 'ACCESO_DENEGADO', 'SESION_REVOCADA_EN_VIVO', 'ENLACE_ACTIVACION_RECHAZADO')
                                THEN 1 ELSE 0
                            END) AS alertas_acceso,
                            SUM(CASE
                                WHEN created_at >= :hace_7d_criticos
                                 AND accion IN (
                                     'ACTUALIZAR_PERMISOS_CARGO',
                                     'CAMBIAR_ESTADO_USUARIO',
                                     'CAMBIAR_ESTADO_CARGO',
                                     'ELIMINAR_CARGO',
                                     'ELIMINAR_EMPRESA',
                                     'ELIMINAR_SUCURSAL',
                                     'ELIMINAR_ALMACEN',
                                     'ELIMINAR_TERCERO',
                                     'ELIMINAR_UNIDAD',
                                     'ELIMINAR_CATEGORIA_ITEM',
                                     'ELIMINAR_ITEM',
                                     'ANULAR_KARDEX',
                                     'ANULAR_COMPRA',
                                     'ELIMINAR_COMPRA',
                                     'ANULAR_VENTA',
                                     'ELIMINAR_VENTA',
                                     'ELIMINAR_CUENTA_TESORERIA',
                                     'ANULAR_MOVIMIENTO_TESORERIA',
                                     'RESETEAR_CLAVE_USUARIO',
                                     'GENERAR_ENLACE_RECUPERACION',
                                     'REVOCAR_SESIONES_USUARIO',
                                     'LOGOUT_GLOBAL'
                                 )
                                THEN 1 ELSE 0
                            END) AS cambios_criticos
                       FROM audit_logs
                       WHERE empresa_id = :empresa_id";

        $stmtResumen = $this->pdo->prepare($sqlResumen);
        $stmtResumen->execute([
            'inicio_hoy'       => $inicioHoy,
            'hace_7d_alertas'  => $inicioHace7Dias,
            'hace_7d_criticos' => $inicioHace7Dias,
            'empresa_id'       => $empresaId,
        ]);
        $resRow = $stmtResumen->fetch(PDO::FETCH_ASSOC) ?: [];

        return [
            'items'   => $items,
            'meta'    => $meta,
            'resumen' => [
                'total'            => (int) ($resRow['total'] ?? 0),
                'hoy'              => (int) ($resRow['hoy'] ?? 0),
                'alertas_acceso'   => (int) ($resRow['alertas_acceso'] ?? 0),
                'cambios_criticos' => (int) ($resRow['cambios_criticos'] ?? 0),
            ],
        ];
    }

    /**
     * Obtiene el detalle completo de un evento puntual de auditoría.
     *
     * @return array<string, mixed>|null
     */
    public function buscarPorId(int $id, int $empresaId): ?array
    {
        $sql = 'SELECT
                    a.id,
                    a.empresa_id,
                    a.usuario_id,
                    a.ip_address,
                    a.user_agent,
                    a.accion,
                    a.entidad,
                    a.entidad_id,
                    a.datos_anteriores,
                    a.datos_nuevos,
                    a.created_at,
                    u.usuario AS actor_usuario,
                    u.nombres AS actor_nombres,
                    u.apellidos AS actor_apellidos,
                    c.nombre AS actor_cargo_nombre,
                    c.codigo AS actor_cargo_codigo
                FROM audit_logs a
                LEFT JOIN usuarios u ON u.id = a.usuario_id
                LEFT JOIN cargos c ON c.id = u.cargo_id
                WHERE a.id = :id
                  AND a.empresa_id = :empresa_id
                LIMIT 1';

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([
            'id'         => $id,
            'empresa_id' => $empresaId,
        ]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row !== false ? $row : null;
    }

    /**
     * Devuelve los pares únicos (entidad, accion) presentes en `audit_logs` aprovechando el índice
     * compuesto `(empresa_id, entidad, accion)`, sin precargar catálogos no acotados como usuarios.
     *
     * @return array<int, array{entidad: string, accion: string}>
     */
    public function listarParesEntidadAccion(int $empresaId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT DISTINCT entidad, accion
             FROM audit_logs
             WHERE empresa_id = :empresa_id
             ORDER BY entidad ASC, accion ASC'
        );
        $stmt->execute(['empresa_id' => $empresaId]);

        $pares = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $pares[] = [
                'entidad' => (string) $row['entidad'],
                'accion'  => (string) $row['accion'],
            ];
        }

        return $pares;
    }

    /**
     * Búsqueda acotada y paginada de usuarios en servidor para el selector remoto de Auditoría
     * (evita renderizar cientos o miles de `<option>` en el DOM).
     *
     * @return array<int, array<string, mixed>>
     */
    public function buscarUsuariosFiltro(int $empresaId, string $q = '', int $limit = 20): array
    {
        $limiteSeguro = max(1, min(50, $limit));
        $busqueda = trim($q);

        $where = ['empresa_id = :empresa_id', 'deleted_at IS NULL'];
        $params = ['empresa_id' => $empresaId];

        if ($busqueda !== '') {
            $where[] = "(usuario LIKE :q_usr
                OR nombres LIKE :q_nom
                OR apellidos LIKE :q_ape
                OR CONCAT(nombres, ' ', apellidos) LIKE :q_full)";
            $like = '%' . $busqueda . '%';
            $params['q_usr'] = $like;
            $params['q_nom'] = $like;
            $params['q_ape'] = $like;
            $params['q_full'] = $like;
        }

        $sql = sprintf(
            'SELECT id, usuario, nombres, apellidos, estado
             FROM usuarios
             WHERE %s
             ORDER BY nombres ASC, apellidos ASC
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
     * Obtiene eventos filtrados para exportación controlada (con límite de seguridad para hosting compartido).
     *
     * @param array<string, mixed> $filtros
     * @return array<int, array<string, mixed>>
     */
    public function listarParaExportacion(int $empresaId, array $filtros, int $limite = 5000): array
    {
        [$whereSql, $params] = $this->construirFiltrosWhere($empresaId, $filtros);

        $sql = "SELECT
                    a.id,
                    a.created_at,
                    a.accion,
                    a.entidad,
                    a.entidad_id,
                    a.ip_address,
                    a.user_agent,
                    a.datos_anteriores,
                    a.datos_nuevos,
                    u.usuario AS actor_usuario,
                    u.nombres AS actor_nombres,
                    u.apellidos AS actor_apellidos
                FROM audit_logs a
                LEFT JOIN usuarios u ON u.id = a.usuario_id
                WHERE {$whereSql}
                ORDER BY a.created_at DESC, a.id DESC
                LIMIT :limite";

        $stmt = $this->pdo->prepare($sql);
        foreach ($params as $key => $value) {
            $stmt->bindValue(':' . $key, $value);
        }
        $stmt->bindValue(':limite', max(1, min(10000, $limite)), PDO::PARAM_INT);
        $stmt->execute();

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Construye cláusula WHERE parametrizada y segura contra SQL Injection.
     *
     * @param array<string, mixed> $filtros
     * @return array{0: string, 1: array<string, mixed>}
     */
    private function construirFiltrosWhere(int $empresaId, array $filtros): array
    {
        $where = ['a.empresa_id = :empresa_id'];
        $params = ['empresa_id' => $empresaId];

        $q = trim((string) ($filtros['q'] ?? ''));
        if ($q !== '') {
            $where[] = "(a.accion LIKE :q_acc
                OR a.entidad LIKE :q_ent
                OR COALESCE(a.ip_address, '') LIKE :q_ip
                OR COALESCE(u.usuario, '') LIKE :q_usr
                OR CONCAT(COALESCE(u.nombres, ''), ' ', COALESCE(u.apellidos, '')) LIKE :q_nom
                OR CAST(COALESCE(a.entidad_id, '') AS CHAR) LIKE :q_eid
                OR COALESCE(a.datos_nuevos, '') LIKE :q_new)";
            $like = '%' . $q . '%';
            $params['q_acc'] = $like;
            $params['q_ent'] = $like;
            $params['q_ip'] = $like;
            $params['q_usr'] = $like;
            $params['q_nom'] = $like;
            $params['q_eid'] = $like;
            $params['q_new'] = $like;
        }

        $usuarioId = (int) ($filtros['usuario_id'] ?? 0);
        if ($usuarioId > 0) {
            $where[] = 'a.usuario_id = :usuario_id';
            $params['usuario_id'] = $usuarioId;
        }

        $entidad = trim((string) ($filtros['entidad'] ?? ''));
        if ($entidad !== '') {
            $where[] = 'a.entidad = :entidad';
            $params['entidad'] = $entidad;
        }

        $accion = strtoupper(trim((string) ($filtros['accion'] ?? '')));
        if ($accion !== '') {
            $where[] = 'a.accion = :accion';
            $params['accion'] = $accion;
        }

        $fechaDesde = trim((string) ($filtros['fecha_desde'] ?? ''));
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $fechaDesde)) {
            $where[] = 'a.created_at >= :fecha_desde';
            $params['fecha_desde'] = $fechaDesde . ' 00:00:00';
        }

        $fechaHasta = trim((string) ($filtros['fecha_hasta'] ?? ''));
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $fechaHasta)) {
            $where[] = 'a.created_at <= :fecha_hasta';
            $params['fecha_hasta'] = $fechaHasta . ' 23:59:59';
        }

        return [implode(' AND ', $where), $params];
    }
}
