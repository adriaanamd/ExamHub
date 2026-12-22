<?php

declare(strict_types=1);

namespace ExamHub\Identity\Presentation;

use ExamHub\Identity\Application\AuthService;
use ExamHub\Identity\Application\UserService;
use ExamHub\SharedKernel\Http\Request;

final class InternalIdentityController
{
    public function __construct(
        private AuthService $authService,
        private UserService $userService,
    ) {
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

    /**
     * @param array<string, string> $params
     * @return array{status: int, data: array<string, mixed>}
     */
    public function findUser(array $params): array
    {
        $userId = (string) ($params['id'] ?? '');
        $user = $this->userService->findUserSummaryById($userId);
        if ($user === null) {
            return ['status' => 404, 'data' => ['error' => 'User not found.']];
        }

        return ['status' => 200, 'data' => ['user' => $user]];
    }
}
