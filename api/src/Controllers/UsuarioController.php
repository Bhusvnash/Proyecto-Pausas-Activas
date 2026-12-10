<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Enums\Rol;
use App\Http\InputValidator;
use App\Http\JsonResponse;
use App\Http\Request;
use App\Services\AuthService;
use App\Services\UsuarioService;

final class UsuarioController
{
    public function __construct(
        private readonly AuthService $auth,
        private readonly UsuarioService $usuarios,
        private readonly string $corsOrigin,
    ) {}

    public function index(Request $request): void
    {
        $user = $this->auth->authenticate($request, Rol::Root, Rol::Administrador);
        $empresaId = isset($request->query['empresa_id']) && is_numeric($request->query['empresa_id'])
            ? (int) $request->query['empresa_id']
            : null;

        JsonResponse::ok(['usuarios' => $this->usuarios->listManaged($user, $empresaId)], 200, $this->corsOrigin);
    }

    public function store(Request $request): void
    {
        $user = $this->auth->authenticate($request, Rol::Root, Rol::Administrador);
        $created = $this->usuarios->createManaged($user, $request->body);
        JsonResponse::ok(['usuario' => $created], 201, $this->corsOrigin);
    }

    /**
     * @param array<string, string> $params
     */
    public function update(Request $request, array $params): void
    {
        $user = $this->auth->authenticate($request, Rol::Root, Rol::Administrador);
        $id = InputValidator::positiveIdParam($params['id'] ?? '', 'id');
        $updated = $this->usuarios->updateManaged($user, $id, $request->body);
        JsonResponse::ok(['usuario' => $updated], 200, $this->corsOrigin);
    }
}
