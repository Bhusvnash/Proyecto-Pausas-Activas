<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\DTO\AuthUser;
use App\Enums\Rol;
use App\Http\HttpException;
use App\Http\ValidationException;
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

    public function testAdminCreatesAlarmaAndReturnsTotalDestinatarios(): void
    {
        $mensajes = $this->createMock(MensajeRepository::class);
        $dispositivos = $this->createMock(DispositivoRepository::class);

        $dispositivos->method('findActiveIdsByEmpresa')->with(1, null)->willReturn([10, 11, 12]);
        $mensajes->expects($this->once())
            ->method('createWithDeliveries')
            ->willReturn(77);

        $service = new MensajeService($mensajes, $dispositivos, sys_get_temp_dir());
        $admin = new AuthUser(2, 1, Rol::Administrador, 'Admin', 'admin');

        $res = $service->create($admin, 1, [
            'tipo' => 'alarma',
            'titulo' => 'Simulacro',
            'texto_mensaje' => 'Evacuar ahora.',
        ]);

        $this->assertSame(['mensaje_id' => 77, 'total_destinatarios' => 3], $res);
    }

    public function testCreateRejectsDiarioWithoutHoraOrDiasWith422(): void
    {
        $service = new MensajeService(
            $this->createMock(MensajeRepository::class),
            $this->createMock(DispositivoRepository::class),
            sys_get_temp_dir(),
        );
        $admin = new AuthUser(2, 1, Rol::Administrador, 'Admin', 'admin');

        try {
            $service->create($admin, 1, [
                'tipo' => 'notificacion',
                'titulo' => 'Recordatorio',
                'texto_mensaje' => 'Tomar agua.',
                'programacion_modo' => 'diario',
            ]);
            $this->fail('Debió lanzar ValidationException.');
        } catch (ValidationException $e) {
            $this->assertSame(422, $e->statusCode);
            $this->assertArrayHasKey('hora_diaria', $e->errors);
            $this->assertArrayHasKey('dias_semana', $e->errors);
        }
    }

    public function testCreateRejectsForeignOrInactiveDispositivoIdsWith422(): void
    {
        $dispositivos = $this->createMock(DispositivoRepository::class);
        $dispositivos->method('findActiveIdsByEmpresa')->with(1, [10, 99])->willReturn([10]);

        $service = new MensajeService(
            $this->createMock(MensajeRepository::class),
            $dispositivos,
            sys_get_temp_dir(),
        );
        $admin = new AuthUser(2, 1, Rol::Administrador, 'Admin', 'admin');

        try {
            $service->create($admin, 1, [
                'tipo' => 'notificacion',
                'titulo' => 'Aviso',
                'texto_mensaje' => 'Hola.',
                'alcance_destinatarios' => 'seleccionados',
                'dispositivo_ids' => [10, 99],
            ]);
            $this->fail('Debió lanzar ValidationException.');
        } catch (ValidationException $e) {
            $this->assertSame(422, $e->statusCode);
            $this->assertArrayHasKey('dispositivo_ids', $e->errors);
        }
    }
}
