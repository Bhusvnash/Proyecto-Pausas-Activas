<?php

declare(strict_types=1);

namespace App\Services;

use App\DTO\AuthUser;
use App\Enums\Rol;
use App\Http\HttpException;
use App\Http\InputValidator;
use App\Http\Request;
use App\Http\Row;
use App\Http\ValidationException;
use App\Repositories\SesionRepository;
use App\Repositories\UsuarioRepository;
use DateTimeImmutable;

final class AuthService
{
    public function __construct(
        private readonly UsuarioRepository $usuarios,
        private readonly SesionRepository $sesiones,
        private readonly int $sessionTtlHours = 24,
    ) {}

    /**
     * @param array<string, mixed> $input
     * @return array{token: string, expira_en: string, usuario: array<string, mixed>}
     */
    public function login(array $input): array
    {
        $errors = [];
        $username = InputValidator::requiredString($input, 'username', $errors, 60);
        $password = InputValidator::requiredString($input, 'password', $errors, 255);
        if ($errors !== []) {
            throw new ValidationException($errors);
        }

        $row = $this->usuarios->findByUsername($username);
        if (
            $row === null
            || Row::int($row, 'activo') !== 1
            || !password_verify($password, Row::str($row, 'password_hash'))
        ) {
            throw new HttpException(401, 'Credenciales inválidas o usuario inactivo.');
        }

        $plainToken = bin2hex(random_bytes(32));
        $tokenHash = hash('sha256', $plainToken);
        $expiraEn = (new DateTimeImmutable("+{$this->sessionTtlHours} hours"))->format('Y-m-d H:i:s');

        $userId = Row::int($row, 'id');
        $this->sesiones->create($userId, $tokenHash, $expiraEn);
        $this->usuarios->updateLastLogin($userId);

        $authUser = $this->hydrateAuthUser($row);

        return [
            'token' => $plainToken,
            'expira_en' => $expiraEn,
            'usuario' => $authUser->toArray(),
        ];
    }

    public function logout(Request $request): void
    {
        $token = $request->bearerToken();
        if ($token !== null) {
            $this->sesiones->deleteByTokenHash(hash('sha256', $token));
        }
    }

    public function authenticate(Request $request, Rol ...$allowedRoles): AuthUser
    {
        $token = $request->bearerToken();
        if ($token === null) {
            throw new HttpException(401, 'Token de sesión requerido.');
        }

        $row = $this->sesiones->findActiveUserByTokenHash(hash('sha256', $token));
        if ($row === null) {
            throw new HttpException(401, 'Sesión inválida o expirada.');
        }

        $user = $this->hydrateAuthUser($row);
        if ($allowedRoles !== [] && !in_array($user->rol, $allowedRoles, true)) {
            throw new HttpException(403, 'No tienes permisos para realizar esta acción.');
        }

        return $user;
    }

    public function resolveEmpresaId(AuthUser $user, ?int $requestedEmpresaId): int
    {
        if ($user->rol === Rol::Root) {
            if ($requestedEmpresaId === null || $requestedEmpresaId <= 0) {
                throw new ValidationException(['empresa_id' => 'El rol root debe indicar empresa_id.']);
            }
            return $requestedEmpresaId;
        }

        if ($user->empresaId === null) {
            throw new HttpException(403, 'Usuario sin empresa asignada.');
        }

        if ($requestedEmpresaId !== null && $requestedEmpresaId !== $user->empresaId) {
            throw new HttpException(403, 'Acceso denegado a recursos de otra empresa.');
        }

        return $user->empresaId;
    }

    /**
     * @param array<string, mixed> $row
     */
    private function hydrateAuthUser(array $row): AuthUser
    {
        $rol = Rol::from(Row::str($row, 'rol'));
        $empresaId = Row::nullableInt($row, 'empresa_id');

        return new AuthUser(
            id: Row::int($row, 'id'),
            empresaId: $empresaId,
            rol: $rol,
            nombreCompleto: Row::str($row, 'nombre_completo'),
            username: Row::str($row, 'username'),
            empresaNombre: Row::nullableStr($row, 'empresa_nombre'),
        );
    }
}
