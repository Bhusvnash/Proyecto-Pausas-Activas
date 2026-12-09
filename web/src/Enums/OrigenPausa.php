<?php

declare(strict_types=1);

namespace App\Enums;

enum OrigenPausa: string
{
    case Programada = 'programada';
    case Forzada = 'forzada';
}
