<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Http\HttpException;
use App\Http\InputValidator;
use App\Http\Request;
use App\Http\Router;
use App\Http\ValidationException;
use PHPUnit\Framework\TestCase;

final class HttpLayerTest extends TestCase
{
    public function testRouterDispatchesMatchingRouteWithParams(): void
    {
        $router = new Router();
        $captured = null;
        $router->add('PUT', '/api/empresas/{id}', static function (Request $req, array $params) use (&$captured): void {
            $captured = ['method' => $req->method, 'id' => $params['id'] ?? null];
        });

        $request = new Request('PUT', '/api/empresas/42', [], [], []);
        $matched = $router->dispatch($request);

        $this->assertTrue($matched);
        $this->assertSame(['method' => 'PUT', 'id' => '42'], $captured);
    }

    public function testRouterReturnsFalseWhenRouteOrMethodDoesNotMatch(): void
    {
        $router = new Router();
        $router->add('GET', '/api/health', static function (): void {});

        $this->assertFalse($router->dispatch(new Request('POST', '/api/health', [], [], [])));
        $this->assertFalse($router->dispatch(new Request('GET', '/api/no-existe', [], [], [])));
    }

    public function testParseJsonBodyAcceptsValidObjectAndRejectsInvalidJson(): void
    {
        $this->assertSame([], Request::parseJsonBody('   '));
        $this->assertSame(['nombre' => 'Acme'], Request::parseJsonBody('{"nombre":"Acme"}'));

        $this->expectException(HttpException::class);
        $this->expectExceptionMessage('JSON inválido en el cuerpo de la petición.');
        try {
            Request::parseJsonBody('{invalid');
        } catch (HttpException $e) {
            $this->assertSame(400, $e->statusCode);
            throw $e;
        }
    }

    public function testBearerTokenExtractsToken(): void
    {
        $req = new Request('GET', '/api/auth/me', ['authorization' => 'Bearer abc.123'], [], []);
        $this->assertSame('abc.123', $req->bearerToken());

        $empty = new Request('GET', '/api/auth/me', [], [], []);
        $this->assertNull($empty->bearerToken());
    }

    public function testInputValidatorRejectsInvalidPositiveIdWith422(): void
    {
        $this->assertSame(7, InputValidator::positiveIdParam('7'));

        try {
            InputValidator::positiveIdParam('abc', 'empresa_id');
            $this->fail('Se esperaba ValidationException.');
        } catch (ValidationException $e) {
            $this->assertSame(422, $e->statusCode);
            $this->assertArrayHasKey('empresa_id', $e->errors);
        }
    }
}
