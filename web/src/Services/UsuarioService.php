<?php

declare(strict_types=1);

namespace App\Services;

use App\DTO\AuthUser;
use App\Enums\Rol;
use App\Http\HttpException;
use App\Http\InputValidator;
use App\Http\Row;
use App\Http\ValidationException;
use App\Repositories\EmpresaRepository;
use App\Repositories\UsuarioRepository;

final class UsuarioService
{
    public function __construct(
        private readonly UsuarioRepository $usuarios,
        private readonly EmpresaRepository $empresas,
    ) {}

    /**
     * @return list<array<string, mixed>>
     */
    public function listManaged(AuthUser $actor, ?int $filterEmpresaId): array
    {
        $targetRol = $this->targetRolFor($actor);
        if ($actor->rol !== Rol::Root && $filterEmpresaId !== null && $filterEmpresaId !== $actor->empresaId) {
            throw new HttpException(403, 'Acceso denegado a usuarios de otra empresa.');
        }
        $empresaId = $actor->rol === Rol::Root ? $filterEmpresaId : $actor->empresaId;
        return $this->usuarios->listByRolAndEmpresa($targetRol, $empresaId);
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function createManaged(AuthUser $actor, array $input): array
    {
        $targetRol = $this->targetRolFor($actor);
        $errors = [];

        $empresaId = $actor->rol === Rol::Root
            ? InputValidator::requiredInt($input, 'empresa_id', $errors, 1)
            : ($actor->empresaId ?? 0);

        $nombreCompleto = InputValidator::requiredString($input, 'nombre_completo', $errors, 140);
        $username = InputValidator::requiredString($input, 'username', $errors, 60);
        $email = InputValidator::optionalString($input, 'email', $errors, 150);
        $password = InputValidator::requiredString($input, 'password', $errors, 255);
        $activo = InputValidator::boolValue($input, 'activo', true);

        if ($email !== null && filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            $errors['email'] = 'Correo inválido.';
        }
        if ($password !== '' && mb_strlen($password) < 6) {
            $errors['password'] = 'Mínimo 6 caracteres.';
        }
        if ($errors !== []) {
            throw new ValidationException($errors);
        }

        if ($actor->rol === Rol::Root && $this->empresas->findById($empresaId) === null) {
            throw new ValidationException(['empresa_id' => 'La empresa indicada no existe.']);
        }
        if ($this->usuarios->findByUsername($username) !== null) {
            throw new ValidationException(['username' => 'El nombre de usuario ya está en uso.']);
        }

        $hash = password_hash($password, PASSWORD_BCRYPT);
        $id = $this->usuarios->create($empresaId, $nombreCompleto, $username, $email, $hash, $targetRol, $activo);
        $created = $this->usuarios->findById($id);
        if ($created === null) {
            throw new HttpException(500, 'No se pudo recuperar el usuario creado.');
        }
        return $created;
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function updateManaged(AuthUser $actor, int $id, array $input): array
    {
        $targetRol = $this->targetRolFor($actor);
        $current = $this->usuarios->findById($id);
        if ($current === null) {
            throw new HttpException(404, 'Usuario no encontrado.');
        }

        if (Row::str($current, 'rol') !== $targetRol->value) {
            throw new HttpException(403, 'No tienes permiso para modificar este rol.');
        }
        if ($actor->rol !== Rol::Root && Row::int($current, 'empresa_id') !== $actor->empresaId) {
            throw new HttpException(403, 'Acceso denegado a usuarios de otra empresa.');
        }

        $errors = [];
        $nombreCompleto = array_key_exists('nombre_completo', $input)
            ? InputValidator::requiredString($input, 'nombre_completo', $errors, 140)
            : Row::str($current, 'nombre_completo');

        $email = array_key_exists('email', $input)
            ? InputValidator::optionalString($input, 'email', $errors, 150)
            : Row::nullableStr($current, 'email');

        $password = InputValidator::optionalString($input, 'password', $errors, 255);
        $activo = array_key_exists('activo', $input)
            ? InputValidator::boolValue($input, 'activo', true)
            : (Row::int($current, 'activo') === 1);

        if ($email !== null && filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            $errors['email'] = 'Correo inválido.';
        }
        if ($password !== null && mb_strlen($password) < 6) {
            $errors['password'] = 'Mínimo 6 caracteres.';
        }
        if ($errors !== []) {
            throw new ValidationException($errors);
        }

        $passwordHash = $password !== null ? password_hash($password, PASSWORD_BCRYPT) : null;
        $this->usuarios->update($id, $nombreCompleto, $email, $passwordHash, $activo);

        $updated = $this->usuarios->findById($id);
        if ($updated === null) {
            throw new HttpException(404, 'Usuario no encontrado.');
        }
        return $updated;
    }

    private function targetRolFor(AuthUser $actor): Rol
    {
        return match ($actor->rol) {
            Rol::Root => Rol::Administrador,
            Rol::Administrador => Rol::Empleado,
            Rol::Empleado => throw new HttpException(403, 'Sin permiso para gestionar usuarios.'),
        };
    }
}
