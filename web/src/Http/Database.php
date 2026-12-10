<?php

declare(strict_types=1);

namespace App\Http;

use PDO;
use PDOException;

final class Database
{
    /**
     * @param array{host: string, port: int, name: string, user: string, pass: string, ssl_mode?: string} $config
     */
    public static function connect(array $config): PDO
    {
        $dsn = sprintf(
            'mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4',
            $config['host'],
            $config['port'],
            $config['name']
        );

        $baseOptions = [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ];

        $sslMode = strtolower(trim($config['ssl_mode'] ?? 'preferred'));

        if ($sslMode === 'preferred' || $sslMode === 'required') {
            $sslOptions = $baseOptions;
            if (defined('PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT')) {
                $sslOptions[PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT] = false;
            }
            try {
                return new PDO($dsn, $config['user'], $config['pass'], $sslOptions);
            } catch (PDOException $e) {
                if ($sslMode === 'required') {
                    throw $e;
                }
                // SslMode=Preferred: si el servidor no negocia TLS, continuar por conexión estándar
            }
        }

        return new PDO($dsn, $config['user'], $config['pass'], $baseOptions);
    }
}
