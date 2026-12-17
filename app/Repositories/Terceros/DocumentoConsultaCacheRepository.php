<?php

declare(strict_types=1);

namespace App\Repositories\Terceros;

use App\Repositories\BaseRepository;
use PDO;

class DocumentoConsultaCacheRepository extends BaseRepository
{
    /**
     * Busca un resultado vigente en caché local para evitar consumo redundante de cuota externa.
     *
     * @return array{proveedor: string, datos: array<string, mixed>, consultado_at: string}|null
     */
    public function buscarVigente(string $tipoDocumento, string $numeroDocumento): ?array
    {
        $sql = 'SELECT proveedor, payload_json, consultado_at
                FROM documento_consultas_cache
                WHERE tipo_documento = :tipo_documento
                  AND numero_documento = :numero_documento
                  AND expira_at > NOW()
                LIMIT 1';

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([
            'tipo_documento'   => $tipoDocumento,
            'numero_documento' => $numeroDocumento,
        ]);

        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($row === false) {
            return null;
        }

        $decoded = json_decode((string) $row['payload_json'], true);
        if (!is_array($decoded)) {
            return null;
        }

        return [
            'proveedor'     => (string) $row['proveedor'],
            'datos'         => $decoded,
            'consultado_at' => (string) $row['consultado_at'],
        ];
    }

    /**
     * Inserta o actualiza el payload normalizado en caché local con vencimiento en días.
     *
     * @param array<string, mixed> $datos
     */
    public function guardar(
        string $tipoDocumento,
        string $numeroDocumento,
        string $proveedor,
        array $datos,
        int $ttlDias
    ): void {
        if ($ttlDias <= 0) {
            return;
        }

        $json = json_encode($datos, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if (!is_string($json)) {
            return;
        }

        $sql = 'INSERT INTO documento_consultas_cache (
                    tipo_documento,
                    numero_documento,
                    proveedor,
                    payload_json,
                    consultado_at,
                    expira_at
                ) VALUES (
                    :tipo_documento,
                    :numero_documento,
                    :proveedor,
                    :payload_json,
                    NOW(),
                    DATE_ADD(NOW(), INTERVAL :ttl_dias DAY)
                )
                ON DUPLICATE KEY UPDATE
                    proveedor = VALUES(proveedor),
                    payload_json = VALUES(payload_json),
                    consultado_at = NOW(),
                    expira_at = VALUES(expira_at)';

        $stmt = $this->pdo->prepare($sql);
        $stmt->bindValue(':tipo_documento', $tipoDocumento);
        $stmt->bindValue(':numero_documento', $numeroDocumento);
        $stmt->bindValue(':proveedor', mb_substr($proveedor, 0, 40, 'UTF-8'));
        $stmt->bindValue(':payload_json', $json);
        $stmt->bindValue(':ttl_dias', $ttlDias, PDO::PARAM_INT);
        $stmt->execute();
    }
}
