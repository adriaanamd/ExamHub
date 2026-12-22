<?php

declare(strict_types=1);

namespace ExamHub\Identity\Modules\Users\Presentation;

use ExamHub\Identity\Modules\Users\Application\ProfileService;
use ExamHub\SharedKernel\Http\Request;

final class ProfileController
{
    public function __construct(private ProfileService $profileService)
    {
    }

    /**
     * @param array<string, mixed> $authUser
     * @return array{status: int, data: array<string, mixed>}
     */
    public function getProfile(array $authUser): array
    {
        return ['status' => 200, 'data' => $this->profileService->getProfile((string) ($authUser['id'] ?? ''))];
    }

    /**
     * @param array<string, mixed> $authUser
     * @return array{status: int, data: array<string, mixed>}
     */
    public function updateProfile(Request $request, array $authUser): array
    {
        return ['status' => 200, 'data' => $this->profileService->updateProfile((string) ($authUser['id'] ?? ''), $request->body)];
    }
}
