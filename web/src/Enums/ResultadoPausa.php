<?php

declare(strict_types=1);

namespace App\Enums;

enum ResultadoPausa: string
{
    case Cumplida = 'cumplida';
    case Saltada = 'saltada';
    case Perdida = 'perdida';
}
