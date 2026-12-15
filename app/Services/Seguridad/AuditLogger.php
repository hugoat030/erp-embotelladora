<?php

declare(strict_types=1);

namespace App\Services\Seguridad;

use App\Repositories\Seguridad\AuditLogRepository;
use Throwable;

class AuditLogger
{
    private AuditLogRepository $repository;

    public function __construct(?AuditLogRepository $repository = null)
    {
        $this->repository = $repository ?? new AuditLogRepository();
    }

    /**
     * Registra una acción crítica en `audit_logs` con IP, User-Agent y snapshots JSON.
     *
     * @param array<string, mixed>|null $datosAnteriores
     * @param array<string, mixed>|null $datosNuevos
     */
    public function registrar(
        string $accion,
        string $entidad,
        ?int $entidadId = null,
        ?array $datosAnteriores = null,
        ?array $datosNuevos = null,
        ?int $usuarioId = null,
        ?int $empresaId = null
    ): void {
        try {
            $uid = $usuarioId ?? (isset($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : null);
            $eid = $empresaId ?? (isset($_SESSION['empresa_id']) ? (int) $_SESSION['empresa_id'] : 1);

            $this->repository->registrar([
                'empresa_id'       => $eid > 0 ? $eid : 1,
                'usuario_id'       => $uid !== null && $uid > 0 ? $uid : null,
                'ip_address'       => self::obtenerIpCliente(),
                'user_agent'       => self::obtenerUserAgent(),
                'accion'           => mb_substr(strtoupper(trim($accion)), 0, 80, 'UTF-8'),
                'entidad'          => mb_substr(trim($entidad), 0, 80, 'UTF-8'),
                'entidad_id'       => $entidadId,
                'datos_anteriores' => $datosAnteriores !== null ? json_encode($datosAnteriores, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : null,
                'datos_nuevos'     => $datosNuevos !== null ? json_encode($datosNuevos, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : null,
            ]);
        } catch (Throwable $e) {
            $logDir = dirname(__DIR__, 3) . '/storage/logs';
            if (!is_dir($logDir)) {
                @mkdir($logDir, 0775, true);
            }
            $entry = sprintf('[%s] [AUDIT_ERROR] %s%s', date('Y-m-d H:i:s'), $e->getMessage(), PHP_EOL);
            @file_put_contents($logDir . '/app.log', $entry, FILE_APPEND | LOCK_EX);
        }
    }

    public static function obtenerIpCliente(): string
    {
        $ip = (string) ($_SERVER['REMOTE_ADDR'] ?? '127.0.0.1');
        return mb_substr(trim($ip), 0, 45, 'UTF-8');
    }

    public static function obtenerUserAgent(): string
    {
        $ua = (string) ($_SERVER['HTTP_USER_AGENT'] ?? 'Desconocido');
        return mb_substr(trim($ua), 0, 255, 'UTF-8');
    }
}
