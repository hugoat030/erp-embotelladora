<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class Fase23PagoProformasBonificacionPeso extends AbstractMigration
{
    public function up(): void
    {
        // 1. Fase 2 en Compras: estado_pago y monto_pagado
        if ($this->hasTable('compras')) {
            $compras = $this->table('compras');
            if (!$compras->hasColumn('estado_pago')) {
                $compras->addColumn('estado_pago', 'enum', [
                    'values'  => ['PENDIENTE', 'PARCIAL', 'PAGADO'],
                    'default' => 'PENDIENTE',
                    'null'    => false,
                    'after'   => 'fecha_vencimiento',
                ]);
            }
            if (!$compras->hasColumn('monto_pagado')) {
                $compras->addColumn('monto_pagado', 'decimal', [
                    'precision' => 12,
                    'scale'     => 2,
                    'default'   => 0,
                    'null'      => false,
                    'after'     => 'estado_pago',
                ]);
            }
            $compras->update();
        }

        // 2. Fase 2 y Fase 3 en Ventas: estado_pago, monto_pagado, PROFORMA/RECHAZADA, peso_total_kg
        if ($this->hasTable('ventas')) {
            $ventas = $this->table('ventas');
            if (!$ventas->hasColumn('estado_pago')) {
                $ventas->addColumn('estado_pago', 'enum', [
                    'values'  => ['PENDIENTE', 'PARCIAL', 'PAGADO'],
                    'default' => 'PENDIENTE',
                    'null'    => false,
                    'after'   => 'fecha_vencimiento',
                ]);
            }
            if (!$ventas->hasColumn('monto_pagado')) {
                $ventas->addColumn('monto_pagado', 'decimal', [
                    'precision' => 12,
                    'scale'     => 2,
                    'default'   => 0,
                    'null'      => false,
                    'after'     => 'estado_pago',
                ]);
            }
            if (!$ventas->hasColumn('peso_total_kg')) {
                $ventas->addColumn('peso_total_kg', 'decimal', [
                    'precision' => 12,
                    'scale'     => 4,
                    'default'   => 0,
                    'null'      => false,
                    'after'     => 'total_pen',
                ]);
            }
            $ventas->changeColumn('estado', 'enum', [
                'values'  => ['BORRADOR', 'PROFORMA', 'CONFIRMADO', 'ANULADO', 'RECHAZADA'],
                'default' => 'BORRADOR',
                'null'    => false,
            ]);
            $ventas->update();
        }

        // 3. Fase 3 en Venta Detalles: cantidad_bonificada y peso_subtotal_kg
        if ($this->hasTable('venta_detalles')) {
            $detalles = $this->table('venta_detalles');
            if (!$detalles->hasColumn('cantidad_bonificada')) {
                $detalles->addColumn('cantidad_bonificada', 'decimal', [
                    'precision' => 12,
                    'scale'     => 4,
                    'default'   => 0,
                    'null'      => false,
                    'after'     => 'cantidad',
                ]);
            }
            if (!$detalles->hasColumn('peso_subtotal_kg')) {
                $detalles->addColumn('peso_subtotal_kg', 'decimal', [
                    'precision' => 12,
                    'scale'     => 4,
                    'default'   => 0,
                    'null'      => false,
                    'after'     => 'total_linea',
                ]);
            }
            $detalles->update();
        }

        // 4. Permisos RBAC Fases 2 y 3
        if ($this->hasTable('permisos')) {
            $this->execute(
                "INSERT IGNORE INTO permisos (
                    modulo, modulo_nombre, recurso, recurso_nombre, accion, accion_nombre, codigo, descripcion, orden
                ) VALUES
                    ('TESORERIA', 'Tesorería', 'pagos', 'Caja y Pagos', 'rapido', 'Marcar como pagado ahora', 'tesoreria.pagos.rapido', 'Marcar compras o ventas al contado como pagadas al momento de registrar', 178),
                    ('VENTAS', 'Ventas', 'proformas', 'Proformas / Cotizaciones', 'gestionar', 'Gestionar proformas', 'ventas.proformas.gestionar', 'Crear, revalidar, rechazar y convertir proformas a venta', 179),
                    ('VENTAS', 'Ventas', 'ordenes', 'Ventas a Clientes', 'bonificar', 'Otorgar bonificaciones', 'ventas.ordenes.bonificar', 'Incluir unidades bonificadas (promociones 10+1) sin costo en ventas', 180)"
            );

            if ($this->hasTable('cargo_permisos') && $this->hasTable('cargos')) {
                $this->execute(
                    "INSERT IGNORE INTO cargo_permisos (cargo_id, permiso_id, created_by)
                     SELECT c.id, p.id, 1
                     FROM cargos c
                     INNER JOIN permisos p ON p.codigo IN (
                         'tesoreria.pagos.rapido',
                         'ventas.proformas.gestionar',
                         'ventas.ordenes.bonificar'
                     )
                     WHERE c.es_sistema = 1 AND c.deleted_at IS NULL"
                );
            }

            if ($this->hasTable('usuarios')) {
                $this->execute('UPDATE usuarios SET permisos_version = permisos_version + 1 WHERE deleted_at IS NULL');
            }
        }
    }

    public function down(): void
    {
        if ($this->hasTable('cargo_permisos') && $this->hasTable('permisos')) {
            $this->execute(
                "DELETE cp FROM cargo_permisos cp
                 INNER JOIN permisos p ON p.id = cp.permiso_id
                 WHERE p.codigo IN ('tesoreria.pagos.rapido', 'ventas.proformas.gestionar', 'ventas.ordenes.bonificar')"
            );
            $this->execute(
                "DELETE FROM permisos WHERE codigo IN ('tesoreria.pagos.rapido', 'ventas.proformas.gestionar', 'ventas.ordenes.bonificar')"
            );
        }

        if ($this->hasTable('venta_detalles')) {
            $d = $this->table('venta_detalles');
            if ($d->hasColumn('peso_subtotal_kg')) {
                $d->removeColumn('peso_subtotal_kg');
            }
            if ($d->hasColumn('cantidad_bonificada')) {
                $d->removeColumn('cantidad_bonificada');
            }
            $d->update();
        }

        if ($this->hasTable('ventas')) {
            $v = $this->table('ventas');
            if ($v->hasColumn('peso_total_kg')) {
                $v->removeColumn('peso_total_kg');
            }
            if ($v->hasColumn('monto_pagado')) {
                $v->removeColumn('monto_pagado');
            }
            if ($v->hasColumn('estado_pago')) {
                $v->removeColumn('estado_pago');
            }
            $v->changeColumn('estado', 'enum', [
                'values'  => ['BORRADOR', 'CONFIRMADO', 'ANULADO'],
                'default' => 'BORRADOR',
                'null'    => false,
            ]);
            $v->update();
        }

        if ($this->hasTable('compras')) {
            $c = $this->table('compras');
            if ($c->hasColumn('monto_pagado')) {
                $c->removeColumn('monto_pagado');
            }
            if ($c->hasColumn('estado_pago')) {
                $c->removeColumn('estado_pago');
            }
            $c->update();
        }
    }
}
