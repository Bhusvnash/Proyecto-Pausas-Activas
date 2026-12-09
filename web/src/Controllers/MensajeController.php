<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Enums\Rol;
use App\Http\JsonResponse;
use App\Http\Request;
use App\Http\ValidationException;
use App\Services\AuthService;
use App\Services\MensajeService;

final class MensajeController
{
    public function __construct(
        private readonly AuthService $auth,
        private readonly MensajeService $mensajes,
        private readonly string $corsOrigin,
    ) {}

    public function index(Request $request): void
    {
        $user = $this->auth->authenticate($request, Rol::Root, Rol::Administrador, Rol::Empleado);
        $reqEmpresaId = isset($request->query['empresa_id']) && is_numeric($request->query['empresa_id'])
            ? (int) $request->query['empresa_id']
            : null;
        $empresaId = $this->auth->resolveEmpresaId($user, $reqEmpresaId);

        JsonResponse::ok(['mensajes' => $this->mensajes->list($empresaId)], 200, $this->corsOrigin);
    }

    public function store(Request $request): void
    {
        $user = $this->auth->authenticate($request, Rol::Root, Rol::Administrador, Rol::Empleado);
        $reqEmpresaId = isset($request->body['empresa_id']) && is_numeric($request->body['empresa_id'])
            ? (int) $request->body['empresa_id']
            : null;
        $empresaId = $this->auth->resolveEmpresaId($user, $reqEmpresaId);

        $result = $this->mensajes->create($user, $empresaId, $request->body);
        JsonResponse::ok($result, 201, $this->corsOrigin);
    }

    public function uploadImagen(Request $request): void
    {
        $user = $this->auth->authenticate($request, Rol::Root, Rol::Administrador, Rol::Empleado);
        $reqEmpresaId = isset($request->body['empresa_id']) && is_numeric($request->body['empresa_id'])
            ? (int) $request->body['empresa_id']
            : null;
        $empresaId = $this->auth->resolveEmpresaId($user, $reqEmpresaId);

        $file = $request->files['imagen'] ?? null;
        if (!is_array($file)) {
            throw new ValidationException(['imagen' => 'Debe enviar el archivo en el campo imagen.']);
        }

        $url = $this->mensajes->uploadImage($empresaId, $file);
        JsonResponse::ok(['imagen_url' => $url], 201, $this->corsOrigin);
    }
}
