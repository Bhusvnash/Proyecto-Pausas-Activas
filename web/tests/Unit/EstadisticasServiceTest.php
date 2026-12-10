<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Http\ValidationException;
use App\Repositories\ApiKeyRepository;
use App\Repositories\ConfiguracionRepository;
use App\Repositories\DispositivoRepository;
use App\Repositories\EventoPausaRepository;
use App\Repositories\MensajeRepository;
use App\Services\DispositivoService;
use App\Services\EstadisticasService;
use PHPUnit\Framework\TestCase;

final class EstadisticasServiceTest extends TestCase
{
    private function makeDispositivoService(): DispositivoService
    {
        $apiKeys = $this->createMock(ApiKeyRepository::class);
        $apiKeys->method('findByTokenKey')->willReturn([
            'id' => 1,
            'empresa_id' => 4,
            'estado' => 'activo',
            'expira_en' => null,
            'servicio_activo' => 1,
        ]);

        $dispositivos = $this->createMock(DispositivoRepository::class);
        $dispositivos->method('findByTokenAndHuella')->with(1, 'HW-12')->willReturn([
            'id' => 12,
            'empresa_id' => 4,
            'nombre_equipo' => 'PC-CONTABILIDAD',
            'activo' => 1,
        ]);

        return new DispositivoService(
            $apiKeys,
            $dispositivos,
            $this->createMock(ConfiguracionRepository::class),
            $this->createMock(MensajeRepository::class),
        );
    }

    public function testIngestEventsValidBatchInsertsWithDeviceContext(): void
    {
        $eventoRepo = $this->createMock(EventoPausaRepository::class);
        $eventoRepo->expects($this->once())
            ->method('insertBatchIgnore')
            ->with(
                4,
                12,
                'PC-CONTABILIDAD',
                $this->callback(static function (array $events): bool {
                    return count($events) === 1
                        && $events[0]['evento_uuid'] === '550e8400-e29b-41d4-a716-446655440000'
                        && $events[0]['origen'] === 'programada'
                        && $events[0]['resultado'] === 'cumplida'
                        && $events[0]['sin_conexion'] === 1;
                })
            )
            ->willReturn(1);

        $service = new EstadisticasService($eventoRepo, $this->makeDispositivoService());
        $inserted = $service->ingestEvents('tok_demo', [
            'huella_dispositivo' => 'HW-12',
            'eventos' => [[
                'evento_uuid' => '550e8400-e29b-41d4-a716-446655440000',
                'origen' => 'programada',
                'resultado' => 'cumplida',
                'hora_programada' => '2026-12-09 10:00:00',
                'mostrada_en' => '2026-12-09 10:00:05',
                'finalizada_en' => '2026-12-09 10:05:05',
                'posposiciones_usadas' => 0,
                'saltos_restantes_dia' => 1,
                'duracion_configurada_segundos' => 300,
                'version_config' => 2,
                'sin_conexion' => true,
            ]],
        ]);

        $this->assertSame(1, $inserted);
    }

    public function testIngestEventsRejectsInvalidUuidAndEnumWith422(): void
    {
        $service = new EstadisticasService(
            $this->createMock(EventoPausaRepository::class),
            $this->makeDispositivoService(),
        );

        try {
            $service->ingestEvents('tok_demo', [
                'huella_dispositivo' => 'HW-12',
                'eventos' => [[
                    'evento_uuid' => 'no-uuid',
                    'origen' => 'manual',
                    'resultado' => 'cancelada',
                    'hora_programada' => '2026-12-09 10:00:00',
                    'posposiciones_usadas' => 0,
                    'duracion_configurada_segundos' => 300,
                    'version_config' => 1,
                ]],
            ]);
            $this->fail('Debió lanzar ValidationException.');
        } catch (ValidationException $e) {
            $this->assertSame(422, $e->statusCode);
            $this->assertArrayHasKey('eventos.0.evento_uuid', $e->errors);
            $this->assertArrayHasKey('eventos.0.origen', $e->errors);
            $this->assertArrayHasKey('eventos.0.resultado', $e->errors);
        }
    }

    public function testGetDashboardPassesValidatedFiltersToRepository(): void
    {
        $eventoRepo = $this->createMock(EventoPausaRepository::class);
        $eventoRepo->expects($this->once())
            ->method('getPausasSummary')
            ->with(4, [
                'desde' => '2026-12-01',
                'hasta' => '2026-12-09',
                'dispositivo_id' => 12,
                'origen' => 'forzada',
                'resultado' => 'cumplida',
            ])
            ->willReturn(['pausas_evaluadas' => 5]);
        $eventoRepo->method('getEquiposAgotanSaltos')->willReturn([]);
        $eventoRepo->method('getTendenciaCumplimiento')->willReturn([]);
        $eventoRepo->method('getMapaCalorDiaHora')->willReturn([]);
        $eventoRepo->method('getRankingEquipos')->willReturn([]);
        $eventoRepo->method('getEstadoEquipos')->willReturn([]);
        $eventoRepo->method('getMensajesIndicadores')->willReturn([]);

        $service = new EstadisticasService($eventoRepo, $this->makeDispositivoService());
        $dashboard = $service->getDashboard(4, [
            'desde' => '2026-12-01',
            'hasta' => '2026-12-09',
            'dispositivo_id' => '12',
            'origen' => 'forzada',
            'resultado' => 'cumplida',
        ]);

        $this->assertSame(['pausas_evaluadas' => 5], $dashboard['cumplimiento']);
        $this->assertArrayHasKey('estado_equipos', $dashboard);
        $this->assertArrayHasKey('mensajes', $dashboard);
    }

    public function testGetDashboardRejectsInvalidDateAndFilterValuesWith422(): void
    {
        $service = new EstadisticasService(
            $this->createMock(EventoPausaRepository::class),
            $this->makeDispositivoService(),
        );

        try {
            $service->getDashboard(4, [
                'desde' => '09-12-2026',
                'origen' => 'otra',
                'resultado' => 'ninguno',
            ]);
            $this->fail('Debió lanzar ValidationException.');
        } catch (ValidationException $e) {
            $this->assertSame(422, $e->statusCode);
            $this->assertArrayHasKey('desde', $e->errors);
            $this->assertArrayHasKey('origen', $e->errors);
            $this->assertArrayHasKey('resultado', $e->errors);
        }
    }
}
