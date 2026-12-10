<?php

declare(strict_types=1);

namespace App\Enums;

enum Rol: string
{
    case Root = 'root';
    case Administrador = 'administrador';
    case Empleado = 'empleado';
}
