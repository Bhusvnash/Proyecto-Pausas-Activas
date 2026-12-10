<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Enums\Rol;
use App\Http\JsonResponse;
use App\Http\Request;
use App\Services\AuthService;
use App\Services\EstadisticasService;

final class EstadisticasController
{
    public function __construct(
        private readonly AuthService $auth,
        private readonly EstadisticasService $estadisticas,
        private readonly string $corsOrigin,
    ) {}

    public function ingest(Request $request): void
    {
        $inserted = $this->estadisticas->ingestEvents($request->header('x-api-key'), $request->body);
        JsonResponse::ok(['eventos_registrados' => $inserted], 201, $this->corsOrigin);
    }

    public function dashboard(Request $request): void
    {
        // RF-API-17 / Sección 10: Estadísticas exclusivas del rol administrador
        $user = $this->auth->authenticate($request, Rol::Administrador);
        $empresaId = $this->auth->resolveEmpresaId($user, null);

        $data = $this->estadisticas->getDashboard($empresaId, $request->query);
        JsonResponse::ok(['estadisticas' => $data], 200, $this->corsOrigin);
    }
}
