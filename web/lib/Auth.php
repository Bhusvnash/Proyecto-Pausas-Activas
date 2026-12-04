<?php

declare(strict_types=1);

final class Auth
{
    public const ROL_ADMIN = 'admin';
    public const ROL_USUARIO = 'usuario';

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

    public static function rolActual(): string
    {
        self::iniciarSesion();
        $rol = (string) ($_SESSION['pausas_admin_rol'] ?? '');
        if ($rol === self::ROL_ADMIN || $rol === self::ROL_USUARIO) {
            return $rol;
        }

        // Compatibilidad con sesiones previas al sistema de roles
        return self::estaAutenticado() ? self::ROL_ADMIN : '';
    }

    public static function esAdmin(): bool
    {
        return self::estaAutenticado() && self::rolActual() === self::ROL_ADMIN;
    }

    public static function requerirWeb(): void
    {
        if (!self::estaAutenticado()) {
            header('Location: login.php');
            exit;
        }
    }

    public static function requerirAdminWeb(): void
    {
        self::requerirWeb();
        if (!self::esAdmin()) {
            http_response_code(403);
            header('Content-Type: text/plain; charset=utf-8');
            echo 'Acceso restringido: esta sección es solo para administradores.';
            exit;
        }
    }

    /**
     * Verifica credenciales y retorna ['usuario' => string, 'rol' => 'admin'|'usuario'] o null.
     *
     * @return ?array{usuario: string, rol: string}
     */
    public static function verificarUsuario(string $usuario, string $clave, array $config): ?array
    {
        if (self::coincideCuenta(
            $usuario,
            $clave,
            (string) ($config['admin_user'] ?? ''),
            (string) ($config['admin_pass'] ?? ''),
            (string) ($config['admin_pass_hash'] ?? '')
        )) {
            return ['usuario' => $usuario, 'rol' => self::ROL_ADMIN];
        }

        $userName = (string) ($config['usuario_user'] ?? '');
        if ($userName !== '' && self::coincideCuenta(
            $usuario,
            $clave,
            $userName,
            (string) ($config['usuario_pass'] ?? ''),
            (string) ($config['usuario_pass_hash'] ?? '')
        )) {
            return ['usuario' => $usuario, 'rol' => self::ROL_USUARIO];
        }

        return null;
    }

    public static function verificarCredenciales(string $usuario, string $clave, array $config): bool
    {
        return self::verificarUsuario($usuario, $clave, $config) !== null;
    }

    private static function coincideCuenta(
        string $usuario,
        string $clave,
        string $esperadoUser,
        string $esperadoPass,
        string $esperadoHash
    ): bool {
        if ($esperadoUser === '' || !hash_equals($esperadoUser, $usuario)) {
            return false;
        }

        if ($esperadoHash !== '') {
            return password_verify($clave, $esperadoHash);
        }

        return $esperadoPass !== '' && hash_equals($esperadoPass, $clave);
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
