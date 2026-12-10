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
}
