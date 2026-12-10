<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Http\HttpException;
use App\Http\ValidationException;
use App\Repositories\EmpresaRepository;
use App\Services\EmpresaService;
use PHPUnit\Framework\TestCase;

final class EmpresaServiceTest extends TestCase
{
    public function testCreateValidatesRequiredNameAndInvalidEmail(): void
    {
        $service = new EmpresaService($this->createMock(EmpresaRepository::class));

        try {
            $service->create([
                'nombre' => '',
                'contacto_email' => 'no-es-correo',
            ]);
            $this->fail('Se esperaba ValidationException.');
        } catch (ValidationException $e) {
            $this->assertSame(422, $e->statusCode);
            $this->assertArrayHasKey('nombre', $e->errors);
            $this->assertArrayHasKey('contacto_email', $e->errors);
        }
    }

    public function testCreatePersistsAndReturnsEmpresa(): void
    {
        $repo = $this->createMock(EmpresaRepository::class);
        $repo->expects($this->once())
            ->method('create')
            ->with('Acme SST', '900123456-1', 'Ana', 'ana@acme.test', true)
            ->willReturn(10);

        $repo->method('findById')->with(10)->willReturn([
            'id' => 10,
            'nombre' => 'Acme SST',
            'nit' => '900123456-1',
            'contacto_nombre' => 'Ana',
            'contacto_email' => 'ana@acme.test',
            'servicio_activo' => 1,
            'motivo_suspension' => null,
        ]);

        $service = new EmpresaService($repo);
        $result = $service->create([
            'nombre' => 'Acme SST',
            'nit' => '900123456-1',
            'contacto_nombre' => 'Ana',
            'contacto_email' => 'ana@acme.test',
        ]);

        $this->assertSame(10, $result['id']);
        $this->assertSame('Acme SST', $result['nombre']);
    }

    public function testUpdateThrows404WhenEmpresaDoesNotExist(): void
    {
        $repo = $this->createMock(EmpresaRepository::class);
        $repo->method('findById')->with(999)->willReturn(null);

        $service = new EmpresaService($repo);

        $this->expectException(HttpException::class);
        $this->expectExceptionMessage('Empresa no encontrada.');
        $service->update(999, ['nombre' => 'Nueva']);
    }

    public function testSetServicioRequiresMotivoWhenSuspending(): void
    {
        $repo = $this->createMock(EmpresaRepository::class);
        $repo->method('findById')->with(1)->willReturn(['id' => 1, 'servicio_activo' => 1]);

        $service = new EmpresaService($repo);

        try {
            $service->setServicio(1, ['servicio_activo' => false]);
            $this->fail('Se esperaba ValidationException.');
        } catch (ValidationException $e) {
            $this->assertSame(422, $e->statusCode);
            $this->assertArrayHasKey('motivo_suspension', $e->errors);
        }
    }

    public function testSetServicioSuspendsAndReactivatesEmpresa(): void
    {
        $repo = $this->createMock(EmpresaRepository::class);
        $repo->method('findById')->with(1)->willReturnOnConsecutiveCalls(
            ['id' => 1, 'servicio_activo' => 1, 'motivo_suspension' => null],
            ['id' => 1, 'servicio_activo' => 0, 'motivo_suspension' => 'Mora en pago'],
            ['id' => 1, 'servicio_activo' => 0, 'motivo_suspension' => 'Mora en pago'],
            ['id' => 1, 'servicio_activo' => 1, 'motivo_suspension' => null],
        );

        $repo->expects($this->exactly(2))
            ->method('setServicioEstado');

        $service = new EmpresaService($repo);
        $suspended = $service->setServicio(1, [
            'servicio_activo' => false,
            'motivo_suspension' => 'Mora en pago',
        ]);
        $reactivated = $service->setServicio(1, ['servicio_activo' => true]);

        $this->assertSame(0, $suspended['servicio_activo']);
        $this->assertSame('Mora en pago', $suspended['motivo_suspension']);
        $this->assertSame(1, $reactivated['servicio_activo']);
    }
}
