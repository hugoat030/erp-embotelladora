<?php

declare(strict_types=1);

use Phinx\Seed\AbstractSeed;

class OrganizacionBaseSeeder extends AbstractSeed
{
    public function run(): void
    {
        $pdo = $this->getAdapter()->getConnection();

        // 1. Empresa principal (ID = 1, sincronizada con empresa_id = 1 de tablas previas)
        $stmtEmp = $pdo->query('SELECT COUNT(*) FROM empresas WHERE id = 1');
        if ((int) $stmtEmp->fetchColumn() === 0) {
            $nombreComercial = 'ERP Embotelladora';
            $stmtBrand = $pdo->query('SELECT nombre_comercial FROM branding_config WHERE empresa_id = 1 LIMIT 1');
            $brandName = $stmtBrand ? $stmtBrand->fetchColumn() : false;
            if (is_string($brandName) && trim($brandName) !== '') {
                $nombreComercial = trim($brandName);
            }

            $stmtInsEmp = $pdo->prepare(
                "INSERT INTO empresas (
                    id, ruc, razon_social, nombre_comercial, direccion_fiscal, telefono, correo,
                    moneda_base, es_principal, estado, created_by, updated_by
                ) VALUES (
                    1, :ruc, :razon_social, :nombre_comercial, :direccion_fiscal, :telefono, :correo,
                    'PEN', 1, 'ACTIVO', 1, 1
                )"
            );
            $stmtInsEmp->execute([
                'ruc'              => '20600000001',
                'razon_social'     => 'EMBOTELLADORA INDUSTRIAL DEL PERU S.A.C.',
                'nombre_comercial' => $nombreComercial,
                'direccion_fiscal' => 'Av. Industrial 1250, Zona Industrial, Lima',
                'telefono'         => '+51999999999',
                'correo'           => 'contacto@embotelladora.local',
            ]);
        }

        // 2. Sucursal / Planta principal
        $stmtSuc = $pdo->query('SELECT id FROM sucursales WHERE empresa_id = 1 AND deleted_at IS NULL ORDER BY id ASC LIMIT 1');
        $sucursalId = (int) ($stmtSuc ? $stmtSuc->fetchColumn() : 0);

        if ($sucursalId <= 0) {
            $stmtInsSuc = $pdo->prepare(
                "INSERT INTO sucursales (
                    empresa_id, codigo, nombre, tipo, direccion, telefono, es_principal, estado, created_by, updated_by
                ) VALUES (
                    1, 'PLANTA_01', 'Planta Principal Embotelladora', 'PLANTA',
                    'Av. Industrial 1250, Zona Industrial, Lima', '+51999999999', 1, 'ACTIVO', 1, 1
                )"
            );
            $stmtInsSuc->execute();
            $sucursalId = (int) $pdo->lastInsertId();
        }

        // 3. Almacenes físicos industriales base (idempotente por código)
        $almacenesBase = [
            [
                'codigo'           => 'ALM-MP',
                'nombre'           => 'Almacén de Materia Prima y Preformas',
                'tipo_industrial'  => 'MATERIA_PRIMA',
                'responsable'      => 'Jefatura de Almacén',
                'ubicacion'        => 'Nave A - Zona de Recepción',
                'permite_despacho' => 0,
            ],
            [
                'codigo'           => 'ALM-SE',
                'nombre'           => 'Almacén de Semielaborados (Soplado)',
                'tipo_industrial'  => 'SEMIELABORADO',
                'responsable'      => 'Supervisión de Producción',
                'ubicacion'        => 'Nave B - Línea de Soplado',
                'permite_despacho' => 0,
            ],
            [
                'codigo'           => 'ALM-PT',
                'nombre'           => 'Almacén de Producto Terminado',
                'tipo_industrial'  => 'PRODUCTO_TERMINADO',
                'responsable'      => 'Jefatura de Despachos',
                'ubicacion'        => 'Nave C - Muelle de Carga',
                'permite_despacho' => 1,
            ],
            [
                'codigo'           => 'ALM-ENV',
                'nombre'           => 'Almacén de Envases Retornables y Bidones',
                'tipo_industrial'  => 'ENVASE_RETORNABLE',
                'responsable'      => 'Control de Retornables',
                'ubicacion'        => 'Patio Norte - Zona de Lavado y Bidones',
                'permite_despacho' => 1,
            ],
        ];

        $stmtCheckAlm = $pdo->prepare(
            'SELECT COUNT(*) FROM almacenes WHERE empresa_id = 1 AND codigo = :codigo AND deleted_at IS NULL'
        );
        $stmtInsAlm = $pdo->prepare(
            "INSERT INTO almacenes (
                empresa_id, sucursal_id, codigo, nombre, tipo_industrial, responsable, ubicacion,
                permite_despacho, estado, created_by, updated_by
            ) VALUES (
                1, :sucursal_id, :codigo, :nombre, :tipo_industrial, :responsable, :ubicacion,
                :permite_despacho, 'ACTIVO', 1, 1
            )"
        );

        foreach ($almacenesBase as $alm) {
            $stmtCheckAlm->execute(['codigo' => $alm['codigo']]);
            if ((int) $stmtCheckAlm->fetchColumn() > 0) {
                continue;
            }

            $stmtInsAlm->execute([
                'sucursal_id'      => $sucursalId,
                'codigo'           => $alm['codigo'],
                'nombre'           => $alm['nombre'],
                'tipo_industrial'  => $alm['tipo_industrial'],
                'responsable'      => $alm['responsable'],
                'ubicacion'        => $alm['ubicacion'],
                'permite_despacho' => $alm['permite_despacho'],
            ]);
        }
    }
}
