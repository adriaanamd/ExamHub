<?php

declare(strict_types=1);

namespace ExamHub\Identity\Modules\Users\Presentation;

use ExamHub\Identity\Modules\Users\Application\UserService;
use ExamHub\SharedKernel\Http\Request;

final class UsersController
{
    public function __construct(private UserService $userService)
    {
    }

    /**
     * @return array{status: int, data: array<int, array<string, mixed>>}
     */
    public function getUsers(): array
    {
        return ['status' => 200, 'data' => $this->userService->getUsers()];
    }

    /**
     * @return array{status: int, data: array<string, mixed>}
     */
    public function createUser(Request $request): array
    {
        return ['status' => 201, 'data' => $this->userService->createUser($request->body)];
    }

    /**
     * @param array<string, string> $params
     * @return array{status: int, data: array<string, mixed>}
     */
    public function updateUser(Request $request, array $params): array
    {
        return ['status' => 200, 'data' => $this->userService->updateUser((string) ($params['id'] ?? ''), $request->body)];
    }

    /**
     * @param array<string, string> $params
     * @return array{status: int, data: array<string, mixed>}
     */
    public function deleteUser(array $params): array
    {
        $this->userService->deleteUser((string) ($params['id'] ?? ''));
        return ['status' => 200, 'data' => ['success' => true]];
    }
}
