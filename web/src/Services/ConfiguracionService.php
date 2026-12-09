<?php

declare(strict_types=1);

namespace App\Services;

use App\DTO\AuthUser;
use App\Http\HttpException;
use App\Http\InputValidator;
use App\Http\Row;
use App\Http\ValidationException;
use App\Repositories\ConfiguracionRepository;
use App\Repositories\DispositivoRepository;

final class ConfiguracionService
{
    private const VALID_DAYS = [
        'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday',
    ];

    public function __construct(
        private readonly ConfiguracionRepository $configuraciones,
        private readonly DispositivoRepository $dispositivos,
    ) {}

    /**
     * @return array<string, mixed>|null
     */
    public function get(int $empresaId, ?int $dispositivoId): ?array
    {
        if ($dispositivoId !== null) {
            $device = $this->dispositivos->findById($dispositivoId);
            if ($device === null || Row::int($device, 'empresa_id') !== $empresaId) {
                throw new HttpException(404, 'Dispositivo no encontrado en la empresa.');
            }
        }

        return $this->configuraciones->findByScope($empresaId, $dispositivoId);
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function save(AuthUser $actor, int $empresaId, array $input): array
    {
        $errors = [];

        $dispositivoId = InputValidator::optionalInt($input, 'dispositivo_id', $errors, 1);
        if ($dispositivoId !== null) {
            $device = $this->dispositivos->findById($dispositivoId);
            if ($device === null || Row::int($device, 'empresa_id') !== $empresaId) {
                $errors['dispositivo_id'] = 'El dispositivo no pertenece a la empresa.';
            }
        }

        $horas = $this->validateHoras($input['horas_pausa'] ?? null, $errors);
        $dias = $this->validateDias($input['dias_laborables'] ?? null, $errors);
        $duracion = InputValidator::requiredInt($input, 'duracion_segundos', $errors, 5, 3600);
        $posponerMinutos = InputValidator::requiredInt($input, 'posponer_minutos', $errors, 1, 60);
        $maxPosposiciones = InputValidator::requiredInt($input, 'max_posposiciones', $errors, 0, 10);
        // RF-API-10: max_saltos_dia es obligatorio, sin valor por defecto (TINYINT UNSIGNED = 0..255)
        $maxSaltosDia = InputValidator::requiredInt($input, 'max_saltos_dia', $errors, 0, 255);
        $bloqueo = InputValidator::boolValue($input, 'bloqueo_pantalla_completa', true);
        $aplicarATodos = InputValidator::boolValue($input, 'aplicar_a_todos', false);

        if ($errors !== []) {
            throw new ValidationException($errors);
        }

        $this->configuraciones->upsert(
            empresaId: $empresaId,
            dispositivoId: $dispositivoId,
            horasPausa: $horas,
            diasLaborables: $dias,
            duracionSegundos: $duracion,
            posponerMinutos: $posponerMinutos,
            maxPosposiciones: $maxPosposiciones,
            maxSaltosDia: $maxSaltosDia,
            bloqueoPantallaCompleta: $bloqueo,
            usuarioId: $actor->id,
        );

        if ($dispositivoId === null && $aplicarATodos) {
            $this->configuraciones->deleteDeviceExceptions($empresaId);
        }

        $saved = $this->configuraciones->findByScope($empresaId, $dispositivoId);
        if ($saved === null) {
            throw new HttpException(500, 'Error guardando la configuración.');
        }
        return $saved;
    }

    /**
     * @param array<string, string> $errors
     * @return list<string>
     */
    private function validateHoras(mixed $raw, array &$errors): array
    {
        if (!is_array($raw) || $raw === []) {
            $errors['horas_pausa'] = 'Debe indicar al menos una hora en formato HH:mm.';
            return [];
        }

        $valid = [];
        foreach ($raw as $item) {
            if (!is_string($item) || preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $item) !== 1) {
                $errors['horas_pausa'] = 'Todas las horas deben tener formato HH:mm.';
                return [];
            }
            $valid[] = $item;
        }
        return array_values(array_unique($valid));
    }

    /**
     * @param array<string, string> $errors
     * @return list<string>
     */
    private function validateDias(mixed $raw, array &$errors): array
    {
        if (!is_array($raw) || $raw === []) {
            $errors['dias_laborables'] = 'Debe indicar al menos un día laborable (Monday..Sunday).';
            return [];
        }

        $valid = [];
        foreach ($raw as $item) {
            if (!is_string($item) || !in_array($item, self::VALID_DAYS, true)) {
                $errors['dias_laborables'] = 'Los días deben estar entre Monday y Sunday.';
                return [];
            }
            $valid[] = $item;
        }
        return array_values(array_unique($valid));
    }
}
