<?php

declare(strict_types=1);

namespace App\Http;

final class JsonResponse
{
    /**
     * @param array<string, mixed> $payload
     */
    public static function send(int $status, array $payload, string $corsOrigin = '*'): void
    {
        if (!headers_sent()) {
            http_response_code($status);
            header('Content-Type: application/json; charset=utf-8');
            header('Access-Control-Allow-Origin: ' . $corsOrigin);
            header('Access-Control-Allow-Methods: GET, POST, PUT, PATCH, DELETE, OPTIONS');
            header('Access-Control-Allow-Headers: Content-Type, Authorization, X-Api-Key');
        }

        $json = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        echo $json === false ? '{"ok":false,"message":"Error codificando respuesta JSON."}' : $json;
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function ok(array $data = [], int $status = 200, string $corsOrigin = '*'): void
    {
        self::send($status, ['ok' => true] + $data, $corsOrigin);
    }

    /**
     * @param array<string, string> $errors
     */
    public static function error(int $status, string $message, array $errors = [], string $corsOrigin = '*'): void
    {
        $payload = ['ok' => false, 'message' => $message];
        if ($errors !== []) {
            $payload['errors'] = $errors;
        }
        self::send($status, $payload, $corsOrigin);
    }
}
