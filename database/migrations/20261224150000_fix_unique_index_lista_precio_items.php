<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class FixUniqueIndexListaPrecioItems extends AbstractMigration
{
    public function up(): void
    {
        $table = $this->table('lista_precio_items');

        if (!$table->hasIndex(['empresa_id', 'lista_precio_id', 'item_id', 'cantidad_minima'])) {
            $table->addIndex(
                ['empresa_id', 'lista_precio_id', 'item_id', 'cantidad_minima'],
                ['unique' => true, 'name' => 'uq_lpi_emp_lista_item_cant']
            )->update();
        }

        // Eliminar cualquier índice único antiguo de 3 columnas (empresa_id, lista_precio_id, item_id)
        $rows = $this->fetchAll('SHOW INDEX FROM lista_precio_items WHERE Non_unique = 0');
        $byName = [];
        foreach ($rows as $row) {
            $name = (string) ($row['Key_name'] ?? '');
            if ($name === '' || $name === 'PRIMARY') {
                continue;
            }
            $seq = (int) ($row['Seq_in_index'] ?? 0);
            $byName[$name][$seq] = (string) ($row['Column_name'] ?? '');
        }

        foreach ($byName as $indexName => $cols) {
            ksort($cols);
            $colList = array_values($cols);
            if ($colList === ['empresa_id', 'lista_precio_id', 'item_id']) {
                $this->execute("ALTER TABLE lista_precio_items DROP INDEX `{$indexName}`");
            }
        }
    }

    public function down(): void
    {
        $rows = $this->fetchAll('SHOW INDEX FROM lista_precio_items WHERE Non_unique = 0 AND Key_name = "uq_lpi_emp_lista_item"');
        if (empty($rows)) {
            $this->table('lista_precio_items')
                ->addIndex(
                    ['empresa_id', 'lista_precio_id', 'item_id'],
                    ['unique' => true, 'name' => 'uq_lpi_emp_lista_item']
                )
                ->update();
        }
    }
}
