<?php

declare(strict_types=1);

namespace ExamHub\Identity\Modules\Users\Presentation;

use ExamHub\Identity\Modules\Users\Application\UserService;

final class InternalUsersController
{
    public function __construct(private UserService $userService)
    {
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
