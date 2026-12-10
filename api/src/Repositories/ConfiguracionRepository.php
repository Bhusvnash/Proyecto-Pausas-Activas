<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Http\Row;
use PDO;

class ConfiguracionRepository
{
    public function __construct(private readonly PDO $pdo) {}

    /**
     * @return array<string, mixed>|null
     */
    public function findEffectiveForDevice(int $empresaId, int $dispositivoId): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT id, empresa_id, dispositivo_id, version, horas_pausa, dias_laborables,
                    duracion_segundos, posponer_minutos, max_posposiciones, max_saltos_dia,
                    bloqueo_pantalla_completa, actualizado_en
             FROM configuraciones_pausa
             WHERE empresa_id = :empresa_id
               AND (dispositivo_id = :dispositivo_id OR dispositivo_id IS NULL)
             ORDER BY (dispositivo_id IS NOT NULL) DESC, id DESC
             LIMIT 1'
        );
        $stmt->execute([
            'empresa_id' => $empresaId,
            'dispositivo_id' => $dispositivoId,
        ]);
        $row = Row::fetchAssoc($stmt);
        return $row !== null ? $this->decodeJsonFields($row) : null;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findByScope(int $empresaId, ?int $dispositivoId): ?array
    {
        if ($dispositivoId === null) {
            $stmt = $this->pdo->prepare(
                'SELECT id, empresa_id, dispositivo_id, version, horas_pausa, dias_laborables,
                        duracion_segundos, posponer_minutos, max_posposiciones, max_saltos_dia,
                        bloqueo_pantalla_completa, actualizado_por_usuario_id, actualizado_en
                 FROM configuraciones_pausa
                 WHERE empresa_id = :empresa_id AND dispositivo_id IS NULL
                 LIMIT 1'
            );
            $stmt->execute(['empresa_id' => $empresaId]);
        } else {
            $stmt = $this->pdo->prepare(
                'SELECT id, empresa_id, dispositivo_id, version, horas_pausa, dias_laborables,
                        duracion_segundos, posponer_minutos, max_posposiciones, max_saltos_dia,
                        bloqueo_pantalla_completa, actualizado_por_usuario_id, actualizado_en
                 FROM configuraciones_pausa
                 WHERE empresa_id = :empresa_id AND dispositivo_id = :dispositivo_id
                 LIMIT 1'
            );
            $stmt->execute(['empresa_id' => $empresaId, 'dispositivo_id' => $dispositivoId]);
        }
        $row = Row::fetchAssoc($stmt);
        return $row !== null ? $this->decodeJsonFields($row) : null;
    }

    /**
     * @param list<string> $horasPausa
     * @param list<string> $diasLaborables
     */
    public function upsert(
        int $empresaId,
        ?int $dispositivoId,
        array $horasPausa,
        array $diasLaborables,
        int $duracionSegundos,
        int $posponerMinutos,
        int $maxPosposiciones,
        int $maxSaltosDia,
        bool $bloqueoPantallaCompleta,
        int $usuarioId
    ): void {
        $existing = $this->findByScope($empresaId, $dispositivoId);
        $horasJson = json_encode($horasPausa, JSON_THROW_ON_ERROR);
        $diasJson = json_encode($diasLaborables, JSON_THROW_ON_ERROR);

        if ($existing !== null) {
            $stmt = $this->pdo->prepare(
                'UPDATE configuraciones_pausa
                 SET version = version + 1,
                     horas_pausa = :horas_pausa,
                     dias_laborables = :dias_laborables,
                     duracion_segundos = :duracion_segundos,
                     posponer_minutos = :posponer_minutos,
                     max_posposiciones = :max_posposiciones,
                     max_saltos_dia = :max_saltos_dia,
                     bloqueo_pantalla_completa = :bloqueo_pantalla_completa,
                     actualizado_por_usuario_id = :usuario_id
                 WHERE id = :id'
            );
            $stmt->execute([
                'id' => Row::int($existing, 'id'),
                'horas_pausa' => $horasJson,
                'dias_laborables' => $diasJson,
                'duracion_segundos' => $duracionSegundos,
                'posponer_minutos' => $posponerMinutos,
                'max_posposiciones' => $maxPosposiciones,
                'max_saltos_dia' => $maxSaltosDia,
                'bloqueo_pantalla_completa' => $bloqueoPantallaCompleta ? 1 : 0,
                'usuario_id' => $usuarioId,
            ]);
            return;
        }

        $stmt = $this->pdo->prepare(
            'INSERT INTO configuraciones_pausa (
                empresa_id, dispositivo_id, version, horas_pausa, dias_laborables,
                duracion_segundos, posponer_minutos, max_posposiciones, max_saltos_dia,
                bloqueo_pantalla_completa, actualizado_por_usuario_id
             ) VALUES (
                :empresa_id, :dispositivo_id, 1, :horas_pausa, :dias_laborables,
                :duracion_segundos, :posponer_minutos, :max_posposiciones, :max_saltos_dia,
                :bloqueo_pantalla_completa, :usuario_id
             )'
        );
        $stmt->execute([
            'empresa_id' => $empresaId,
            'dispositivo_id' => $dispositivoId,
            'horas_pausa' => $horasJson,
            'dias_laborables' => $diasJson,
            'duracion_segundos' => $duracionSegundos,
            'posponer_minutos' => $posponerMinutos,
            'max_posposiciones' => $maxPosposiciones,
            'max_saltos_dia' => $maxSaltosDia,
            'bloqueo_pantalla_completa' => $bloqueoPantallaCompleta ? 1 : 0,
            'usuario_id' => $usuarioId,
        ]);
    }

    public function deleteDeviceExceptions(int $empresaId): void
    {
        $stmt = $this->pdo->prepare(
            'DELETE FROM configuraciones_pausa WHERE empresa_id = :empresa_id AND dispositivo_id IS NOT NULL'
        );
        $stmt->execute(['empresa_id' => $empresaId]);
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private function decodeJsonFields(array $row): array
    {
        foreach (['horas_pausa', 'dias_laborables'] as $col) {
            if (is_string($row[$col] ?? null)) {
                $decoded = json_decode($row[$col], true);
                $row[$col] = is_array($decoded) ? $decoded : [];
            }
        }
        return $row;
    }
}
