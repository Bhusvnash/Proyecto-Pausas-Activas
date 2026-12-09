<?php

declare(strict_types=1);

namespace App\Services;

use App\DTO\AuthUser;
use App\Enums\EstadoToken;
use App\Http\HttpException;
use App\Http\InputValidator;
use App\Http\Row;
use App\Http\ValidationException;
use App\Repositories\ApiKeyRepository;
use App\Repositories\ConfiguracionRepository;
use App\Repositories\DispositivoRepository;
use App\Repositories\MensajeRepository;
use DateTimeImmutable;

final class DispositivoService
{
    public function __construct(
        private readonly ApiKeyRepository $apiKeys,
        private readonly DispositivoRepository $dispositivos,
        private readonly ConfiguracionRepository $configuraciones,
        private readonly MensajeRepository $mensajes,
    ) {}

    /**
     * @param array<string, mixed> $input
     * @return array{dispositivo: array<string, mixed>, configuracion: array<string, mixed>|null}
     */
    public function activate(?string $apiKeyHeader, array $input): array
    {
        $tokenKey = $this->requireApiKeyHeader($apiKeyHeader);

        $errors = [];
        $nombreEquipo = InputValidator::requiredString($input, 'nombre_equipo', $errors, 120);
        $huella = InputValidator::requiredString($input, 'huella_dispositivo', $errors, 128);
        $ipLocal = InputValidator::optionalString($input, 'ip_local', $errors, 45);
        if ($errors !== []) {
            throw new ValidationException($errors);
        }

        $this->dispositivos->beginTransaction();
        try {
            $tokenRow = $this->dispositivos->lockApiKeyForActivation($tokenKey);
            $this->assertTokenAndEmpresaOperative($tokenRow);
            /** @var array<string, mixed> $tokenRow */

            $apiKeyId = Row::int($tokenRow, 'id');
            $empresaId = Row::int($tokenRow, 'empresa_id');
            $existing = $this->dispositivos->findByTokenAndHuella($apiKeyId, $huella);

            if ($existing !== null) {
                $dispositivoId = Row::int($existing, 'id');
                $this->dispositivos->updateActivationInfo($dispositivoId, $nombreEquipo, $ipLocal);
            } else {
                $registrados = Row::int($tokenRow, 'dispositivos_registrados');
                $max = Row::int($tokenRow, 'max_dispositivos');
                if ($registrados >= $max) {
                    throw new HttpException(403, 'cupo agotado');
                }
                $dispositivoId = $this->dispositivos->create($empresaId, $apiKeyId, $nombreEquipo, $huella, $ipLocal);
            }

            $this->dispositivos->commit();
        } catch (\Throwable $e) {
            $this->dispositivos->rollBack();
            throw $e;
        }

        $dispositivo = $this->dispositivos->findById($dispositivoId);
        $config = $this->configuraciones->findEffectiveForDevice($empresaId, $dispositivoId);

        return [
            'dispositivo' => $dispositivo ?? ['id' => $dispositivoId],
            'configuracion' => $config,
        ];
    }

    /**
     * @param array<string, mixed> $input
     * @return array{configuracion: array<string, mixed>|null, mensajes: list<array<string, mixed>>, comando_pendiente: ?string}
     */
    public function heartbeat(?string $apiKeyHeader, array $input): array
    {
        $device = $this->authenticateDevice($apiKeyHeader, $input);

        $errors = [];
        $ipLocal = InputValidator::optionalString($input, 'ip_local', $errors, 45);
        $versionReportada = array_key_exists('version_config_reportada', $input)
            ? InputValidator::requiredInt($input, 'version_config_reportada', $errors, 0)
            : 0;
        $sesionDesbloqueada = InputValidator::boolValue($input, 'sesion_desbloqueada', true);
        if ($errors !== []) {
            throw new ValidationException($errors);
        }

        $dispositivoId = Row::int($device, 'id');
        $empresaId = Row::int($device, 'empresa_id');

        $this->dispositivos->updateHeartbeat($dispositivoId, $ipLocal, $versionReportada, $sesionDesbloqueada);

        $config = $this->configuraciones->findEffectiveForDevice($empresaId, $dispositivoId);
        $configToSend = ($config !== null && Row::int($config, 'version') !== $versionReportada) ? $config : null;

        $mensajes = $this->mensajes->findDueForDevice($dispositivoId);

        $comando = Row::nullableStr($device, 'comando_pendiente');
        if ($comando !== null) {
            $this->dispositivos->clearComandoPendiente($dispositivoId);
        }

        return [
            'configuracion' => $configToSend,
            'mensajes' => $mensajes,
            'comando_pendiente' => $comando,
        ];
    }

    /**
     * @param array<string, mixed> $input
     */
    public function reportDeliveryStatus(?string $apiKeyHeader, int $entregaId, array $input): void
    {
        $device = $this->authenticateDevice($apiKeyHeader, $input);

        $errors = [];
        $estado = InputValidator::requiredString($input, 'estado_entrega', $errors, 20);
        if (!in_array($estado, ['entregado', 'confirmado'], true)) {
            $errors['estado_entrega'] = 'Debe ser entregado o confirmado.';
        }
        if ($errors !== []) {
            throw new ValidationException($errors);
        }

        $delivery = $this->mensajes->findDeliveryForDevice($entregaId, Row::int($device, 'id'));
        if ($delivery === null) {
            throw new HttpException(404, 'Entrega no encontrada para este dispositivo.');
        }

        if ($estado === 'confirmado') {
            $this->mensajes->markConfirmed($entregaId);
        } else {
            $this->mensajes->markDelivered($entregaId);
        }
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function listByEmpresa(AuthUser $actor, int $empresaId): array
    {
        return $this->dispositivos->listByEmpresa($empresaId);
    }

    public function releaseDevice(int $empresaId, int $dispositivoId): void
    {
        $device = $this->dispositivos->findById($dispositivoId);
        if ($device === null || Row::int($device, 'empresa_id') !== $empresaId) {
            throw new HttpException(404, 'Dispositivo no encontrado en la empresa.');
        }
        $this->dispositivos->deleteById($dispositivoId);
    }

    /**
     * @param array<string, mixed> $input
     */
    public function forcePause(int $empresaId, array $input): int
    {
        $alcance = is_string($input['alcance'] ?? null) ? $input['alcance'] : 'todos';
        $ids = [];
        if ($alcance !== 'todos') {
            $rawIds = $input['dispositivo_ids'] ?? null;
            if (!is_array($rawIds) || $rawIds === []) {
                throw new ValidationException(['dispositivo_ids' => 'Seleccione al menos un dispositivo.']);
            }
            foreach ($rawIds as $rawId) {
                if (!is_int($rawId) && !(is_string($rawId) && ctype_digit($rawId))) {
                    throw new ValidationException(['dispositivo_ids' => 'Lista de dispositivos inválida.']);
                }
                $ids[] = (int) $rawId;
            }
        }

        return $this->dispositivos->queueComando($empresaId, $ids, 'pausa_forzada');
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function authenticateDevice(?string $apiKeyHeader, array $input): array
    {
        $tokenKey = $this->requireApiKeyHeader($apiKeyHeader);
        $tokenRow = $this->apiKeys->findByTokenKey($tokenKey);
        $this->assertTokenAndEmpresaOperative($tokenRow);
        /** @var array<string, mixed> $tokenRow */

        $errors = [];
        $huella = InputValidator::requiredString($input, 'huella_dispositivo', $errors, 128);
        if ($errors !== []) {
            throw new ValidationException($errors);
        }

        $device = $this->dispositivos->findByTokenAndHuella(Row::int($tokenRow, 'id'), $huella);
        if ($device === null || Row::int($device, 'activo') !== 1) {
            throw new HttpException(403, 'Servicio suspendido');
        }

        return $device;
    }

    private function requireApiKeyHeader(?string $apiKeyHeader): string
    {
        if ($apiKeyHeader === null || trim($apiKeyHeader) === '') {
            throw new HttpException(401, 'Encabezado X-Api-Key requerido.');
        }
        return trim($apiKeyHeader);
    }

    /**
     * @param array<string, mixed>|null $tokenRow
     */
    private function assertTokenAndEmpresaOperative(?array $tokenRow): void
    {
        if ($tokenRow === null) {
            throw new HttpException(403, 'Servicio suspendido');
        }
        if (Row::int($tokenRow, 'servicio_activo') !== 1) {
            throw new HttpException(403, 'Servicio suspendido');
        }
        if (Row::str($tokenRow, 'estado') !== EstadoToken::Activo->value) {
            throw new HttpException(403, 'Servicio suspendido');
        }
        $expiraEn = $tokenRow['expira_en'] ?? null;
        if (is_string($expiraEn) && $expiraEn !== '') {
            $expDt = new DateTimeImmutable($expiraEn);
            if ($expDt < new DateTimeImmutable('now')) {
                throw new HttpException(403, 'Servicio suspendido');
            }
        }
    }
}
