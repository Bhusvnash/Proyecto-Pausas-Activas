<?php

declare(strict_types=1);

namespace App\Http;

final class ValidationException extends HttpException
{
    /**
     * @param array<string, string> $errors
     */
    public function __construct(
        public readonly array $errors,
        string $message = 'Errores de validación.',
    ) {
        parent::__construct(422, $message);
    }
}
