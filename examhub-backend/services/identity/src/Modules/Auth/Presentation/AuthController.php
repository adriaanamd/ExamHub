<?php

declare(strict_types=1);

namespace ExamHub\Identity\Modules\Auth\Presentation;

use ExamHub\Identity\Modules\Auth\Application\AuthService;
use ExamHub\SharedKernel\Http\Request;

final class AuthController
{
    public function __construct(private AuthService $authService)
    {
    }

    /**
     * @return array{status: int, data: array<string, mixed>}
     */
    public function register(Request $request): array
    {
        return ['status' => 201, 'data' => $this->authService->register($request->body)];
    }

    /**
     * @return array{status: int, data: array<string, mixed>}
     */
    public function login(Request $request): array
    {
        return ['status' => 200, 'data' => $this->authService->login($request->body)];
    }

    /**
     * @return array{status: int, data: array<string, mixed>}
     */
    public function logout(Request $request): array
    {
        $this->authService->logout($request->bearerToken());
        return ['status' => 200, 'data' => ['success' => true]];
    }
}
