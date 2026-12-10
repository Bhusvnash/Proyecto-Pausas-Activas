<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Http\Row;
use PDO;

class DispositivoRepository
{
    public function __construct(private readonly PDO $pdo) {}

    /**
     * @return list<array<string, mixed>>
     */
    public function listByEmpresa(int $empresaId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT d.id, d.empresa_id, d.api_key_id, ak.etiqueta AS token_etiqueta,
                    d.nombre_equipo, d.huella_dispositivo, d.ip_local,
                    d.version_config_reportada, d.sesion_desbloqueada, d.comando_pendiente,
                    d.ultimo_heartbeat_en, d.activo, d.registrado_en,
                    TIMESTAMPDIFF(SECOND, d.ultimo_heartbeat_en, NOW()) AS segundos_desde_heartbeat,
                    EXISTS(
                        SELECT 1 FROM configuraciones_pausa cp
                        WHERE cp.empresa_id = d.empresa_id AND cp.dispositivo_id = d.id
                    ) AS tiene_excepcion
             FROM dispositivos d
             INNER JOIN api_keys ak ON ak.id = d.api_key_id
             WHERE d.empresa_id = :empresa_id
             ORDER BY d.id DESC'
        );
        $stmt->execute(['empresa_id' => $empresaId]);
        /** @var list<array<string, mixed>> $rows */
        $rows = $stmt->fetchAll();
        return $rows;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findById(int $id): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT id, empresa_id, api_key_id, nombre_equipo, huella_dispositivo, ip_local,
                    version_config_reportada, sesion_desbloqueada, comando_pendiente,
                    ultimo_heartbeat_en, activo, registrado_en
             FROM dispositivos
             WHERE id = :id
             LIMIT 1'
        );
        $stmt->execute(['id' => $id]);
        return Row::fetchAssoc($stmt);
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findByTokenAndHuella(int $apiKeyId, string $huella): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT id, empresa_id, api_key_id, nombre_equipo, huella_dispositivo, ip_local,
                    version_config_reportada, sesion_desbloqueada, comando_pendiente,
                    ultimo_heartbeat_en, activo, registrado_en
             FROM dispositivos
             WHERE api_key_id = :api_key_id AND huella_dispositivo = :huella
             LIMIT 1'
        );
        $stmt->execute(['api_key_id' => $apiKeyId, 'huella' => $huella]);
        return Row::fetchAssoc($stmt);
    }

    /**
     * @return array<string, mixed>|null
     */
    public function lockApiKeyForActivation(string $tokenKey): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT ak.id, ak.empresa_id, ak.estado, ak.expira_en, ak.max_dispositivos,
                    ak.dispositivos_registrados, e.servicio_activo
             FROM api_keys ak
             INNER JOIN empresas e ON e.id = ak.empresa_id
             WHERE ak.token_key = :token_key
             LIMIT 1
             FOR UPDATE'
        );
        $stmt->execute(['token_key' => $tokenKey]);
        return Row::fetchAssoc($stmt);
    }

    public function create(int $empresaId, int $apiKeyId, string $nombreEquipo, string $huella, ?string $ipLocal): int
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO dispositivos (empresa_id, api_key_id, nombre_equipo, huella_dispositivo, ip_local, ultimo_heartbeat_en)
             VALUES (:empresa_id, :api_key_id, :nombre_equipo, :huella, :ip_local, NOW())'
        );
        $stmt->execute([
            'empresa_id' => $empresaId,
            'api_key_id' => $apiKeyId,
            'nombre_equipo' => $nombreEquipo,
            'huella' => $huella,
            'ip_local' => $ipLocal,
        ]);
        return (int) $this->pdo->lastInsertId();
    }

    public function updateActivationInfo(int $id, string $nombreEquipo, ?string $ipLocal): void
    {
        $stmt = $this->pdo->prepare(
            'UPDATE dispositivos
             SET nombre_equipo = :nombre_equipo, ip_local = :ip_local, activo = 1, ultimo_heartbeat_en = NOW()
             WHERE id = :id'
        );
        $stmt->execute([
            'id' => $id,
            'nombre_equipo' => $nombreEquipo,
            'ip_local' => $ipLocal,
        ]);
    }

    public function updateHeartbeat(int $id, ?string $ipLocal, int $versionConfig, bool $sesionDesbloqueada): void
    {
        $stmt = $this->pdo->prepare(
            'UPDATE dispositivos
             SET ultimo_heartbeat_en = NOW(),
                 ip_local = COALESCE(:ip_local, ip_local),
                 version_config_reportada = :version_config,
                 sesion_desbloqueada = :sesion_desbloqueada
             WHERE id = :id'
        );
        $stmt->execute([
            'id' => $id,
            'ip_local' => $ipLocal,
            'version_config' => $versionConfig,
            'sesion_desbloqueada' => $sesionDesbloqueada ? 1 : 0,
        ]);
    }

    public function clearComandoPendiente(int $id): void
    {
        $stmt = $this->pdo->prepare('UPDATE dispositivos SET comando_pendiente = NULL WHERE id = :id');
        $stmt->execute(['id' => $id]);
    }

    /**
     * @param list<int> $ids
     */
    public function queueComando(int $empresaId, array $ids, string $comando): int
    {
        if ($ids === []) {
            $stmt = $this->pdo->prepare(
                'UPDATE dispositivos SET comando_pendiente = :comando WHERE empresa_id = :empresa_id AND activo = 1'
            );
            $stmt->execute(['comando' => $comando, 'empresa_id' => $empresaId]);
            return $stmt->rowCount();
        }

        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $stmt = $this->pdo->prepare(
            "UPDATE dispositivos SET comando_pendiente = ? WHERE empresa_id = ? AND activo = 1 AND id IN ({$placeholders})"
        );
        $stmt->execute([$comando, $empresaId, ...$ids]);
        return $stmt->rowCount();
    }

    public function deleteById(int $id): void
    {
        $stmt = $this->pdo->prepare('DELETE FROM dispositivos WHERE id = :id');
        $stmt->execute(['id' => $id]);
    }

    /**
     * @param list<int>|null $onlyIds
     * @return list<int>
     */
    public function findActiveIdsByEmpresa(int $empresaId, ?array $onlyIds = null): array
    {
        if ($onlyIds === null || $onlyIds === []) {
            $stmt = $this->pdo->prepare('SELECT id FROM dispositivos WHERE empresa_id = :empresa_id AND activo = 1');
            $stmt->execute(['empresa_id' => $empresaId]);
        } else {
            $placeholders = implode(',', array_fill(0, count($onlyIds), '?'));
            $stmt = $this->pdo->prepare(
                "SELECT id FROM dispositivos WHERE empresa_id = ? AND activo = 1 AND id IN ({$placeholders})"
            );
            $stmt->execute([$empresaId, ...$onlyIds]);
        }

        $rows = $stmt->fetchAll(PDO::FETCH_COLUMN);
        $ids = [];
        foreach ($rows as $v) {
            if (is_int($v) || is_numeric($v)) {
                $ids[] = (int) $v;
            }
        }
        return $ids;
    }

    public function beginTransaction(): void
    {
        $this->pdo->beginTransaction();
    }

    public function commit(): void
    {
        $this->pdo->commit();
    }

    public function rollBack(): void
    {
        if ($this->pdo->inTransaction()) {
            $this->pdo->rollBack();
        }
    }
}
