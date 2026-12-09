<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Enums\Rol;
use App\Http\InputValidator;
use App\Http\JsonResponse;
use App\Http\Request;
use App\Services\AuthService;
use App\Services\EmpresaService;

final class EmpresaController
{
    public function __construct(
        private readonly AuthService $auth,
        private readonly EmpresaService $empresas,
        private readonly string $corsOrigin,
    ) {}

    public function index(Request $request): void
    {
        $this->auth->authenticate($request, Rol::Root);
        JsonResponse::ok(['empresas' => $this->empresas->listAll()], 200, $this->corsOrigin);
    }

    public function store(Request $request): void
    {
        $this->auth->authenticate($request, Rol::Root);
        $empresa = $this->empresas->create($request->body);
        JsonResponse::ok(['empresa' => $empresa], 201, $this->corsOrigin);
    }

    /**
     * @param array<string, string> $params
     */
    public function update(Request $request, array $params): void
    {
        $this->auth->authenticate($request, Rol::Root);
        $id = InputValidator::positiveIdParam($params['id'] ?? '', 'id');
        $empresa = $this->empresas->update($id, $request->body);
        JsonResponse::ok(['empresa' => $empresa], 200, $this->corsOrigin);
    }

    /**
     * @param array<string, string> $params
     */
    public function servicio(Request $request, array $params): void
    {
        $this->auth->authenticate($request, Rol::Root);
        $id = InputValidator::positiveIdParam($params['id'] ?? '', 'id');
        $empresa = $this->empresas->setServicio($id, $request->body);
        JsonResponse::ok(['empresa' => $empresa], 200, $this->corsOrigin);
    }
}
