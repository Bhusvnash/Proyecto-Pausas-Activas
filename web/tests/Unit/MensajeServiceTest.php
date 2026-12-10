<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\DTO\AuthUser;
use App\Enums\Rol;
use App\Http\HttpException;
use App\Repositories\DispositivoRepository;
use App\Repositories\MensajeRepository;
use App\Services\MensajeService;
use PHPUnit\Framework\TestCase;

final class MensajeServiceTest extends TestCase
{
    public function testEmpleadoCannotCreateAlarma(): void
    {
        $service = new MensajeService(
            $this->createMock(MensajeRepository::class),
            $this->createMock(DispositivoRepository::class),
            sys_get_temp_dir(),
        );
        $empleado = new AuthUser(3, 1, Rol::Empleado, 'Operador', 'empleado_demo');

        $this->expectException(HttpException::class);
        $service->create($empleado, 1, [
            'tipo' => 'alarma',
            'titulo' => 'Evacuación',
            'texto_mensaje' => 'Salir al punto de encuentro.',
        ]);
    }
}
