<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Http\Row;
use PDO;

class EventoPausaRepository
{
    public function __construct(private readonly PDO $pdo) {}

    /**
     * @param list<array<string, mixed>> $events
     */
    public function insertBatchIgnore(int $empresaId, int $dispositivoId, string $nombreEquipo, array $events): int
    {
        $stmt = $this->pdo->prepare(
            'INSERT IGNORE INTO eventos_pausa (
                empresa_id, dispositivo_id, nombre_equipo, evento_uuid, origen, resultado,
                hora_programada, mostrada_en, finalizada_en, posposiciones_usadas,
                saltos_restantes_dia, duracion_configurada_segundos, version_config, sin_conexion
             ) VALUES (
                :empresa_id, :dispositivo_id, :nombre_equipo, :evento_uuid, :origen, :resultado,
                :hora_programada, :mostrada_en, :finalizada_en, :posposiciones_usadas,
                :saltos_restantes_dia, :duracion_configurada_segundos, :version_config, :sin_conexion
             )'
        );

        $inserted = 0;
        foreach ($events as $ev) {
            $stmt->execute([
                'empresa_id' => $empresaId,
                'dispositivo_id' => $dispositivoId,
                'nombre_equipo' => $nombreEquipo,
                'evento_uuid' => $ev['evento_uuid'],
                'origen' => $ev['origen'],
                'resultado' => $ev['resultado'],
                'hora_programada' => $ev['hora_programada'],
                'mostrada_en' => $ev['mostrada_en'],
                'finalizada_en' => $ev['finalizada_en'],
                'posposiciones_usadas' => $ev['posposiciones_usadas'],
                'saltos_restantes_dia' => $ev['saltos_restantes_dia'],
                'duracion_configurada_segundos' => $ev['duracion_configurada_segundos'],
                'version_config' => $ev['version_config'],
                'sin_conexion' => $ev['sin_conexion'],
            ]);
            $inserted += $stmt->rowCount();
        }
        return $inserted;
    }

    /**
     * @param array<string, mixed> $filters
     * @return array<string, mixed>
     */
    public function getPausasSummary(int $empresaId, array $filters): array
    {
        [$where, $params] = $this->buildEventosWhere($empresaId, $filters);

        $stmt = $this->pdo->prepare(
            "SELECT
                COUNT(*) AS pausas_evaluadas,
                SUM(CASE WHEN resultado = 'cumplida' THEN 1 ELSE 0 END) AS cumplidas,
                SUM(CASE WHEN resultado = 'saltada' THEN 1 ELSE 0 END) AS saltadas,
                SUM(CASE WHEN resultado = 'perdida' THEN 1 ELSE 0 END) AS perdidas,
                ROUND(SUM(CASE WHEN resultado = 'cumplida' THEN duracion_configurada_segundos ELSE 0 END) / 60, 2) AS minutos_pausa_realizados,
                ROUND(AVG(posposiciones_usadas), 2) AS promedio_posposiciones,
                ROUND(AVG(CASE WHEN mostrada_en IS NOT NULL THEN TIMESTAMPDIFF(SECOND, hora_programada, mostrada_en) ELSE NULL END), 2) AS tiempo_medio_reaccion_segundos,
                SUM(CASE WHEN origen = 'forzada' THEN 1 ELSE 0 END) AS forzadas_total,
                SUM(CASE WHEN origen = 'forzada' AND resultado = 'cumplida' THEN 1 ELSE 0 END) AS forzadas_cumplidas,
                SUM(CASE WHEN sin_conexion = 1 THEN 1 ELSE 0 END) AS pausas_sin_conexion
             FROM eventos_pausa
             WHERE {$where}"
        );
        $stmt->execute($params);
        $row = Row::fetchAssoc($stmt) ?? [];

        $evaluadas = Row::int($row, 'pausas_evaluadas');
        $cumplidas = Row::int($row, 'cumplidas');
        $forzadasTotal = Row::int($row, 'forzadas_total');
        $forzadasCumplidas = Row::int($row, 'forzadas_cumplidas');

        return [
            'pausas_evaluadas' => $evaluadas,
            'cumplidas' => $cumplidas,
            'saltadas' => Row::int($row, 'saltadas'),
            'perdidas' => Row::int($row, 'perdidas'),
            'porcentaje_cumplimiento' => $evaluadas > 0 ? round(($cumplidas / $evaluadas) * 100, 2) : 0.0,
            'minutos_pausa_realizados' => Row::float($row, 'minutos_pausa_realizados'),
            'promedio_posposiciones' => Row::float($row, 'promedio_posposiciones'),
            'tiempo_medio_reaccion_segundos' => Row::nullableFloat($row, 'tiempo_medio_reaccion_segundos'),
            'pausas_forzadas' => [
                'total' => $forzadasTotal,
                'cumplidas' => $forzadasCumplidas,
                'porcentaje_cumplimiento' => $forzadasTotal > 0 ? round(($forzadasCumplidas / $forzadasTotal) * 100, 2) : 0.0,
            ],
            'pausas_sin_conexion' => Row::int($row, 'pausas_sin_conexion'),
        ];
    }

    /**
     * @param array<string, mixed> $filters
     * @return list<array<string, mixed>>
     */
    public function getEquiposAgotanSaltos(int $empresaId, array $filters): array
    {
        [$where, $params] = $this->buildEventosWhere($empresaId, $filters);
        $stmt = $this->pdo->prepare(
            "SELECT dispositivo_id, nombre_equipo, DATE(hora_programada) AS fecha, COUNT(*) AS eventos
             FROM eventos_pausa
             WHERE {$where} AND resultado = 'saltada' AND saltos_restantes_dia = 0
             GROUP BY dispositivo_id, nombre_equipo, DATE(hora_programada)
             ORDER BY fecha DESC"
        );
        $stmt->execute($params);
        /** @var list<array<string, mixed>> $rows */
        $rows = $stmt->fetchAll();
        return $rows;
    }

    /**
     * @param array<string, mixed> $filters
     * @return list<array<string, mixed>>
     */
    public function getTendenciaCumplimiento(int $empresaId, array $filters): array
    {
        [$where, $params] = $this->buildEventosWhere($empresaId, $filters);
        $stmt = $this->pdo->prepare(
            "SELECT DATE(hora_programada) AS fecha,
                    COUNT(*) AS evaluadas,
                    SUM(CASE WHEN resultado = 'cumplida' THEN 1 ELSE 0 END) AS cumplidas,
                    ROUND(SUM(CASE WHEN resultado = 'cumplida' THEN 1 ELSE 0 END) * 100.0 / COUNT(*), 2) AS porcentaje_cumplimiento
             FROM eventos_pausa
             WHERE {$where}
             GROUP BY DATE(hora_programada)
             ORDER BY fecha ASC"
        );
        $stmt->execute($params);
        /** @var list<array<string, mixed>> $rows */
        $rows = $stmt->fetchAll();
        return $rows;
    }

    /**
     * @param array<string, mixed> $filters
     * @return list<array<string, mixed>>
     */
    public function getMapaCalorDiaHora(int $empresaId, array $filters): array
    {
        [$where, $params] = $this->buildEventosWhere($empresaId, $filters);
        $stmt = $this->pdo->prepare(
            "SELECT DAYNAME(hora_programada) AS dia_semana,
                    HOUR(hora_programada) AS hora,
                    COUNT(*) AS total,
                    SUM(CASE WHEN resultado IN ('saltada', 'perdida') THEN 1 ELSE 0 END) AS no_cumplidas,
                    ROUND(SUM(CASE WHEN resultado IN ('saltada', 'perdida') THEN 1 ELSE 0 END) * 100.0 / COUNT(*), 2) AS porcentaje_no_cumplidas
             FROM eventos_pausa
             WHERE {$where}
             GROUP BY DAYNAME(hora_programada), HOUR(hora_programada)
             ORDER BY hora ASC"
        );
        $stmt->execute($params);
        /** @var list<array<string, mixed>> $rows */
        $rows = $stmt->fetchAll();
        return $rows;
    }

    /**
     * @param array<string, mixed> $filters
     * @return list<array<string, mixed>>
     */
    public function getRankingEquipos(int $empresaId, array $filters): array
    {
        [$where, $params] = $this->buildEventosWhere($empresaId, $filters);
        $stmt = $this->pdo->prepare(
            "SELECT dispositivo_id,
                    nombre_equipo,
                    COUNT(*) AS evaluadas,
                    SUM(CASE WHEN resultado = 'cumplida' THEN 1 ELSE 0 END) AS cumplidas,
                    SUM(CASE WHEN resultado = 'saltada' THEN 1 ELSE 0 END) AS saltadas,
                    SUM(CASE WHEN resultado = 'perdida' THEN 1 ELSE 0 END) AS perdidas,
                    ROUND(SUM(CASE WHEN resultado = 'cumplida' THEN 1 ELSE 0 END) * 100.0 / COUNT(*), 2) AS porcentaje_cumplimiento
             FROM eventos_pausa
             WHERE {$where}
             GROUP BY dispositivo_id, nombre_equipo
             ORDER BY porcentaje_cumplimiento ASC, saltadas DESC"
        );
        $stmt->execute($params);
        /** @var list<array<string, mixed>> $rows */
        $rows = $stmt->fetchAll();
        return $rows;
    }

    /**
     * @return array<string, mixed>
     */
    public function getEstadoEquipos(int $empresaId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT
                COUNT(*) AS total_activos,
                SUM(CASE WHEN ultimo_heartbeat_en >= DATE_SUB(NOW(), INTERVAL 5 MINUTE) THEN 1 ELSE 0 END) AS en_linea,
                SUM(CASE WHEN ultimo_heartbeat_en IS NULL OR ultimo_heartbeat_en < DATE_SUB(NOW(), INTERVAL 5 MINUTE) THEN 1 ELSE 0 END) AS fuera_de_linea
             FROM dispositivos
             WHERE empresa_id = :empresa_id AND activo = 1'
        );
        $stmt->execute(['empresa_id' => $empresaId]);
        $dispRow = Row::fetchAssoc($stmt) ?? [];

        $outdatedStmt = $this->pdo->prepare(
            'SELECT COUNT(*) AS desactualizados
             FROM dispositivos d
             LEFT JOIN configuraciones_pausa c_dev
               ON c_dev.empresa_id = d.empresa_id AND c_dev.dispositivo_id = d.id
             LEFT JOIN configuraciones_pausa c_glob
               ON c_glob.empresa_id = d.empresa_id AND c_glob.dispositivo_id IS NULL
             WHERE d.empresa_id = :empresa_id
               AND d.activo = 1
               AND COALESCE(c_dev.version, c_glob.version, 0) > d.version_config_reportada'
        );
        $outdatedStmt->execute(['empresa_id' => $empresaId]);
        $outdatedRow = Row::fetchAssoc($outdatedStmt) ?? [];

        $cupoStmt = $this->pdo->prepare(
            'SELECT api_key_id, etiqueta, dispositivos_registrados, max_dispositivos, cupos_disponibles, estado_token
             FROM vw_resumen_tokens_empresas
             WHERE empresa_id = :empresa_id'
        );
        $cupoStmt->execute(['empresa_id' => $empresaId]);
        /** @var list<array<string, mixed>> $cupos */
        $cupos = $cupoStmt->fetchAll();

        return [
            'total_activos' => Row::int($dispRow, 'total_activos'),
            'en_linea' => Row::int($dispRow, 'en_linea'),
            'fuera_de_linea' => Row::int($dispRow, 'fuera_de_linea'),
            'configuracion_desactualizada' => Row::int($outdatedRow, 'desactualizados'),
            'cupos_tokens' => $cupos,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function getMensajesIndicadores(int $empresaId, ?string $desde, ?string $hasta): array
    {
        $where = 'na.empresa_id = :empresa_id';
        $params = ['empresa_id' => $empresaId];
        if ($desde !== null) {
            $where .= ' AND na.creado_en >= :desde';
            $params['desde'] = $desde . ' 00:00:00';
        }
        if ($hasta !== null) {
            $where .= ' AND na.creado_en <= :hasta';
            $params['hasta'] = $hasta . ' 23:59:59';
        }

        $msgStmt = $this->pdo->prepare(
            "SELECT
                SUM(CASE WHEN na.tipo = 'notificacion' THEN 1 ELSE 0 END) AS total_notificaciones,
                SUM(CASE WHEN na.tipo = 'alarma' THEN 1 ELSE 0 END) AS total_alarmas
             FROM notificaciones_alertas na
             WHERE {$where}"
        );
        $msgStmt->execute($params);
        $msgRow = Row::fetchAssoc($msgStmt) ?? [];

        $entStmt = $this->pdo->prepare(
            "SELECT
                COUNT(ena.id) AS total_destinatarios,
                SUM(CASE WHEN ena.estado_entrega IN ('entregado', 'confirmado') THEN 1 ELSE 0 END) AS entregados,
                SUM(CASE WHEN na.tipo = 'alarma' AND ena.estado_entrega IN ('entregado', 'confirmado') THEN 1 ELSE 0 END) AS alarmas_entregadas,
                SUM(CASE WHEN na.tipo = 'alarma' AND ena.estado_entrega = 'confirmado' THEN 1 ELSE 0 END) AS alarmas_confirmadas,
                SUM(CASE WHEN na.tipo = 'alarma' AND ena.estado_entrega = 'entregado' THEN 1 ELSE 0 END) AS alarmas_pendientes_confirmar,
                ROUND(AVG(CASE WHEN na.tipo = 'alarma' AND ena.confirmado_en IS NOT NULL AND ena.entregado_en IS NOT NULL THEN TIMESTAMPDIFF(SECOND, ena.entregado_en, ena.confirmado_en) ELSE NULL END), 2) AS tiempo_medio_confirmacion_segundos
             FROM notificaciones_alertas na
             INNER JOIN entregas_notificaciones_alarmas ena ON ena.mensaje_id = na.id
             WHERE {$where}"
        );
        $entStmt->execute($params);
        $entRow = Row::fetchAssoc($entStmt) ?? [];

        $dest = Row::int($entRow, 'total_destinatarios');
        $ent = Row::int($entRow, 'entregados');
        $alarmEnt = Row::int($entRow, 'alarmas_entregadas');
        $alarmConf = Row::int($entRow, 'alarmas_confirmadas');

        return [
            'mensajes_por_tipo' => [
                'notificacion' => Row::int($msgRow, 'total_notificaciones'),
                'alarma' => Row::int($msgRow, 'total_alarmas'),
            ],
            'porcentaje_entrega' => $dest > 0 ? round(($ent / $dest) * 100, 2) : 0.0,
            'porcentaje_alarmas_confirmadas' => $alarmEnt > 0 ? round(($alarmConf / $alarmEnt) * 100, 2) : 0.0,
            'tiempo_medio_confirmacion_segundos' => Row::nullableFloat($entRow, 'tiempo_medio_confirmacion_segundos'),
            'alarmas_pendientes_confirmar' => Row::int($entRow, 'alarmas_pendientes_confirmar'),
        ];
    }

    /**
     * @param array<string, mixed> $filters
     * @return array{0: string, 1: array<string, mixed>}
     */
    private function buildEventosWhere(int $empresaId, array $filters): array
    {
        $clauses = ['empresa_id = :empresa_id'];
        $params = ['empresa_id' => $empresaId];

        if (is_string($filters['desde'] ?? null)) {
            $clauses[] = 'hora_programada >= :desde';
            $params['desde'] = $filters['desde'] . ' 00:00:00';
        }
        if (is_string($filters['hasta'] ?? null)) {
            $clauses[] = 'hora_programada <= :hasta';
            $params['hasta'] = $filters['hasta'] . ' 23:59:59';
        }
        if (is_int($filters['dispositivo_id'] ?? null)) {
            $clauses[] = 'dispositivo_id = :dispositivo_id';
            $params['dispositivo_id'] = $filters['dispositivo_id'];
        }
        if (is_string($filters['origen'] ?? null)) {
            $clauses[] = 'origen = :origen';
            $params['origen'] = $filters['origen'];
        }
        if (is_string($filters['resultado'] ?? null)) {
            $clauses[] = 'resultado = :resultado';
            $params['resultado'] = $filters['resultado'];
        }

        return [implode(' AND ', $clauses), $params];
    }
}
