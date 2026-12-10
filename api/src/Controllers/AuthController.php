<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Http\JsonResponse;
use App\Http\Request;
use App\Services\AuthService;

final class AuthController
{
    public function __construct(
        private readonly AuthService $auth,
        private readonly string $corsOrigin,
    ) {}

    public function login(Request $request): void
    {
        $result = $this->auth->login($request->body);
        JsonResponse::ok($result, 200, $this->corsOrigin);
    }

    public function logout(Request $request): void
    {
        $this->auth->logout($request);
        JsonResponse::ok(['message' => 'Sesión cerrada.'], 200, $this->corsOrigin);
    }

    public function me(Request $request): void
    {
        $user = $this->auth->authenticate($request);
        JsonResponse::ok(['usuario' => $user->toArray()], 200, $this->corsOrigin);
    }
}
