<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\DTO\AuthUser;
use App\Enums\Rol;
use App\Http\ValidationException;
use App\Repositories\ConfiguracionRepository;
use App\Repositories\DispositivoRepository;
use App\Services\ConfiguracionService;
use PHPUnit\Framework\TestCase;

final class ConfiguracionServiceTest extends TestCase
{
    public function testSaveRequiresMaxSaltosDiaWithoutDefault(): void
    {
        $service = new ConfiguracionService(
            $this->createMock(ConfiguracionRepository::class),
            $this->createMock(DispositivoRepository::class),
        );
        $actor = new AuthUser(3, 1, Rol::Empleado, 'Operador', 'empleado_demo');

        try {
            $service->save($actor, 1, [
                'horas_pausa' => ['09:00', '15:00'],
                'dias_laborables' => ['Monday', 'Tuesday'],
                'duracion_segundos' => 300,
                'posponer_minutos' => 10,
                'max_posposiciones' => 2,
            ]);
            $this->fail('Debió lanzar ValidationException por faltar max_saltos_dia.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('max_saltos_dia', $e->errors);
        }
    }

    public function testSaveAllowsZeroSaltosAndAppliesToAllDevices(): void
    {
        $configRepo = $this->createMock(ConfiguracionRepository::class);
        $dispRepo = $this->createMock(DispositivoRepository::class);

        $configRepo->expects($this->once())->method('upsert');
        $configRepo->expects($this->once())->method('deleteDeviceExceptions')->with(1);
        $configRepo->method('findByScope')->willReturn(['id' => 1, 'version' => 2, 'max_saltos_dia' => 0]);

        $service = new ConfiguracionService($configRepo, $dispRepo);
        $actor = new AuthUser(2, 1, Rol::Administrador, 'Admin', 'admin_demo');

        $saved = $service->save($actor, 1, [
            'horas_pausa' => ['08:00'],
            'dias_laborables' => ['Monday'],
            'duracion_segundos' => 60,
            'posponer_minutos' => 5,
            'max_posposiciones' => 0,
            'max_saltos_dia' => 0,
            'aplicar_a_todos' => true,
        ]);

        $this->assertSame(0, $saved['max_saltos_dia']);
    }
}
