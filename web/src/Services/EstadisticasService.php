<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\OrigenPausa;
use App\Enums\ResultadoPausa;
use App\Http\InputValidator;
use App\Http\Row;
use App\Http\ValidationException;
use App\Repositories\EventoPausaRepository;
use DateTimeImmutable;

final class EstadisticasService
{
    public function __construct(
        private readonly EventoPausaRepository $eventos,
        private readonly DispositivoService $dispositivos,
    ) {}

    /**
     * @param array<string, mixed> $input
     */
    public function ingestEvents(?string $apiKeyHeader, array $input): int
    {
        $device = $this->dispositivos->authenticateDevice($apiKeyHeader, $input);

        $rawEvents = $input['eventos'] ?? [$input];
        if (!is_array($rawEvents) || $rawEvents === []) {
            throw new ValidationException(['eventos' => 'Debe enviar al menos un evento de pausa.']);
        }

        $validated = [];
        foreach ($rawEvents as $idx => $item) {
            if (!is_array($item)) {
                throw new ValidationException(["eventos.{$idx}" => 'Formato de evento inválido.']);
            }
            /** @var array<string, mixed> $item */
            $validated[] = $this->validateEvent($item, (string) $idx);
        }

        return $this->eventos->insertBatchIgnore(
            empresaId: Row::int($device, 'empresa_id'),
            dispositivoId: Row::int($device, 'id'),
            nombreEquipo: Row::str($device, 'nombre_equipo'),
            events: $validated,
        );
    }

    /**
     * @param array<string, mixed> $query
     * @return array<string, mixed>
     */
    public function getDashboard(int $empresaId, array $query): array
    {
        $errors = [];
        $desde = $this->optionalDate($query, 'desde', $errors);
        $hasta = $this->optionalDate($query, 'hasta', $errors);
        $dispositivoId = InputValidator::optionalInt($query, 'dispositivo_id', $errors, 1);

        $origen = InputValidator::optionalString($query, 'origen', $errors, 20);
        if ($origen !== null && OrigenPausa::tryFrom($origen) === null) {
            $errors['origen'] = 'Origen inválido (programada o forzada).';
        }

        $resultado = InputValidator::optionalString($query, 'resultado', $errors, 20);
        if ($resultado !== null && ResultadoPausa::tryFrom($resultado) === null) {
            $errors['resultado'] = 'Resultado inválido (cumplida, saltada o perdida).';
        }

        if ($errors !== []) {
            throw new ValidationException($errors);
        }

        $filters = [
            'desde' => $desde,
            'hasta' => $hasta,
            'dispositivo_id' => $dispositivoId,
            'origen' => $origen,
            'resultado' => $resultado,
        ];

        return [
            'cumplimiento' => $this->eventos->getPausasSummary($empresaId, $filters),
            'equipos_agotan_saltos' => $this->eventos->getEquiposAgotanSaltos($empresaId, $filters),
            'tendencia_cumplimiento' => $this->eventos->getTendenciaCumplimiento($empresaId, $filters),
            'mapa_calor_dia_hora' => $this->eventos->getMapaCalorDiaHora($empresaId, $filters),
            'ranking_equipos' => $this->eventos->getRankingEquipos($empresaId, $filters),
            'estado_equipos' => $this->eventos->getEstadoEquipos($empresaId),
            'mensajes' => $this->eventos->getMensajesIndicadores($empresaId, $desde, $hasta),
        ];
    }

    /**
     * @param array<string, mixed> $item
     * @return array<string, mixed>
     */
    private function validateEvent(array $item, string $prefix): array
    {
        $errors = [];
        $uuid = InputValidator::requiredString($item, 'evento_uuid', $errors, 36);
        if ($uuid !== '' && preg_match('/^[0-9a-fA-F-]{36}$/', $uuid) !== 1) {
            $errors['evento_uuid'] = 'UUID inválido.';
        }

        $origen = InputValidator::requiredString($item, 'origen', $errors, 20);
        if ($origen !== '' && OrigenPausa::tryFrom($origen) === null) {
            $errors['origen'] = 'Debe ser programada o forzada.';
        }

        $resultado = InputValidator::requiredString($item, 'resultado', $errors, 20);
        if ($resultado !== '' && ResultadoPausa::tryFrom($resultado) === null) {
            $errors['resultado'] = 'Debe ser cumplida, saltada o perdida.';
        }

        $horaProgramada = $this->requiredDatetime($item, 'hora_programada', $errors);
        $mostradaEn = $this->optionalDatetime($item, 'mostrada_en', $errors);
        $finalizadaEn = $this->optionalDatetime($item, 'finalizada_en', $errors);

        $posposiciones = InputValidator::requiredInt($item, 'posposiciones_usadas', $errors, 0, 255);
        $saltosRestantes = InputValidator::optionalInt($item, 'saltos_restantes_dia', $errors, 0, 255);
        $duracion = InputValidator::requiredInt($item, 'duracion_configurada_segundos', $errors, 1, 86400);
        $versionConfig = InputValidator::requiredInt($item, 'version_config', $errors, 1);
        $sinConexion = InputValidator::boolValue($item, 'sin_conexion', false) ? 1 : 0;

        if ($errors !== []) {
            $prefixed = [];
            foreach ($errors as $k => $v) {
                $prefixed["eventos.{$prefix}.{$k}"] = $v;
            }
            throw new ValidationException($prefixed);
        }

        return [
            'evento_uuid' => $uuid,
            'origen' => $origen,
            'resultado' => $resultado,
            'hora_programada' => $horaProgramada,
            'mostrada_en' => $mostradaEn,
            'finalizada_en' => $finalizadaEn,
            'posposiciones_usadas' => $posposiciones,
            'saltos_restantes_dia' => $saltosRestantes,
            'duracion_configurada_segundos' => $duracion,
            'version_config' => $versionConfig,
            'sin_conexion' => $sinConexion,
        ];
    }

    /**
     * @param array<string, mixed> $data
     * @param array<string, string> $errors
     */
    private function requiredDatetime(array $data, string $field, array &$errors): string
    {
        $raw = InputValidator::requiredString($data, $field, $errors, 40);
        if ($raw === '') {
            return '';
        }
        $dt = $this->parseDatetime($raw);
        if ($dt === null) {
            $errors[$field] = 'Formato de fecha/hora inválido.';
            return '';
        }
        return $dt->format('Y-m-d H:i:s');
    }

    /**
     * @param array<string, mixed> $data
     * @param array<string, string> $errors
     */
    private function optionalDatetime(array $data, string $field, array &$errors): ?string
    {
        $raw = InputValidator::optionalString($data, $field, $errors, 40);
        if ($raw === null) {
            return null;
        }
        $dt = $this->parseDatetime($raw);
        if ($dt === null) {
            $errors[$field] = 'Formato de fecha/hora inválido.';
            return null;
        }
        return $dt->format('Y-m-d H:i:s');
    }

    private function parseDatetime(string $raw): ?DateTimeImmutable
    {
        $dt = DateTimeImmutable::createFromFormat('Y-m-d H:i:s', $raw)
            ?: DateTimeImmutable::createFromFormat(DateTimeImmutable::ATOM, $raw)
            ?: DateTimeImmutable::createFromFormat('Y-m-d\TH:i:s.uP', $raw)
            ?: DateTimeImmutable::createFromFormat('Y-m-d\TH:i:s.u', $raw)
            ?: DateTimeImmutable::createFromFormat('Y-m-d\TH:i:s', $raw);
        if ($dt !== false) {
            return $dt;
        }
        try {
            return new DateTimeImmutable($raw);
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * @param array<string, mixed> $data
     * @param array<string, string> $errors
     */
    private function optionalDate(array $data, string $field, array &$errors): ?string
    {
        $raw = InputValidator::optionalString($data, $field, $errors, 20);
        if ($raw === null) {
            return null;
        }
        $dt = DateTimeImmutable::createFromFormat('Y-m-d', $raw);
        if ($dt === false) {
            $errors[$field] = 'Formato de fecha inválido (YYYY-MM-DD).';
            return null;
        }
        return $dt->format('Y-m-d');
    }
}
