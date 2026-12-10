<?php

declare(strict_types=1);

namespace App\Http;

final class Request
{
    /**
     * @param array<string, string> $headers
     * @param array<string, mixed> $query
     * @param array<string, mixed> $body
     * @param array<string, array<string, mixed>> $files
     */
    public function __construct(
        public readonly string $method,
        public readonly string $path,
        public readonly array $headers,
        public readonly array $query,
        public readonly array $body,
        public readonly array $files = [],
    ) {}

    public static function fromGlobals(): self
    {
        $rawMethod = $_SERVER['REQUEST_METHOD'] ?? 'GET';
        $method = strtoupper(is_string($rawMethod) ? $rawMethod : 'GET');
        $rawUri = $_SERVER['REQUEST_URI'] ?? '/';
        $uri = is_string($rawUri) ? $rawUri : '/';
        $path = parse_url($uri, PHP_URL_PATH);
        $normalizedPath = is_string($path) ? '/' . trim($path, '/') : '/';
        if ($normalizedPath !== '/') {
            $normalizedPath = rtrim($normalizedPath, '/');
        }

        $headers = [];
        foreach ($_SERVER as $key => $value) {
            if (!is_string($value)) {
                continue;
            }
            if (str_starts_with($key, 'HTTP_')) {
                $name = strtolower(str_replace('_', '-', substr($key, 5)));
                $headers[$name] = $value;
            } elseif (in_array($key, ['CONTENT_TYPE', 'CONTENT_LENGTH'], true)) {
                $name = strtolower(str_replace('_', '-', $key));
                $headers[$name] = $value;
            }
        }

        $raw = file_get_contents('php://input');
        $body = [];
        if (is_string($raw) && trim($raw) !== '') {
            $contentType = strtolower($headers['content-type'] ?? '');
            if ($contentType === '' || str_contains($contentType, 'application/json')) {
                $body = self::parseJsonBody($raw);
            }
        } elseif ($_POST !== []) {
            /** @var array<string, mixed> $post */
            $post = $_POST;
            $body = $post;
        }

        /** @var array<string, mixed> $query */
        $query = $_GET;

        /** @var array<string, array<string, mixed>> $files */
        $files = $_FILES;

        return new self($method, $normalizedPath, $headers, $query, $body, $files);
    }

    /**
     * @return array<string, mixed>
     */
    public static function parseJsonBody(string $raw): array
    {
        if (trim($raw) === '') {
            return [];
        }

        $decoded = json_decode($raw, true);
        if (json_last_error() !== JSON_ERROR_NONE || !is_array($decoded)) {
            throw new HttpException(400, 'JSON inválido en el cuerpo de la petición.');
        }

        /** @var array<string, mixed> $decoded */
        return $decoded;
    }

    public function header(string $name): ?string
    {
        return $this->headers[strtolower($name)] ?? null;
    }

    public function bearerToken(): ?string
    {
        $auth = $this->header('authorization');
        if ($auth === null || !preg_match('/^Bearer\s+(.+)$/i', $auth, $matches)) {
            return null;
        }
        $token = trim($matches[1]);
        return $token !== '' ? $token : null;
    }
}
