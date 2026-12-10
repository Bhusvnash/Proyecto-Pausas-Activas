<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Enums\EstadoToken;
use App\Http\HttpException;
use App\Http\ValidationException;
use App\Repositories\ApiKeyRepository;
use App\Repositories\EmpresaRepository;
use App\Services\ApiKeyService;
use PHPUnit\Framework\TestCase;

final class ApiKeyServiceTest extends TestCase
{
    public function testCreateGeneratesTokenWithDefaultMaxDispositivos10(): void
    {
        $apiKeys = $this->createMock(ApiKeyRepository::class);
        $empresas = $this->createMock(EmpresaRepository::class);

        $empresas->method('findById')->with(1)->willReturn(['id' => 1, 'nombre' => 'Acme']);
        $apiKeys->expects($this->once())
            ->method('create')
            ->with(
                1,
                $this->callback(static fn (string $k): bool => str_starts_with($k, 'tok_') && strlen($k) === 52),
                'Token principal',
                10,
                null
            )
            ->willReturn(7);

        $apiKeys->method('findById')->with(7)->willReturn([
            'id' => 7,
            'empresa_id' => 1,
            'token_key' => 'tok_' . str_repeat('a', 48),
            'etiqueta' => 'Token principal',
            'max_dispositivos' => 10,
            'dispositivos_registrados' => 0,
            'estado' => 'activo',
        ]);

        $service = new ApiKeyService($apiKeys, $empresas);
        $token = $service->create(['empresa_id' => 1]);

        $this->assertSame(10, $token['max_dispositivos']);
        $this->assertSame('activo', $token['estado']);
    }

    public function testCreateRejectsUnknownEmpresaWith422(): void
    {
        $empresas = $this->createMock(EmpresaRepository::class);
        $empresas->method('findById')->with(99)->willReturn(null);

        $service = new ApiKeyService($this->createMock(ApiKeyRepository::class), $empresas);

        try {
            $service->create(['empresa_id' => 99]);
            $this->fail('Se esperaba ValidationException.');
        } catch (ValidationException $e) {
            $this->assertSame(422, $e->statusCode);
            $this->assertArrayHasKey('empresa_id', $e->errors);
        }
    }

    public function testUpdateChangesCupoAndEstado(): void
    {
        $apiKeys = $this->createMock(ApiKeyRepository::class);
        $apiKeys->method('findById')->with(3)->willReturnOnConsecutiveCalls(
            [
                'id' => 3,
                'etiqueta' => 'Sede Norte',
                'max_dispositivos' => 10,
                'dispositivos_registrados' => 2,
                'estado' => 'activo',
                'expira_en' => null,
            ],
            [
                'id' => 3,
                'etiqueta' => 'Sede Norte',
                'max_dispositivos' => 15,
                'dispositivos_registrados' => 2,
                'estado' => 'suspendido',
                'expira_en' => '2027-01-01 00:00:00',
            ],
        );

        $apiKeys->expects($this->once())
            ->method('update')
            ->with(3, 'Sede Norte', 15, EstadoToken::Suspendido, '2027-01-01 00:00:00');

        $service = new ApiKeyService($apiKeys, $this->createMock(EmpresaRepository::class));
        $updated = $service->update(3, [
            'max_dispositivos' => 15,
            'estado' => 'suspendido',
            'expira_en' => '2027-01-01 00:00:00',
        ]);

        $this->assertSame(15, $updated['max_dispositivos']);
        $this->assertSame('suspendido', $updated['estado']);
    }

    public function testUpdateRejectsMaxDispositivosBelowRegisteredWith422(): void
    {
        $apiKeys = $this->createMock(ApiKeyRepository::class);
        $apiKeys->method('findById')->with(3)->willReturn([
            'id' => 3,
            'etiqueta' => 'Sede Norte',
            'max_dispositivos' => 10,
            'dispositivos_registrados' => 5,
            'estado' => 'activo',
            'expira_en' => null,
        ]);

        $service = new ApiKeyService($apiKeys, $this->createMock(EmpresaRepository::class));

        try {
            $service->update(3, ['max_dispositivos' => 4]);
            $this->fail('Se esperaba ValidationException.');
        } catch (ValidationException $e) {
            $this->assertSame(422, $e->statusCode);
            $this->assertArrayHasKey('max_dispositivos', $e->errors);
        }
    }

    public function testUpdateRejectsInvalidEstadoAndMissingToken(): void
    {
        $apiKeys = $this->createMock(ApiKeyRepository::class);
        $apiKeys->method('findById')->willReturnMap([
            [999, null],
            [3, [
                'id' => 3,
                'etiqueta' => 'Sede Norte',
                'max_dispositivos' => 10,
                'dispositivos_registrados' => 0,
                'estado' => 'activo',
                'expira_en' => null,
            ]],
        ]);

        $service = new ApiKeyService($apiKeys, $this->createMock(EmpresaRepository::class));

        try {
            $service->update(3, ['estado' => 'expirado']);
            $this->fail('Se esperaba ValidationException.');
        } catch (ValidationException $e) {
            $this->assertSame(422, $e->statusCode);
            $this->assertArrayHasKey('estado', $e->errors);
        }

        $this->expectException(HttpException::class);
        $this->expectExceptionMessage('Token no encontrado.');
        $service->update(999, ['estado' => 'revocado']);
    }
}
