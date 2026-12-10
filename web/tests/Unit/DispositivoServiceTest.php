<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Http\HttpException;
use App\Repositories\ApiKeyRepository;
use App\Repositories\ConfiguracionRepository;
use App\Repositories\DispositivoRepository;
use App\Repositories\MensajeRepository;
use App\Services\DispositivoService;
use PHPUnit\Framework\TestCase;

final class DispositivoServiceTest extends TestCase
{
    public function testActivateRejectsWhenQuotaExhaustedWith403(): void
    {
        $dispRepo = $this->createMock(DispositivoRepository::class);
        $dispRepo->method('lockApiKeyForActivation')->willReturn([
            'id' => 1,
            'empresa_id' => 1,
            'estado' => 'activo',
            'expira_en' => null,
            'max_dispositivos' => 10,
            'dispositivos_registrados' => 10,
            'servicio_activo' => 1,
        ]);
        $dispRepo->method('findByTokenAndHuella')->willReturn(null);
        $dispRepo->expects($this->once())->method('rollBack');

        $service = new DispositivoService(
            $this->createMock(ApiKeyRepository::class),
            $dispRepo,
            $this->createMock(ConfiguracionRepository::class),
            $this->createMock(MensajeRepository::class),
        );

        try {
            $service->activate('tok_demo', [
                'nombre_equipo' => 'PC-11',
                'huella_dispositivo' => 'HW-11',
            ]);
            $this->fail('Debió rechazar por cupo agotado.');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->statusCode);
            $this->assertSame('cupo agotado', $e->getMessage());
        }
    }

    public function testHeartbeatRejectsSuspendedCompany(): void
    {
        $apiKeyRepo = $this->createMock(ApiKeyRepository::class);
        $apiKeyRepo->method('findByTokenKey')->willReturn([
            'id' => 1,
            'empresa_id' => 1,
            'estado' => 'activo',
            'expira_en' => null,
            'servicio_activo' => 0,
        ]);

        $service = new DispositivoService(
            $apiKeyRepo,
            $this->createMock(DispositivoRepository::class),
            $this->createMock(ConfiguracionRepository::class),
            $this->createMock(MensajeRepository::class),
        );

        try {
            $service->heartbeat('tok_demo', ['huella_dispositivo' => 'HW-01']);
            $this->fail('Debió rechazar servicio suspendido.');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->statusCode);
            $this->assertSame('Servicio suspendido', $e->getMessage());
        }
    }

    public function testActivateNewDeviceWithoutConfigReturnsNullConfig(): void
    {
        $dispRepo = $this->createMock(DispositivoRepository::class);
        $dispRepo->expects($this->once())->method('beginTransaction');
        $dispRepo->expects($this->once())->method('commit');
        $dispRepo->method('lockApiKeyForActivation')->willReturn([
            'id' => 1,
            'empresa_id' => 4,
            'estado' => 'activo',
            'expira_en' => null,
            'max_dispositivos' => 10,
            'dispositivos_registrados' => 2,
            'servicio_activo' => 1,
        ]);
        $dispRepo->method('findByTokenAndHuella')->with(1, 'HW-NEW')->willReturn(null);
        $dispRepo->expects($this->once())
            ->method('create')
            ->with(4, 1, 'PC-NEW', 'HW-NEW', '10.0.0.5')
            ->willReturn(50);
        $dispRepo->method('findById')->with(50)->willReturn(['id' => 50, 'nombre_equipo' => 'PC-NEW']);

        $configRepo = $this->createMock(ConfiguracionRepository::class);
        $configRepo->method('findEffectiveForDevice')->with(4, 50)->willReturn(null);

        $service = new DispositivoService(
            $this->createMock(ApiKeyRepository::class),
            $dispRepo,
            $configRepo,
            $this->createMock(MensajeRepository::class),
        );

        $res = $service->activate('tok_demo', [
            'nombre_equipo' => 'PC-NEW',
            'huella_dispositivo' => 'HW-NEW',
            'ip_local' => '10.0.0.5',
        ]);

        $this->assertSame(50, $res['dispositivo']['id']);
        $this->assertNull($res['configuracion']);
    }

    public function testActivateExistingDeviceUpdatesWithoutConsumingQuota(): void
    {
        $dispRepo = $this->createMock(DispositivoRepository::class);
        $dispRepo->expects($this->once())->method('commit');
        $dispRepo->method('lockApiKeyForActivation')->willReturn([
            'id' => 1,
            'empresa_id' => 4,
            'estado' => 'activo',
            'expira_en' => null,
            'max_dispositivos' => 1,
            'dispositivos_registrados' => 1,
            'servicio_activo' => 1,
        ]);
        $dispRepo->method('findByTokenAndHuella')->with(1, 'HW-EXIST')->willReturn(['id' => 12]);
        $dispRepo->expects($this->once())
            ->method('updateActivationInfo')
            ->with(12, 'PC-RENAMED', '10.0.0.9');
        $dispRepo->expects($this->never())->method('create');
        $dispRepo->method('findById')->with(12)->willReturn(['id' => 12, 'nombre_equipo' => 'PC-RENAMED']);

        $service = new DispositivoService(
            $this->createMock(ApiKeyRepository::class),
            $dispRepo,
            $this->createMock(ConfiguracionRepository::class),
            $this->createMock(MensajeRepository::class),
        );

        $res = $service->activate('tok_demo', [
            'nombre_equipo' => 'PC-RENAMED',
            'huella_dispositivo' => 'HW-EXIST',
            'ip_local' => '10.0.0.9',
        ]);

        $this->assertSame(12, $res['dispositivo']['id']);
    }

    public function testActivateRejectsExpiredTokenWith403(): void
    {
        $dispRepo = $this->createMock(DispositivoRepository::class);
        $dispRepo->method('lockApiKeyForActivation')->willReturn([
            'id' => 1,
            'empresa_id' => 4,
            'estado' => 'activo',
            'expira_en' => '2020-01-01 00:00:00',
            'max_dispositivos' => 10,
            'dispositivos_registrados' => 0,
            'servicio_activo' => 1,
        ]);
        $dispRepo->expects($this->once())->method('rollBack');

        $service = new DispositivoService(
            $this->createMock(ApiKeyRepository::class),
            $dispRepo,
            $this->createMock(ConfiguracionRepository::class),
            $this->createMock(MensajeRepository::class),
        );

        try {
            $service->activate('tok_demo', [
                'nombre_equipo' => 'PC-01',
                'huella_dispositivo' => 'HW-01',
            ]);
            $this->fail('Debió rechazar token expirado.');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->statusCode);
            $this->assertSame('Servicio suspendido', $e->getMessage());
        }
    }

    public function testHeartbeatReturnsChangedConfigMessagesAndClearsComando(): void
    {
        $apiKeyRepo = $this->createMock(ApiKeyRepository::class);
        $apiKeyRepo->method('findByTokenKey')->willReturn([
            'id' => 1,
            'empresa_id' => 4,
            'estado' => 'activo',
            'expira_en' => null,
            'servicio_activo' => 1,
        ]);

        $dispRepo = $this->createMock(DispositivoRepository::class);
        $dispRepo->method('findByTokenAndHuella')->with(1, 'HW-01')->willReturn([
            'id' => 20,
            'empresa_id' => 4,
            'activo' => 1,
            'comando_pendiente' => 'pausa_forzada',
        ]);
        $dispRepo->expects($this->once())->method('updateHeartbeat')->with(20, '10.0.0.2', 5, true);
        $dispRepo->expects($this->once())->method('clearComandoPendiente')->with(20);

        $configRepo = $this->createMock(ConfiguracionRepository::class);
        $configRepo->method('findEffectiveForDevice')->with(4, 20)->willReturn([
            'id' => 9,
            'version' => 1,
            'duracion_segundos' => 120,
        ]);

        $mensajeRepo = $this->createMock(MensajeRepository::class);
        $mensajeRepo->method('findDueForDevice')->with(20)->willReturn([['entrega_id' => 3, 'titulo' => 'Aviso']]);

        $service = new DispositivoService($apiKeyRepo, $dispRepo, $configRepo, $mensajeRepo);
        $res = $service->heartbeat('tok_demo', [
            'huella_dispositivo' => 'HW-01',
            'ip_local' => '10.0.0.2',
            'version_config_reportada' => 5,
            'sesion_desbloqueada' => true,
        ]);

        $this->assertNotNull($res['configuracion']);
        $this->assertSame(1, $res['configuracion']['version']);
        $this->assertCount(1, $res['mensajes']);
        $this->assertSame('pausa_forzada', $res['comando_pendiente']);
    }

    public function testHeartbeatOmitsConfigWhenVersionMatches(): void
    {
        $apiKeyRepo = $this->createMock(ApiKeyRepository::class);
        $apiKeyRepo->method('findByTokenKey')->willReturn([
            'id' => 1,
            'empresa_id' => 4,
            'estado' => 'activo',
            'expira_en' => null,
            'servicio_activo' => 1,
        ]);

        $dispRepo = $this->createMock(DispositivoRepository::class);
        $dispRepo->method('findByTokenAndHuella')->with(1, 'HW-01')->willReturn([
            'id' => 20,
            'empresa_id' => 4,
            'activo' => 1,
            'comando_pendiente' => null,
        ]);
        $dispRepo->expects($this->never())->method('clearComandoPendiente');

        $configRepo = $this->createMock(ConfiguracionRepository::class);
        $configRepo->method('findEffectiveForDevice')->with(4, 20)->willReturn(['id' => 9, 'version' => 3]);

        $mensajeRepo = $this->createMock(MensajeRepository::class);
        $mensajeRepo->method('findDueForDevice')->with(20)->willReturn([]);

        $service = new DispositivoService($apiKeyRepo, $dispRepo, $configRepo, $mensajeRepo);
        $res = $service->heartbeat('tok_demo', [
            'huella_dispositivo' => 'HW-01',
            'version_config_reportada' => 3,
        ]);

        $this->assertNull($res['configuracion']);
        $this->assertSame([], $res['mensajes']);
        $this->assertNull($res['comando_pendiente']);
    }

    public function testReleaseDeviceDeletesDeviceFromOwnEmpresa(): void
    {
        $dispRepo = $this->createMock(DispositivoRepository::class);
        $dispRepo->method('findById')->with(15)->willReturn(['id' => 15, 'empresa_id' => 4]);
        $dispRepo->expects($this->once())->method('deleteById')->with(15);

        $service = new DispositivoService(
            $this->createMock(ApiKeyRepository::class),
            $dispRepo,
            $this->createMock(ConfiguracionRepository::class),
            $this->createMock(MensajeRepository::class),
        );

        $service->releaseDevice(4, 15);
    }

    public function testReleaseDeviceRejectsOtherEmpresaWith404(): void
    {
        $dispRepo = $this->createMock(DispositivoRepository::class);
        $dispRepo->method('findById')->with(15)->willReturn(['id' => 15, 'empresa_id' => 9]);
        $dispRepo->expects($this->never())->method('deleteById');

        $service = new DispositivoService(
            $this->createMock(ApiKeyRepository::class),
            $dispRepo,
            $this->createMock(ConfiguracionRepository::class),
            $this->createMock(MensajeRepository::class),
        );

        try {
            $service->releaseDevice(4, 15);
            $this->fail('Debió rechazar con 404.');
        } catch (HttpException $e) {
            $this->assertSame(404, $e->statusCode);
        }
    }

    public function testReportDeliveryMarksDeliveredAndConfirmed(): void
    {
        $apiKeyRepo = $this->createMock(ApiKeyRepository::class);
        $apiKeyRepo->method('findByTokenKey')->willReturn([
            'id' => 1,
            'empresa_id' => 4,
            'estado' => 'activo',
            'expira_en' => null,
            'servicio_activo' => 1,
        ]);

        $dispRepo = $this->createMock(DispositivoRepository::class);
        $dispRepo->method('findByTokenAndHuella')->with(1, 'HW-01')->willReturn([
            'id' => 20,
            'empresa_id' => 4,
            'activo' => 1,
        ]);

        $mensajeRepo = $this->createMock(MensajeRepository::class);
        $mensajeRepo->method('findDeliveryForDevice')->with(55, 20)->willReturn(['id' => 55]);
        $mensajeRepo->expects($this->once())->method('markDelivered')->with(55);
        $mensajeRepo->expects($this->once())->method('markConfirmed')->with(55);

        $service = new DispositivoService(
            $apiKeyRepo,
            $dispRepo,
            $this->createMock(ConfiguracionRepository::class),
            $mensajeRepo,
        );

        $service->reportDeliveryStatus('tok_demo', 55, [
            'huella_dispositivo' => 'HW-01',
            'estado_entrega' => 'entregado',
        ]);
        $service->reportDeliveryStatus('tok_demo', 55, [
            'huella_dispositivo' => 'HW-01',
            'estado_entrega' => 'confirmado',
        ]);
    }

    public function testReportDeliveryRejectsInvalidStatusWith422(): void
    {
        $apiKeyRepo = $this->createMock(ApiKeyRepository::class);
        $apiKeyRepo->method('findByTokenKey')->willReturn([
            'id' => 1,
            'empresa_id' => 4,
            'estado' => 'activo',
            'expira_en' => null,
            'servicio_activo' => 1,
        ]);

        $dispRepo = $this->createMock(DispositivoRepository::class);
        $dispRepo->method('findByTokenAndHuella')->with(1, 'HW-01')->willReturn([
            'id' => 20,
            'empresa_id' => 4,
            'activo' => 1,
        ]);

        $service = new DispositivoService(
            $apiKeyRepo,
            $dispRepo,
            $this->createMock(ConfiguracionRepository::class),
            $this->createMock(MensajeRepository::class),
        );

        $this->expectException(\App\Http\ValidationException::class);
        $service->reportDeliveryStatus('tok_demo', 55, [
            'huella_dispositivo' => 'HW-01',
            'estado_entrega' => 'pendiente',
        ]);
    }

    public function testReportDeliveryRejectsMissingOrForeignDeliveryWith404(): void
    {
        $apiKeyRepo = $this->createMock(ApiKeyRepository::class);
        $apiKeyRepo->method('findByTokenKey')->willReturn([
            'id' => 1,
            'empresa_id' => 4,
            'estado' => 'activo',
            'expira_en' => null,
            'servicio_activo' => 1,
        ]);

        $dispRepo = $this->createMock(DispositivoRepository::class);
        $dispRepo->method('findByTokenAndHuella')->with(1, 'HW-01')->willReturn([
            'id' => 20,
            'empresa_id' => 4,
            'activo' => 1,
        ]);

        $mensajeRepo = $this->createMock(MensajeRepository::class);
        $mensajeRepo->method('findDeliveryForDevice')->with(99, 20)->willReturn(null);

        $service = new DispositivoService(
            $apiKeyRepo,
            $dispRepo,
            $this->createMock(ConfiguracionRepository::class),
            $mensajeRepo,
        );

        try {
            $service->reportDeliveryStatus('tok_demo', 99, [
                'huella_dispositivo' => 'HW-01',
                'estado_entrega' => 'entregado',
            ]);
            $this->fail('Debió rechazar con 404.');
        } catch (HttpException $e) {
            $this->assertSame(404, $e->statusCode);
        }
    }

    public function testForcePauseQueuesForAllOrSelectedDevices(): void
    {
        $dispRepo = $this->createMock(DispositivoRepository::class);
        $dispRepo->expects($this->exactly(2))
            ->method('queueComando')
            ->willReturnOnConsecutiveCalls(4, 2);

        $service = new DispositivoService(
            $this->createMock(ApiKeyRepository::class),
            $dispRepo,
            $this->createMock(ConfiguracionRepository::class),
            $this->createMock(MensajeRepository::class),
        );

        $this->assertSame(4, $service->forcePause(1, ['alcance' => 'todos']));
        $this->assertSame(2, $service->forcePause(1, ['alcance' => 'seleccionados', 'dispositivo_ids' => [3, '7']]));
    }

    public function testForcePauseRejectsSelectedWithoutIdsWith422(): void
    {
        $service = new DispositivoService(
            $this->createMock(ApiKeyRepository::class),
            $this->createMock(DispositivoRepository::class),
            $this->createMock(ConfiguracionRepository::class),
            $this->createMock(MensajeRepository::class),
        );

        $this->expectException(\App\Http\ValidationException::class);
        $service->forcePause(1, ['alcance' => 'seleccionados', 'dispositivo_ids' => []]);
    }
}
