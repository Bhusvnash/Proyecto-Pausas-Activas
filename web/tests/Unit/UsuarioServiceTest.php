<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\DTO\AuthUser;
use App\Enums\Rol;
use App\Http\HttpException;
use App\Http\ValidationException;
use App\Repositories\EmpresaRepository;
use App\Repositories\UsuarioRepository;
use App\Services\UsuarioService;
use PHPUnit\Framework\TestCase;

final class UsuarioServiceTest extends TestCase
{
    public function testRootCreatesAdministradorAndHashesPassword(): void
    {
        $usuarios = $this->createMock(UsuarioRepository::class);
        $empresas = $this->createMock(EmpresaRepository::class);

        $empresas->method('findById')->with(2)->willReturn(['id' => 2, 'nombre' => 'Beta']);
        $usuarios->method('findByUsername')->with('admin_beta')->willReturn(null);
        $usuarios->expects($this->once())
            ->method('create')
            ->with(
                2,
                'Admin Beta',
                'admin_beta',
                'admin@beta.test',
                $this->callback(static fn (string $hash): bool => password_verify('secret123', $hash)),
                Rol::Administrador,
                true
            )
            ->willReturn(15);

        $usuarios->method('findById')->with(15)->willReturn([
            'id' => 15,
            'empresa_id' => 2,
            'nombre_completo' => 'Admin Beta',
            'username' => 'admin_beta',
            'rol' => 'administrador',
            'activo' => 1,
        ]);

        $service = new UsuarioService($usuarios, $empresas);
        $root = new AuthUser(1, null, Rol::Root, 'Root', 'root');

        $created = $service->createManaged($root, [
            'empresa_id' => 2,
            'nombre_completo' => 'Admin Beta',
            'username' => 'admin_beta',
            'email' => 'admin@beta.test',
            'password' => 'secret123',
        ]);

        $this->assertSame('administrador', $created['rol']);
    }

    public function testCreateRejectsDuplicateUsernameWith422(): void
    {
        $usuarios = $this->createMock(UsuarioRepository::class);
        $usuarios->method('findByUsername')->with('op_1')->willReturn(['id' => 8]);

        $service = new UsuarioService($usuarios, $this->createMock(EmpresaRepository::class));
        $admin = new AuthUser(2, 1, Rol::Administrador, 'Admin', 'admin');

        try {
            $service->createManaged($admin, [
                'nombre_completo' => 'Operador Uno',
                'username' => 'op_1',
                'password' => 'secret123',
            ]);
            $this->fail('Se esperaba ValidationException.');
        } catch (ValidationException $e) {
            $this->assertSame(422, $e->statusCode);
            $this->assertArrayHasKey('username', $e->errors);
        }
    }

    public function testAdministradorCannotListOrUpdateOtherEmpresaWith403(): void
    {
        $usuarios = $this->createMock(UsuarioRepository::class);
        $usuarios->method('findById')->with(20)->willReturn([
            'id' => 20,
            'empresa_id' => 9,
            'rol' => 'empleado',
            'nombre_completo' => 'Otro',
            'email' => null,
            'activo' => 1,
        ]);

        $service = new UsuarioService($usuarios, $this->createMock(EmpresaRepository::class));
        $admin = new AuthUser(2, 1, Rol::Administrador, 'Admin', 'admin');

        try {
            $service->listManaged($admin, 9);
            $this->fail('Se esperaba HttpException 403 en listManaged.');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->statusCode);
        }

        $this->expectException(HttpException::class);
        $this->expectExceptionMessage('Acceso denegado a usuarios de otra empresa.');
        $service->updateManaged($admin, 20, ['nombre_completo' => 'Hack']);
    }

    public function testAdministradorCannotUpdateNonEmpleadoRoleWith403(): void
    {
        $usuarios = $this->createMock(UsuarioRepository::class);
        $usuarios->method('findById')->with(5)->willReturn([
            'id' => 5,
            'empresa_id' => 1,
            'rol' => 'administrador',
        ]);

        $service = new UsuarioService($usuarios, $this->createMock(EmpresaRepository::class));
        $admin = new AuthUser(2, 1, Rol::Administrador, 'Admin', 'admin');

        $this->expectException(HttpException::class);
        $this->expectExceptionMessage('No tienes permiso para modificar este rol.');
        $service->updateManaged($admin, 5, ['nombre_completo' => 'Otro']);
    }

    public function testEmpleadoCannotManageUsersWith403(): void
    {
        $service = new UsuarioService(
            $this->createMock(UsuarioRepository::class),
            $this->createMock(EmpresaRepository::class),
        );
        $empleado = new AuthUser(3, 1, Rol::Empleado, 'Empleado', 'emp');

        $this->expectException(HttpException::class);
        $this->expectExceptionMessage('Sin permiso para gestionar usuarios.');
        $service->listManaged($empleado, null);
    }
}
