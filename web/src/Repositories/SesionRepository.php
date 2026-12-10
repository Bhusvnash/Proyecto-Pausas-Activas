<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Http\Row;
use PDO;

class SesionRepository
{
    public function __construct(private readonly PDO $pdo) {}

    public function create(int $usuarioId, string $tokenHash, string $expiraEn): void
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO sesiones_usuario (usuario_id, token_hash, expira_en)
             VALUES (:usuario_id, :token_hash, :expira_en)'
        );
        $stmt->execute([
            'usuario_id' => $usuarioId,
            'token_hash' => $tokenHash,
            'expira_en' => $expiraEn,
        ]);
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findActiveUserByTokenHash(string $tokenHash): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT u.id, u.empresa_id, e.nombre AS empresa_nombre, u.nombre_completo, u.username, u.rol, u.activo
             FROM sesiones_usuario s
             INNER JOIN usuarios u ON u.id = s.usuario_id
             LEFT JOIN empresas e ON e.id = u.empresa_id
             WHERE s.token_hash = :token_hash
               AND s.expira_en > NOW()
               AND u.activo = 1
             LIMIT 1'
        );
        $stmt->execute(['token_hash' => $tokenHash]);
        return Row::fetchAssoc($stmt);
    }

    public function deleteByTokenHash(string $tokenHash): void
    {
        $stmt = $this->pdo->prepare('DELETE FROM sesiones_usuario WHERE token_hash = :token_hash');
        $stmt->execute(['token_hash' => $tokenHash]);
    }
}
