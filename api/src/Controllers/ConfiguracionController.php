<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Enums\Rol;
use App\Http\JsonResponse;
use App\Http\Request;
use App\Services\AuthService;
use App\Services\ConfiguracionService;

final class ConfiguracionController
{
    public function __construct(
        private readonly AuthService $auth,
        private readonly ConfiguracionService $configuraciones,
        private readonly string $corsOrigin,
    ) {}

    public function show(Request $request): void
    {
        $user = $this->auth->authenticate($request, Rol::Root, Rol::Administrador, Rol::Empleado);
        $reqEmpresaId = isset($request->query['empresa_id']) && is_numeric($request->query['empresa_id'])
            ? (int) $request->query['empresa_id']
            : null;
        $dispositivoId = isset($request->query['dispositivo_id']) && is_numeric($request->query['dispositivo_id'])
            ? (int) $request->query['dispositivo_id']
            : null;

        $empresaId = $this->auth->resolveEmpresaId($user, $reqEmpresaId);
        $config = $this->configuraciones->get($empresaId, $dispositivoId);

        JsonResponse::ok(['configuracion' => $config], 200, $this->corsOrigin);
    }

    public function save(Request $request): void
    {
        $user = $this->auth->authenticate($request, Rol::Root, Rol::Administrador, Rol::Empleado);
        $reqEmpresaId = isset($request->body['empresa_id']) && is_numeric($request->body['empresa_id'])
            ? (int) $request->body['empresa_id']
            : null;
        $empresaId = $this->auth->resolveEmpresaId($user, $reqEmpresaId);

        $config = $this->configuraciones->save($user, $empresaId, $request->body);
        JsonResponse::ok(['configuracion' => $config], 200, $this->corsOrigin);
    }
}
