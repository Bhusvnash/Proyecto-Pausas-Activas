<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\EstadoToken;
use App\Http\HttpException;
use App\Http\InputValidator;
use App\Http\Row;
use App\Http\ValidationException;
use App\Repositories\ApiKeyRepository;
use App\Repositories\EmpresaRepository;
use DateTimeImmutable;

final class ApiKeyService
{
    public function __construct(
        private readonly ApiKeyRepository $apiKeys,
        private readonly EmpresaRepository $empresas,
    ) {}

    /**
     * @return list<array<string, mixed>>
     */
    public function list(?int $empresaId): array
    {
        return $this->apiKeys->list($empresaId);
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function create(array $input): array
    {
        $errors = [];
        $empresaId = InputValidator::requiredInt($input, 'empresa_id', $errors, 1);
        $etiqueta = InputValidator::optionalString($input, 'etiqueta', $errors, 100) ?? 'Token principal';
        $maxDispositivos = array_key_exists('max_dispositivos', $input) && $input['max_dispositivos'] !== null
            ? InputValidator::requiredInt($input, 'max_dispositivos', $errors, 1, 100000)
            : 10;
        $expiraEn = $this->validateOptionalDatetime($input, 'expira_en', $errors);

        if ($errors !== []) {
            throw new ValidationException($errors);
        }

        if ($this->empresas->findById($empresaId) === null) {
            throw new ValidationException(['empresa_id' => 'La empresa indicada no existe.']);
        }

        $tokenKey = 'tok_' . bin2hex(random_bytes(24));
        $id = $this->apiKeys->create($empresaId, $tokenKey, $etiqueta, $maxDispositivos, $expiraEn);

        return $this->findOrFail($id);
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function update(int $id, array $input): array
    {
        $current = $this->findOrFail($id);

        $errors = [];
        $etiqueta = array_key_exists('etiqueta', $input)
            ? InputValidator::requiredString($input, 'etiqueta', $errors, 100)
            : Row::str($current, 'etiqueta');

        $maxDispositivos = array_key_exists('max_dispositivos', $input)
            ? InputValidator::requiredInt($input, 'max_dispositivos', $errors, 1, 100000)
            : Row::int($current, 'max_dispositivos', 10);

        $registrados = Row::int($current, 'dispositivos_registrados', 0);
        if (!isset($errors['max_dispositivos']) && $maxDispositivos < $registrados) {
            $errors['max_dispositivos'] = "El cupo no puede ser menor a los dispositivos ya registrados ({$registrados}).";
        }

        $estadoRaw = array_key_exists('estado', $input)
            ? InputValidator::requiredString($input, 'estado', $errors, 20)
            : Row::str($current, 'estado');

        $estado = EstadoToken::tryFrom($estadoRaw);
        if ($estado === null) {
            $errors['estado'] = 'Estado inválido (activo, suspendido o revocado).';
        }

        $expiraEn = array_key_exists('expira_en', $input)
            ? $this->validateOptionalDatetime($input, 'expira_en', $errors)
            : Row::nullableStr($current, 'expira_en');

        if ($errors !== [] || $estado === null) {
            throw new ValidationException($errors);
        }

        $this->apiKeys->update($id, $etiqueta, $maxDispositivos, $estado, $expiraEn);
        return $this->findOrFail($id);
    }

    /**
     * @return array<string, mixed>
     */
    private function findOrFail(int $id): array
    {
        $row = $this->apiKeys->findById($id);
        if ($row === null) {
            throw new HttpException(404, 'Token no encontrado.');
        }
        return $row;
    }

    /**
     * @param array<string, mixed> $input
     * @param array<string, string> $errors
     */
    private function validateOptionalDatetime(array $input, string $field, array &$errors): ?string
    {
        $raw = InputValidator::optionalString($input, $field, $errors, 40);
        if ($raw === null) {
            return null;
        }
        $dt = DateTimeImmutable::createFromFormat('Y-m-d H:i:s', $raw)
            ?: DateTimeImmutable::createFromFormat('Y-m-d\TH:i', $raw)
            ?: DateTimeImmutable::createFromFormat('Y-m-d', $raw);
        if ($dt === false) {
            $errors[$field] = 'Formato de fecha inválido (use YYYY-MM-DD HH:MM:SS).';
            return null;
        }
        return $dt->format('Y-m-d H:i:s');
    }
}
