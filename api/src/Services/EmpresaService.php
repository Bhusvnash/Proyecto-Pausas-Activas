<?php

declare(strict_types=1);

namespace App\Services;

use App\Http\HttpException;
use App\Http\InputValidator;
use App\Http\ValidationException;
use App\Repositories\EmpresaRepository;

final class EmpresaService
{
    public function __construct(private readonly EmpresaRepository $empresas) {}

    /**
     * @return list<array<string, mixed>>
     */
    public function listAll(): array
    {
        return $this->empresas->listAll();
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function create(array $input): array
    {
        $errors = [];
        $nombre = InputValidator::requiredString($input, 'nombre', $errors, 150);
        $nit = InputValidator::optionalString($input, 'nit', $errors, 40);
        $contactoNombre = InputValidator::optionalString($input, 'contacto_nombre', $errors, 120);
        $contactoEmail = InputValidator::optionalString($input, 'contacto_email', $errors, 150);
        if ($contactoEmail !== null && filter_var($contactoEmail, FILTER_VALIDATE_EMAIL) === false) {
            $errors['contacto_email'] = 'Correo inválido.';
        }
        if ($errors !== []) {
            throw new ValidationException($errors);
        }

        $id = $this->empresas->create($nombre, $nit, $contactoNombre, $contactoEmail, true);
        return $this->findOrFail($id);
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function update(int $id, array $input): array
    {
        $this->findOrFail($id);

        $errors = [];
        $nombre = InputValidator::requiredString($input, 'nombre', $errors, 150);
        $nit = InputValidator::optionalString($input, 'nit', $errors, 40);
        $contactoNombre = InputValidator::optionalString($input, 'contacto_nombre', $errors, 120);
        $contactoEmail = InputValidator::optionalString($input, 'contacto_email', $errors, 150);
        if ($contactoEmail !== null && filter_var($contactoEmail, FILTER_VALIDATE_EMAIL) === false) {
            $errors['contacto_email'] = 'Correo inválido.';
        }
        if ($errors !== []) {
            throw new ValidationException($errors);
        }

        $this->empresas->update($id, $nombre, $nit, $contactoNombre, $contactoEmail);
        return $this->findOrFail($id);
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function setServicio(int $id, array $input): array
    {
        $this->findOrFail($id);

        $errors = [];
        if (!array_key_exists('servicio_activo', $input)) {
            $errors['servicio_activo'] = 'Campo obligatorio.';
        }
        $activo = InputValidator::boolValue($input, 'servicio_activo', true);
        $motivo = InputValidator::optionalString($input, 'motivo_suspension', $errors, 255);
        if (!$activo && $motivo === null) {
            $errors['motivo_suspension'] = 'Indique el motivo de suspensión.';
        }
        if ($errors !== []) {
            throw new ValidationException($errors);
        }

        $this->empresas->setServicioEstado($id, $activo, $motivo);
        return $this->findOrFail($id);
    }

    /**
     * @return array<string, mixed>
     */
    public function findOrFail(int $id): array
    {
        $row = $this->empresas->findById($id);
        if ($row === null) {
            throw new HttpException(404, 'Empresa no encontrada.');
        }
        return $row;
    }
}
