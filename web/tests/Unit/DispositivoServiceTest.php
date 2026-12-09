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
}
