<?php

declare(strict_types=1);

namespace App\Enums;

enum EstadoToken: string
{
    case Activo = 'activo';
    case Suspendido = 'suspendido';
    case Revocado = 'revocado';
}
