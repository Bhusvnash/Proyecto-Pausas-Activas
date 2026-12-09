<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Enums\Rol;
use App\Http\InputValidator;
use App\Http\JsonResponse;
use App\Http\Request;
use App\Services\ApiKeyService;
use App\Services\AuthService;

final class ApiKeyController
{
    public function __construct(
        private readonly AuthService $auth,
        private readonly ApiKeyService $apiKeys,
        private readonly string $corsOrigin,
    ) {}

    public function index(Request $request): void
    {
        $user = $this->auth->authenticate($request, Rol::Root, Rol::Administrador);
        $reqEmpresaId = isset($request->query['empresa_id']) && is_numeric($request->query['empresa_id'])
            ? (int) $request->query['empresa_id']
            : null;
        $empresaId = $user->rol === Rol::Root
            ? $reqEmpresaId
            : $this->auth->resolveEmpresaId($user, $reqEmpresaId);

        JsonResponse::ok(['tokens' => $this->apiKeys->list($empresaId)], 200, $this->corsOrigin);
    }

    public function store(Request $request): void
    {
        $this->auth->authenticate($request, Rol::Root);
        $token = $this->apiKeys->create($request->body);
        JsonResponse::ok(['token' => $token], 201, $this->corsOrigin);
    }

    /**
     * @param array<string, string> $params
     */
    public function update(Request $request, array $params): void
    {
        $this->auth->authenticate($request, Rol::Root);
        $id = InputValidator::positiveIdParam($params['id'] ?? '', 'id');
        $token = $this->apiKeys->update($id, $request->body);
        JsonResponse::ok(['token' => $token], 200, $this->corsOrigin);
    }
}
