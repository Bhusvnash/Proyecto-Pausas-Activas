<?php

declare(strict_types=1);

namespace App\DTO;

use App\Enums\Rol;

final readonly class AuthUser
{
    public function __construct(
        public int $id,
        public ?int $empresaId,
        public Rol $rol,
        public string $nombreCompleto,
        public string $username,
    ) {}

    /**
     * @return array{id: int, empresa_id: ?int, rol: string, nombre_completo: string, username: string}
     */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'empresa_id' => $this->empresaId,
            'rol' => $this->rol->value,
            'nombre_completo' => $this->nombreCompleto,
            'username' => $this->username,
        ];
    }
}
