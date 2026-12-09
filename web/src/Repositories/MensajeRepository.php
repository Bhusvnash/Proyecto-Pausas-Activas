<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Http\Row;
use DateTimeImmutable;
use PDO;

class MensajeRepository
{
    public function __construct(private readonly PDO $pdo) {}

    /**
     * @param list<int> $dispositivoIds
     * @param list<string>|null $diasSemana
     * @param array<string, mixed> $payload
     */
    public function createWithDeliveries(
        int $empresaId,
        int $usuarioId,
        string $tipo,
        string $prioridad,
        string $titulo,
        string $textoMensaje,
        string $alineacionTexto,
        string $imagenOrigen,
        ?string $imagenUrl,
        ?string $imagenAlt,
        string $programacionModo,
        ?string $fechaHoraUnica,
        ?string $horaDiaria,
        ?array $diasSemana,
        string $alcanceDestinatarios,
        array $payload,
        array $dispositivoIds
    ): int {
        $this->pdo->beginTransaction();
        try {
            $stmt = $this->pdo->prepare(
                'INSERT INTO notificaciones_alertas (
                    empresa_id, creado_por_usuario_id, tipo, prioridad, titulo, texto_mensaje,
                    alineacion_texto, imagen_origen, imagen_url, imagen_alt,
                    programacion_modo, fecha_hora_unica, hora_diaria, dias_semana,
                    alcance_destinatarios, payload_json, activo
                 ) VALUES (
                    :empresa_id, :usuario_id, :tipo, :prioridad, :titulo, :texto_mensaje,
                    :alineacion_texto, :imagen_origen, :imagen_url, :imagen_alt,
                    :programacion_modo, :fecha_hora_unica, :hora_diaria, :dias_semana,
                    :alcance_destinatarios, :payload_json, 1
                 )'
            );
            $stmt->execute([
                'empresa_id' => $empresaId,
                'usuario_id' => $usuarioId,
                'tipo' => $tipo,
                'prioridad' => $prioridad,
                'titulo' => $titulo,
                'texto_mensaje' => $textoMensaje,
                'alineacion_texto' => $alineacionTexto,
                'imagen_origen' => $imagenOrigen,
                'imagen_url' => $imagenUrl,
                'imagen_alt' => $imagenAlt,
                'programacion_modo' => $programacionModo,
                'fecha_hora_unica' => $fechaHoraUnica,
                'hora_diaria' => $horaDiaria,
                'dias_semana' => $diasSemana !== null ? json_encode($diasSemana, JSON_THROW_ON_ERROR) : null,
                'alcance_destinatarios' => $alcanceDestinatarios,
                'payload_json' => json_encode($payload, JSON_THROW_ON_ERROR),
            ]);

            $mensajeId = (int) $this->pdo->lastInsertId();

            $deliveryStmt = $this->pdo->prepare(
                'INSERT INTO entregas_notificaciones_alarmas (mensaje_id, dispositivo_id, estado_entrega)
                 VALUES (:mensaje_id, :dispositivo_id, :estado)'
            );
            foreach ($dispositivoIds as $dispId) {
                $deliveryStmt->execute([
                    'mensaje_id' => $mensajeId,
                    'dispositivo_id' => $dispId,
                    'estado' => 'pendiente',
                ]);
            }

            $this->pdo->commit();
            return $mensajeId;
        } catch (\Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function listByEmpresa(int $empresaId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT na.id, na.empresa_id, na.tipo, na.prioridad, na.titulo, na.texto_mensaje,
                    na.alineacion_texto, na.imagen_origen, na.imagen_url, na.imagen_alt,
                    na.programacion_modo, na.fecha_hora_unica, na.hora_diaria, na.dias_semana,
                    na.alcance_destinatarios, na.activo, na.creado_en,
                    COUNT(ena.id) AS total_destinatarios,
                    SUM(CASE WHEN ena.estado_entrega IN (\'entregado\', \'confirmado\') THEN 1 ELSE 0 END) AS total_entregados,
                    SUM(CASE WHEN ena.estado_entrega = \'confirmado\' THEN 1 ELSE 0 END) AS total_confirmados
             FROM notificaciones_alertas na
             LEFT JOIN entregas_notificaciones_alarmas ena ON ena.mensaje_id = na.id
             WHERE na.empresa_id = :empresa_id
             GROUP BY na.id
             ORDER BY na.id DESC'
        );
        $stmt->execute(['empresa_id' => $empresaId]);
        /** @var list<array<string, mixed>> $rows */
        $rows = $stmt->fetchAll();
        return $rows;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function findDueForDevice(int $dispositivoId, ?DateTimeImmutable $now = null): array
    {
        $now ??= new DateTimeImmutable('now');
        $nowStr = $now->format('Y-m-d H:i:s');
        $timeStr = $now->format('H:i:s');
        $dayName = $now->format('l');

        $stmt = $this->pdo->prepare(
            'SELECT ena.id AS entrega_id, na.id AS mensaje_id, na.tipo, na.prioridad,
                    na.titulo, na.texto_mensaje, na.alineacion_texto, na.imagen_origen,
                    na.imagen_url, na.imagen_alt, na.programacion_modo, na.fecha_hora_unica,
                    na.hora_diaria, na.dias_semana, na.payload_json
             FROM entregas_notificaciones_alarmas ena
             INNER JOIN notificaciones_alertas na ON na.id = ena.mensaje_id
             WHERE ena.dispositivo_id = :dispositivo_id
               AND ena.estado_entrega = \'pendiente\'
               AND na.activo = 1
             ORDER BY ena.id ASC'
        );
        $stmt->execute(['dispositivo_id' => $dispositivoId]);
        /** @var list<array<string, mixed>> $rows */
        $rows = $stmt->fetchAll();

        $due = [];
        foreach ($rows as $row) {
            $modo = Row::str($row, 'programacion_modo');
            if ($modo === 'inmediato') {
                $due[] = $this->formatDueRow($row);
                continue;
            }
            if ($modo === 'una_vez') {
                $fecha = Row::nullableStr($row, 'fecha_hora_unica');
                if ($fecha !== null && $fecha <= $nowStr) {
                    $due[] = $this->formatDueRow($row);
                }
                continue;
            }
            if ($modo === 'diario') {
                $hora = Row::nullableStr($row, 'hora_diaria');
                $diasRaw = is_string($row['dias_semana'] ?? null) ? json_decode($row['dias_semana'], true) : [];
                $dias = is_array($diasRaw) ? $diasRaw : [];
                if ($hora !== null && $hora <= $timeStr && in_array($dayName, $dias, true)) {
                    $due[] = $this->formatDueRow($row);
                }
            }
        }

        return $due;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findDeliveryForDevice(int $entregaId, int $dispositivoId): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT id, mensaje_id, dispositivo_id, estado_entrega
             FROM entregas_notificaciones_alarmas
             WHERE id = :id AND dispositivo_id = :dispositivo_id
             LIMIT 1'
        );
        $stmt->execute(['id' => $entregaId, 'dispositivo_id' => $dispositivoId]);
        return Row::fetchAssoc($stmt);
    }

    public function markDelivered(int $entregaId): void
    {
        $stmt = $this->pdo->prepare(
            'UPDATE entregas_notificaciones_alarmas
             SET estado_entrega = \'entregado\', entregado_en = COALESCE(entregado_en, NOW())
             WHERE id = :id AND estado_entrega = \'pendiente\''
        );
        $stmt->execute(['id' => $entregaId]);
    }

    public function markConfirmed(int $entregaId): void
    {
        $stmt = $this->pdo->prepare(
            'UPDATE entregas_notificaciones_alarmas
             SET estado_entrega = \'confirmado\',
                 entregado_en = COALESCE(entregado_en, NOW()),
                 confirmado_en = COALESCE(confirmado_en, NOW())
             WHERE id = :id'
        );
        $stmt->execute(['id' => $entregaId]);
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private function formatDueRow(array $row): array
    {
        $payload = is_string($row['payload_json'] ?? null) ? json_decode($row['payload_json'], true) : [];
        return [
            'entrega_id' => Row::int($row, 'entrega_id'),
            'mensaje_id' => Row::int($row, 'mensaje_id'),
            'tipo' => Row::str($row, 'tipo'),
            'prioridad' => Row::str($row, 'prioridad'),
            'titulo' => Row::str($row, 'titulo'),
            'texto_mensaje' => Row::str($row, 'texto_mensaje'),
            'alineacion_texto' => Row::str($row, 'alineacion_texto'),
            'imagen_origen' => Row::str($row, 'imagen_origen'),
            'imagen_url' => $row['imagen_url'] ?? null,
            'imagen_alt' => $row['imagen_alt'] ?? null,
            'payload' => is_array($payload) ? $payload : [],
        ];
    }
}
