<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Enums\EstadoToken;
use App\Http\Row;
use PDO;

class ApiKeyRepository
{
    public function __construct(private readonly PDO $pdo) {}

    /**
     * @return list<array<string, mixed>>
     */
    public function list(?int $empresaId = null): array
    {
        if ($empresaId === null) {
            $stmt = $this->pdo->query(
                'SELECT ak.id, ak.empresa_id, e.nombre AS empresa_nombre, e.servicio_activo,
                        ak.token_key, ak.etiqueta, ak.max_dispositivos, ak.dispositivos_registrados,
                        ak.estado, ak.expira_en, ak.ultimo_uso_en, ak.creado_en
                 FROM api_keys ak
                 INNER JOIN empresas e ON e.id = ak.empresa_id
                 ORDER BY ak.id DESC'
            );
            if ($stmt === false) {
                return [];
            }
            /** @var list<array<string, mixed>> $rows */
            $rows = $stmt->fetchAll();
            return $rows;
        }

        $stmt = $this->pdo->prepare(
            'SELECT ak.id, ak.empresa_id, e.nombre AS empresa_nombre, e.servicio_activo,
                    ak.token_key, ak.etiqueta, ak.max_dispositivos, ak.dispositivos_registrados,
                    ak.estado, ak.expira_en, ak.ultimo_uso_en, ak.creado_en
             FROM api_keys ak
             INNER JOIN empresas e ON e.id = ak.empresa_id
             WHERE ak.empresa_id = :empresa_id
             ORDER BY ak.id DESC'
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
            'SELECT ak.id, ak.empresa_id, e.nombre AS empresa_nombre, e.servicio_activo,
                    ak.token_key, ak.etiqueta, ak.max_dispositivos, ak.dispositivos_registrados,
                    ak.estado, ak.expira_en, ak.ultimo_uso_en, ak.creado_en
             FROM api_keys ak
             INNER JOIN empresas e ON e.id = ak.empresa_id
             WHERE ak.id = :id
             LIMIT 1'
        );
        $stmt->execute(['id' => $id]);
        return Row::fetchAssoc($stmt);
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findByTokenKey(string $tokenKey): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT ak.id, ak.empresa_id, ak.token_key, ak.etiqueta, ak.max_dispositivos,
                    ak.dispositivos_registrados, ak.estado, ak.expira_en,
                    e.servicio_activo, e.motivo_suspension
             FROM api_keys ak
             INNER JOIN empresas e ON e.id = ak.empresa_id
             WHERE ak.token_key = :token_key
             LIMIT 1'
        );
        $stmt->execute(['token_key' => $tokenKey]);
        return Row::fetchAssoc($stmt);
    }

    public function create(
        int $empresaId,
        string $tokenKey,
        string $etiqueta,
        int $maxDispositivos,
        ?string $expiraEn
    ): int {
        $stmt = $this->pdo->prepare(
            'INSERT INTO api_keys (empresa_id, token_key, etiqueta, max_dispositivos, expira_en, estado)
             VALUES (:empresa_id, :token_key, :etiqueta, :max_dispositivos, :expira_en, :estado)'
        );
        $stmt->execute([
            'empresa_id' => $empresaId,
            'token_key' => $tokenKey,
            'etiqueta' => $etiqueta,
            'max_dispositivos' => $maxDispositivos,
            'expira_en' => $expiraEn,
            'estado' => EstadoToken::Activo->value,
        ]);
        return (int) $this->pdo->lastInsertId();
    }

    public function update(int $id, string $etiqueta, int $maxDispositivos, EstadoToken $estado, ?string $expiraEn): void
    {
        $stmt = $this->pdo->prepare(
            'UPDATE api_keys
             SET etiqueta = :etiqueta, max_dispositivos = :max_dispositivos, estado = :estado, expira_en = :expira_en
             WHERE id = :id'
        );
        $stmt->execute([
            'id' => $id,
            'etiqueta' => $etiqueta,
            'max_dispositivos' => $maxDispositivos,
            'estado' => $estado->value,
            'expira_en' => $expiraEn,
        ]);
    }
}
