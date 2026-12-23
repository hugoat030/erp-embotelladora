<?php

declare(strict_types=1);

namespace App\Repositories\Tesoreria;

use App\Core\Database;
use PDO;

class TipoCambioRepository
{
    private PDO $pdo;

    public function __construct(?PDO $pdo = null)
    {
        $this->pdo = $pdo ?? Database::getConnection();
    }

    /**
     * @return array<string, mixed>|null
     */
    public function obtenerActual(int $empresaId, string $moneda = 'USD'): ?array
    {
        $stmt = $this->pdo->prepare(
            "SELECT id, empresa_id, moneda, fecha, tipo_cambio_compra, tipo_cambio_venta, updated_at
             FROM tesoreria_tipos_cambio
             WHERE empresa_id = :empresa_id AND moneda = :moneda
             ORDER BY fecha DESC, id DESC
             LIMIT 1"
        );
        $stmt->execute([
            'empresa_id' => $empresaId,
            'moneda'     => strtoupper($moneda),
        ]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row ?: null;
    }

    public function guardarPorFecha(
        int $empresaId,
        string $moneda,
        string $fecha,
        string $compra,
        string $venta,
        int $usuarioId
    ): void {
        $sql = "INSERT INTO tesoreria_tipos_cambio (
                    empresa_id, moneda, fecha, tipo_cambio_compra, tipo_cambio_venta, created_by, updated_by
                ) VALUES (
                    :empresa_id, :moneda, :fecha, :compra, :venta, :created_by, :updated_by
                ) ON DUPLICATE KEY UPDATE
                    tipo_cambio_compra = VALUES(tipo_cambio_compra),
                    tipo_cambio_venta = VALUES(tipo_cambio_venta),
                    updated_by = VALUES(updated_by)";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([
            'empresa_id' => $empresaId,
            'moneda'     => strtoupper($moneda),
            'fecha'      => $fecha,
            'compra'     => $compra,
            'venta'      => $venta,
            'created_by' => $usuarioId,
            'updated_by' => $usuarioId,
        ]);
    }
}
