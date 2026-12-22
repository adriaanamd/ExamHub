<?php

declare(strict_types=1);

namespace ExamHub\Identity\Modules\Auth\Presentation;

use ExamHub\Identity\Modules\Auth\Application\AuthService;
use ExamHub\SharedKernel\Http\Request;

final class InternalAuthController
{
    public function __construct(private AuthService $authService)
    {
    }

    /**
     * @return array{status: int, data: array<string, mixed>}
     */
    public function introspect(Request $request): array
    {
        $token = trim((string) ($request->body['token'] ?? ($request->bearerToken() ?? '')));
        if ($token === '') {
            return ['status' => 200, 'data' => ['active' => false]];
        }

        $user = $this->authService->authenticateFromToken($token);
        if (!is_array($user)) {
            return ['status' => 200, 'data' => ['active' => false]];
        }

        return [
            'status' => 200,
            'data' => [
                'active' => true,
                'user' => $user,
            ],
        ];
    }
}
