<?php

declare(strict_types=1);

$envFile = dirname(__DIR__) . DIRECTORY_SEPARATOR . '.env';
if (is_file($envFile)) {
    $lines = file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    if ($lines !== false) {
        foreach ($lines as $line) {
            $trimmed = trim($line);
            if ($trimmed === '' || str_starts_with($trimmed, '#') || !str_contains($trimmed, '=')) {
                continue;
            }
            [$key, $val] = explode('=', $trimmed, 2);
            $key = trim($key);
            $val = trim($val);
            if ($key !== '' && getenv($key) === false) {
                putenv("{$key}={$val}");
                $_ENV[$key] = $val;
            }
        }
    }
}

$env = static function (string $key, string $default): string {
    $value = getenv($key);
    return $value === false ? $default : $value;
};

return [
    'app_env' => $env('APP_ENV', 'local'),
    'cors_origin' => $env('CORS_ORIGIN', '*'),
    'db' => [
        'host' => $env('DB_HOST', '127.0.0.1'),
        'port' => (int) $env('DB_PORT', '3306'),
        'name' => $env('DB_NAME', 'pausas_activas_sst'),
        'user' => $env('DB_USER', 'root'),
        'pass' => $env('DB_PASS', ''),
        'ssl_mode' => $env('DB_SSL_MODE', 'Preferred'),
    ],
    'session_ttl_hours' => max(1, (int) $env('SESSION_TTL_HOURS', '24')),
    'upload_dir' => dirname(__DIR__) . DIRECTORY_SEPARATOR . $env('UPLOAD_DIR', 'storage/uploads'),
    'executable_path' => dirname(__DIR__) . DIRECTORY_SEPARATOR . $env('EXECUTABLE_PATH', '../release/PausasActivas.exe'),
];
