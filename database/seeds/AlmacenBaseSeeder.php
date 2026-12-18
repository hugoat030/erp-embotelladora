<?php

declare(strict_types=1);

use Phinx\Seed\AbstractSeed;

class AlmacenBaseSeeder extends AbstractSeed
{
    public function run(): void
    {
        $pdo = $this->getAdapter()->getConnection();

        $empresaId = (int) $pdo->query(
            'SELECT id FROM empresas WHERE deleted_at IS NULL ORDER BY es_principal DESC, id ASC LIMIT 1'
        )->fetchColumn();

        if ($empresaId <= 0) {
            return;
        }

        // 1. Unidades de Medida base con código SUNAT (idempotente)
        $unidades = [
            ['UND', 'NIU', 'Unidad', 'und', 0, 1],
            ['KG',  'KGM', 'Kilogramo', 'kg', 1, 1],
            ['LT',  'LTR', 'Litro', 'L', 1, 1],
            ['CAJ', 'BX',  'Caja', 'caja', 0, 1],
            ['PAQ', 'PK',  'Paquete / Plancha', 'paq', 0, 1],
            ['DOC', 'DZN', 'Docena', 'doc', 0, 0],
            ['MIL', 'MLL', 'Millar', 'mll', 1, 0],
            ['BID', 'NIU', 'Bidón', 'bid', 0, 0],
            ['SRV', 'ZZ',  'Servicio', 'srv', 0, 1],
        ];

        $stmtUnd = $pdo->prepare(
            "INSERT INTO unidades_medida (
                empresa_id, codigo, codigo_sunat, nombre, abreviatura, permite_decimales, es_sistema, estado, created_by, updated_by
            ) VALUES (
                :empresa_id, :codigo, :codigo_sunat, :nombre, :abreviatura, :permite_decimales, :es_sistema, 'ACTIVO', 1, 1
            )
            ON DUPLICATE KEY UPDATE
                codigo_sunat = VALUES(codigo_sunat),
                nombre = VALUES(nombre),
                abreviatura = VALUES(abreviatura),
                permite_decimales = VALUES(permite_decimales),
                es_sistema = GREATEST(es_sistema, VALUES(es_sistema))"
        );

        foreach ($unidades as $u) {
            $stmtUnd->execute([
                'empresa_id'        => $empresaId,
                'codigo'            => $u[0],
                'codigo_sunat'      => $u[1],
                'nombre'            => $u[2],
                'abreviatura'       => $u[3],
                'permite_decimales' => $u[4],
                'es_sistema'        => $u[5],
            ]);
        }

        // 2. Categorías industriales base para embotelladora (idempotente)
        $categorias = [
            ['PREF', 'Preformas PET', 'Preformas de distintos gramajes para soplado propio o maquila'],
            ['TAPA', 'Tapas y Precintos', 'Tapas rosca, tapas de bidón y precintos de seguridad'],
            ['ETIQ', 'Etiquetas y Empaque', 'Etiquetas BOPP/adhesivas, film termoencogible y cajas'],
            ['AGUA', 'Agua de Mesa y Bebidas', 'Productos terminados en botella, paquete y bidón'],
            ['BIDN', 'Envases Retornables', 'Bidones de 20L y envases retornables con trazabilidad'],
            ['INSU', 'Insumos y Químicos de Planta', 'Insumos de tratamiento de agua, sanitización y mantenimiento'],
            ['MAQU', 'Servicios de Soplado / Maquila', 'Servicios industriales prestados a terceros'],
        ];

        $stmtCat = $pdo->prepare(
            "INSERT IGNORE INTO item_categorias (
                empresa_id, codigo, nombre, descripcion, estado, created_by, updated_by
            ) VALUES (
                :empresa_id, :codigo, :nombre, :descripcion, 'ACTIVO', 1, 1
            )"
        );

        foreach ($categorias as $c) {
            $stmtCat->execute([
                'empresa_id'  => $empresaId,
                'codigo'      => $c[0],
                'nombre'      => $c[1],
                'descripcion' => $c[2],
            ]);
        }
    }
}
