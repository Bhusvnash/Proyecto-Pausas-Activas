<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Enums\Rol;
use App\Http\HttpException;
use App\Http\InputValidator;
use App\Http\JsonResponse;
use App\Http\Request;
use App\Services\AuthService;
use App\Services\DispositivoService;

final class DispositivoController
{
    public function __construct(
        private readonly AuthService $auth,
        private readonly DispositivoService $dispositivos,
        private readonly string $executablePath,
        private readonly string $corsOrigin,
    ) {}

    public function activate(Request $request): void
    {
        $result = $this->dispositivos->activate($request->header('x-api-key'), $request->body);
        JsonResponse::ok($result, 200, $this->corsOrigin);
    }

    public function heartbeat(Request $request): void
    {
        $result = $this->dispositivos->heartbeat($request->header('x-api-key'), $request->body);
        JsonResponse::ok($result, 200, $this->corsOrigin);
    }

    /**
     * @param array<string, string> $params
     */
    public function reportDelivery(Request $request, array $params): void
    {
        $entregaId = InputValidator::positiveIdParam($params['id'] ?? '', 'id');
        $this->dispositivos->reportDeliveryStatus($request->header('x-api-key'), $entregaId, $request->body);
        JsonResponse::ok(['message' => 'Estado actualizado.'], 200, $this->corsOrigin);
    }

    public function index(Request $request): void
    {
        $user = $this->auth->authenticate($request, Rol::Root, Rol::Administrador, Rol::Empleado);
        $reqEmpresaId = isset($request->query['empresa_id']) && is_numeric($request->query['empresa_id'])
            ? (int) $request->query['empresa_id']
            : null;
        $empresaId = $this->auth->resolveEmpresaId($user, $reqEmpresaId);

        $rows = $this->dispositivos->listByEmpresa($user, $empresaId);
        if ($user->rol === Rol::Empleado) {
            // RF-FE-13: Ocultar parámetros técnicos de red al rol Empleado
            $rows = array_map(static function (array $row): array {
                unset($row['ip_local'], $row['huella_dispositivo']);
                return $row;
            }, $rows);
        }

        JsonResponse::ok(['dispositivos' => $rows], 200, $this->corsOrigin);
    }

    /**
     * @param array<string, string> $params
     */
    public function destroy(Request $request, array $params): void
    {
        $user = $this->auth->authenticate($request, Rol::Root, Rol::Administrador);
        $id = InputValidator::positiveIdParam($params['id'] ?? '', 'id');
        $reqEmpresaId = isset($request->query['empresa_id']) && is_numeric($request->query['empresa_id'])
            ? (int) $request->query['empresa_id']
            : null;
        $empresaId = $this->auth->resolveEmpresaId($user, $reqEmpresaId);

        $this->dispositivos->releaseDevice($empresaId, $id);
        JsonResponse::ok(['message' => 'Dispositivo desvinculado y cupo liberado.'], 200, $this->corsOrigin);
    }

    public function forcePause(Request $request): void
    {
        $user = $this->auth->authenticate($request, Rol::Root, Rol::Administrador);
        $reqEmpresaId = isset($request->body['empresa_id']) && is_numeric($request->body['empresa_id'])
            ? (int) $request->body['empresa_id']
            : null;
        $empresaId = $this->auth->resolveEmpresaId($user, $reqEmpresaId);

        $affected = $this->dispositivos->forcePause($empresaId, $request->body);
        JsonResponse::ok(['dispositivos_notificados' => $affected], 200, $this->corsOrigin);
    }

    public function downloadExecutable(Request $request): void
    {
        $this->auth->authenticate($request, Rol::Root, Rol::Administrador);
        if (!is_file($this->executablePath)) {
            throw new HttpException(404, 'Ejecutable no disponible en el servidor.');
        }

        if (!headers_sent()) {
            header('Content-Type: application/octet-stream');
            header('Content-Disposition: attachment; filename="PausasActivas.exe"');
            header('Content-Length: ' . (string) filesize($this->executablePath));
            header('Access-Control-Allow-Origin: ' . $this->corsOrigin);
        }
        readfile($this->executablePath);
    }
}
