<?php

declare(strict_types=1);

final class Auth
{
    public static function iniciarSesion(): void
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            session_start();
        }
    }

    public static function estaAutenticado(): bool
    {
        self::iniciarSesion();
        return !empty($_SESSION['pausas_admin_autenticado']);
    }

    public static function requerirWeb(): void
    {
        if (!self::estaAutenticado()) {
            header('Location: login.php');
            exit;
        }
    }

    public static function verificarCredenciales(string $usuario, string $clave, array $config): bool
    {
        if (!hash_equals((string) ($config['admin_user'] ?? ''), $usuario)) {
            return false;
        }

        $hash = (string) ($config['admin_pass_hash'] ?? '');
        if ($hash !== '') {
            return password_verify($clave, $hash);
        }

        return hash_equals((string) ($config['admin_pass'] ?? ''), $clave);
    }

    public static function csrfToken(): string
    {
        self::iniciarSesion();
        if (empty($_SESSION['csrf_token'])) {
            $_SESSION['csrf_token'] = bin2hex(random_bytes(24));
        }

        return (string) $_SESSION['csrf_token'];
    }

    public static function validarCsrf(?string $token): bool
    {
        self::iniciarSesion();
        $esperado = (string) ($_SESSION['csrf_token'] ?? '');
        return $esperado !== '' && is_string($token) && hash_equals($esperado, $token);
    }

    public static function extraerApiKey(): string
    {
        $headers = function_exists('getallheaders') ? getallheaders() : [];
        foreach ($headers as $nombre => $valor) {
            $clave = strtolower((string) $nombre);
            if ($clave === 'x-api-key') {
                return trim((string) $valor);
            }
            if ($clave === 'authorization' && stripos((string) $valor, 'Bearer ') === 0) {
                return trim(substr((string) $valor, 7));
            }
        }

        if (!empty($_SERVER['HTTP_X_API_KEY'])) {
            return trim((string) $_SERVER['HTTP_X_API_KEY']);
        }

        if (!empty($_SERVER['HTTP_AUTHORIZATION']) && stripos((string) $_SERVER['HTTP_AUTHORIZATION'], 'Bearer ') === 0) {
            return trim(substr((string) $_SERVER['HTTP_AUTHORIZATION'], 7));
        }

        return '';
    }

    public static function requerirApiKey(array $config): void
    {
        $esperada = (string) ($config['api_key'] ?? '');
        $recibida = self::extraerApiKey();

        if ($esperada === '' || $recibida === '' || !hash_equals($esperada, $recibida)) {
            http_response_code(401);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode([
                'ok' => false,
                'error' => 'API Key inválida o ausente.',
            ], JSON_UNESCAPED_UNICODE);
            exit;
        }
    }
}
