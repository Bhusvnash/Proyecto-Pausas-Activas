<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Enums\Rol;
use App\Http\Row;
use PDO;

class UsuarioRepository
{
    public function __construct(private readonly PDO $pdo) {}

    /**
     * @return array<string, mixed>|null
     */
    public function findByUsername(string $username): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT u.id, u.empresa_id, e.nombre AS empresa_nombre, u.nombre_completo, u.username, u.email, u.password_hash, u.rol, u.activo
             FROM usuarios u
             LEFT JOIN empresas e ON e.id = u.empresa_id
             WHERE u.username = :username
             LIMIT 1'
        );
        $stmt->execute(['username' => $username]);
        return Row::fetchAssoc($stmt);
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findById(int $id): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT id, empresa_id, nombre_completo, username, email, rol, activo, ultimo_login_en, creado_en
             FROM usuarios
             WHERE id = :id
             LIMIT 1'
        );
        $stmt->execute(['id' => $id]);
        return Row::fetchAssoc($stmt);
    }

    public function updateLastLogin(int $id): void
    {
        $stmt = $this->pdo->prepare('UPDATE usuarios SET ultimo_login_en = NOW() WHERE id = :id');
        $stmt->execute(['id' => $id]);
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function listByRolAndEmpresa(Rol $rol, ?int $empresaId): array
    {
        if ($empresaId === null) {
            $stmt = $this->pdo->prepare(
                'SELECT u.id, u.empresa_id, e.nombre AS empresa_nombre, u.nombre_completo, u.username, u.email, u.rol, u.activo, u.ultimo_login_en, u.creado_en
                 FROM usuarios u
                 LEFT JOIN empresas e ON e.id = u.empresa_id
                 WHERE u.rol = :rol
                 ORDER BY u.id DESC'
            );
            $stmt->execute(['rol' => $rol->value]);
        } else {
            $stmt = $this->pdo->prepare(
                'SELECT u.id, u.empresa_id, e.nombre AS empresa_nombre, u.nombre_completo, u.username, u.email, u.rol, u.activo, u.ultimo_login_en, u.creado_en
                 FROM usuarios u
                 LEFT JOIN empresas e ON e.id = u.empresa_id
                 WHERE u.rol = :rol AND u.empresa_id = :empresa_id
                 ORDER BY u.id DESC'
            );
            $stmt->execute(['rol' => $rol->value, 'empresa_id' => $empresaId]);
        }

        /** @var list<array<string, mixed>> $rows */
        $rows = $stmt->fetchAll();
        return $rows;
    }

    public function create(
        int $empresaId,
        string $nombreCompleto,
        string $username,
        ?string $email,
        string $passwordHash,
        Rol $rol,
        bool $activo = true
    ): int {
        $stmt = $this->pdo->prepare(
            'INSERT INTO usuarios (empresa_id, nombre_completo, username, email, password_hash, rol, activo)
             VALUES (:empresa_id, :nombre_completo, :username, :email, :password_hash, :rol, :activo)'
        );
        $stmt->execute([
            'empresa_id' => $empresaId,
            'nombre_completo' => $nombreCompleto,
            'username' => $username,
            'email' => $email,
            'password_hash' => $passwordHash,
            'rol' => $rol->value,
            'activo' => $activo ? 1 : 0,
        ]);
        return (int) $this->pdo->lastInsertId();
    }

    public function update(
        int $id,
        string $nombreCompleto,
        ?string $email,
        ?string $passwordHash,
        bool $activo
    ): void {
        if ($passwordHash !== null) {
            $stmt = $this->pdo->prepare(
                'UPDATE usuarios
                 SET nombre_completo = :nombre_completo, email = :email, password_hash = :password_hash, activo = :activo
                 WHERE id = :id'
            );
            $stmt->execute([
                'id' => $id,
                'nombre_completo' => $nombreCompleto,
                'email' => $email,
                'password_hash' => $passwordHash,
                'activo' => $activo ? 1 : 0,
            ]);
            return;
        }

        $stmt = $this->pdo->prepare(
            'UPDATE usuarios
             SET nombre_completo = :nombre_completo, email = :email, activo = :activo
             WHERE id = :id'
        );
        $stmt->execute([
            'id' => $id,
            'nombre_completo' => $nombreCompleto,
            'email' => $email,
            'activo' => $activo ? 1 : 0,
        ]);
    }
}
