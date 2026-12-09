<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\DTO\AuthUser;
use App\Enums\Rol;
use App\Http\HttpException;
use App\Http\Request;
use App\Http\ValidationException;
use App\Repositories\SesionRepository;
use App\Repositories\UsuarioRepository;
use App\Services\AuthService;
use PHPUnit\Framework\TestCase;

final class AuthServiceTest extends TestCase
{
    public function testLoginRejectsInactiveUser(): void
    {
        $usuarios = $this->createMock(UsuarioRepository::class);
        $sesiones = $this->createMock(SesionRepository::class);

        $usuarios->method('findByUsername')->willReturn([
            'id' => 2,
            'empresa_id' => 1,
            'nombre_completo' => 'Admin Demo',
            'username' => 'admin_demo',
            'password_hash' => password_hash('secret123', PASSWORD_BCRYPT),
            'rol' => 'administrador',
            'activo' => 0,
        ]);

        $service = new AuthService($usuarios, $sesiones);

        $this->expectException(HttpException::class);
        $this->expectExceptionMessage('Credenciales inválidas o usuario inactivo.');
        $service->login(['username' => 'admin_demo', 'password' => 'secret123']);
    }

    public function testLoginCreatesOpaqueTokenAndUpdatesLastLogin(): void
    {
        $usuarios = $this->createMock(UsuarioRepository::class);
        $sesiones = $this->createMock(SesionRepository::class);

        $usuarios->method('findByUsername')->willReturn([
            'id' => 2,
            'empresa_id' => 1,
            'nombre_completo' => 'Admin Demo',
            'username' => 'admin_demo',
            'password_hash' => password_hash('secret123', PASSWORD_BCRYPT),
            'rol' => 'administrador',
            'activo' => 1,
        ]);

        $sesiones->expects($this->once())->method('create');
        $usuarios->expects($this->once())->method('updateLastLogin')->with(2);

        $service = new AuthService($usuarios, $sesiones);
        $result = $service->login(['username' => 'admin_demo', 'password' => 'secret123']);

        $this->assertSame(64, strlen($result['token']));
        $this->assertSame('administrador', $result['usuario']['rol']);
    }

    public function testResolveEmpresaIdBlocksCrossTenantAccess(): void
    {
        $service = new AuthService(
            $this->createMock(UsuarioRepository::class),
            $this->createMock(SesionRepository::class),
        );

        $admin = new AuthUser(2, 1, Rol::Administrador, 'Admin', 'admin_demo');
        $this->expectException(HttpException::class);
        $service->resolveEmpresaId($admin, 2);
    }

    public function testAuthenticateRejectsMissingBearerToken(): void
    {
        $service = new AuthService(
            $this->createMock(UsuarioRepository::class),
            $this->createMock(SesionRepository::class),
        );

        $this->expectException(HttpException::class);
        $service->authenticate(new Request('GET', '/api/auth/me', [], [], []));
    }

    public function testLoginRejectsWrongPassword(): void
    {
        $usuarios = $this->createMock(UsuarioRepository::class);
        $sesiones = $this->createMock(SesionRepository::class);

        $usuarios->method('findByUsername')->willReturn([
            'id' => 2,
            'empresa_id' => 1,
            'nombre_completo' => 'Admin Demo',
            'username' => 'admin_demo',
            'password_hash' => password_hash('secret123', PASSWORD_BCRYPT),
            'rol' => 'administrador',
            'activo' => 1,
        ]);

        $service = new AuthService($usuarios, $sesiones);

        $this->expectException(HttpException::class);
        $this->expectExceptionMessage('Credenciales inválidas o usuario inactivo.');
        $service->login(['username' => 'admin_demo', 'password' => 'wrong-pass']);
    }

    public function testLoginRejectsMissingCredentialsWith422(): void
    {
        $service = new AuthService(
            $this->createMock(UsuarioRepository::class),
            $this->createMock(SesionRepository::class),
        );

        try {
            $service->login(['username' => '', 'password' => '']);
            $this->fail('Se esperaba ValidationException.');
        } catch (ValidationException $e) {
            $this->assertSame(422, $e->statusCode);
            $this->assertArrayHasKey('username', $e->errors);
            $this->assertArrayHasKey('password', $e->errors);
        }
    }

    public function testAuthenticateRejectsInvalidOrExpiredToken(): void
    {
        $sesiones = $this->createMock(SesionRepository::class);
        $sesiones->method('findActiveUserByTokenHash')->willReturn(null);

        $service = new AuthService(
            $this->createMock(UsuarioRepository::class),
            $sesiones,
        );

        $this->expectException(HttpException::class);
        $this->expectExceptionMessage('Sesión inválida o expirada.');
        $service->authenticate(new Request('GET', '/api/auth/me', ['authorization' => 'Bearer expired-token'], [], []));
    }

    public function testLogoutDeletesHashedToken(): void
    {
        $sesiones = $this->createMock(SesionRepository::class);
        $sesiones->expects($this->once())
            ->method('deleteByTokenHash')
            ->with(hash('sha256', 'my-session-token'));

        $service = new AuthService(
            $this->createMock(UsuarioRepository::class),
            $sesiones,
        );

        $service->logout(new Request('POST', '/api/auth/logout', ['authorization' => 'Bearer my-session-token'], [], []));
    }

    public function testAuthenticateRejectsDisallowedRoleWith403(): void
    {
        $sesiones = $this->createMock(SesionRepository::class);
        $sesiones->method('findActiveUserByTokenHash')->willReturn([
            'id' => 3,
            'empresa_id' => 1,
            'nombre_completo' => 'Empleado Demo',
            'username' => 'emp_demo',
            'rol' => 'empleado',
        ]);

        $service = new AuthService(
            $this->createMock(UsuarioRepository::class),
            $sesiones,
        );

        try {
            $service->authenticate(
                new Request('GET', '/api/empresas', ['authorization' => 'Bearer valid-token'], [], []),
                Rol::Root,
            );
            $this->fail('Se esperaba HttpException 403.');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->statusCode);
        }
    }

    public function testResolveEmpresaIdRequiresEmpresaIdForRoot(): void
    {
        $service = new AuthService(
            $this->createMock(UsuarioRepository::class),
            $this->createMock(SesionRepository::class),
        );

        $root = new AuthUser(1, null, Rol::Root, 'Root', 'root');

        try {
            $service->resolveEmpresaId($root, null);
            $this->fail('Se esperaba ValidationException 422.');
        } catch (ValidationException $e) {
            $this->assertSame(422, $e->statusCode);
            $this->assertArrayHasKey('empresa_id', $e->errors);
        }
    }

    public function testResolveEmpresaIdAllowsOwnEmpresaForEmpleadoAndAnyForRoot(): void
    {
        $service = new AuthService(
            $this->createMock(UsuarioRepository::class),
            $this->createMock(SesionRepository::class),
        );

        $root = new AuthUser(1, null, Rol::Root, 'Root', 'root');
        $empleado = new AuthUser(3, 5, Rol::Empleado, 'Empleado', 'emp');

        $this->assertSame(9, $service->resolveEmpresaId($root, 9));
        $this->assertSame(5, $service->resolveEmpresaId($empleado, null));
        $this->assertSame(5, $service->resolveEmpresaId($empleado, 5));
    }
}
