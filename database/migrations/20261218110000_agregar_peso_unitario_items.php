<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class AgregarPesoUnitarioItems extends AbstractMigration
{
    public function up(): void
    {
        if ($this->hasTable('items')) {
            $items = $this->table('items');
            if (!$items->hasColumn('peso_unitario_kg')) {
                $items
                    ->addColumn('peso_unitario_kg', 'decimal', [
                        'precision' => 12,
                        'scale'     => 4,
                        'null'      => true,
                        'after'     => 'precio_referencial',
                    ])
                    ->update();
            }
        }
    }

    public function down(): void
    {
        if ($this->hasTable('items')) {
            $items = $this->table('items');
            if ($items->hasColumn('peso_unitario_kg')) {
                $items->removeColumn('peso_unitario_kg')->update();
            }
        }
    }
}
