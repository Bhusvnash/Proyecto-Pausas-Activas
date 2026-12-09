<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Http\Row;
use PDO;

class EmpresaRepository
{
    public function __construct(private readonly PDO $pdo) {}

    /**
     * @return list<array<string, mixed>>
     */
    public function listAll(): array
    {
        $stmt = $this->pdo->query(
            'SELECT id, nombre, nit, contacto_nombre, contacto_email, servicio_activo, motivo_suspension, creado_en, actualizado_en
             FROM empresas
             ORDER BY id DESC'
        );
        if ($stmt === false) {
            return [];
        }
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
            'SELECT id, nombre, nit, contacto_nombre, contacto_email, servicio_activo, motivo_suspension, creado_en, actualizado_en
             FROM empresas
             WHERE id = :id
             LIMIT 1'
        );
        $stmt->execute(['id' => $id]);
        return Row::fetchAssoc($stmt);
    }

    public function create(
        string $nombre,
        ?string $nit,
        ?string $contactoNombre,
        ?string $contactoEmail,
        bool $servicioActivo = true
    ): int {
        $stmt = $this->pdo->prepare(
            'INSERT INTO empresas (nombre, nit, contacto_nombre, contacto_email, servicio_activo)
             VALUES (:nombre, :nit, :contacto_nombre, :contacto_email, :servicio_activo)'
        );
        $stmt->execute([
            'nombre' => $nombre,
            'nit' => $nit,
            'contacto_nombre' => $contactoNombre,
            'contacto_email' => $contactoEmail,
            'servicio_activo' => $servicioActivo ? 1 : 0,
        ]);
        return (int) $this->pdo->lastInsertId();
    }

    public function update(
        int $id,
        string $nombre,
        ?string $nit,
        ?string $contactoNombre,
        ?string $contactoEmail
    ): void {
        $stmt = $this->pdo->prepare(
            'UPDATE empresas
             SET nombre = :nombre, nit = :nit, contacto_nombre = :contacto_nombre, contacto_email = :contacto_email
             WHERE id = :id'
        );
        $stmt->execute([
            'id' => $id,
            'nombre' => $nombre,
            'nit' => $nit,
            'contacto_nombre' => $contactoNombre,
            'contacto_email' => $contactoEmail,
        ]);
    }

    public function setServicioEstado(int $id, bool $activo, ?string $motivo): void
    {
        $stmt = $this->pdo->prepare(
            'UPDATE empresas
             SET servicio_activo = :servicio_activo, motivo_suspension = :motivo_suspension
             WHERE id = :id'
        );
        $stmt->execute([
            'id' => $id,
            'servicio_activo' => $activo ? 1 : 0,
            'motivo_suspension' => $activo ? null : $motivo,
        ]);
    }
}
