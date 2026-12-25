<?php

declare(strict_types=1);

namespace ExamHub\Assessment\Modules\Adaptive\Presentation;

use ExamHub\Assessment\Modules\Adaptive\Application\AdaptiveConfigurationService;
use ExamHub\Assessment\Modules\Adaptive\Application\AdaptiveExamCatalogService;
use ExamHub\Assessment\Modules\Adaptive\Application\AdaptiveSessionStartService;
use ExamHub\SharedKernel\Http\Request;

final class AdaptiveExamController
{
    public function __construct(
        private AdaptiveConfigurationService $configurationService,
        private AdaptiveExamCatalogService $catalogService,
        private AdaptiveSessionStartService $sessionStartService,
    ) {
    }

    /** @param array<string, string> $params @param array<string, mixed> $user @return array{status: int, data: array<string, mixed>} */
    public function getConfiguration(array $params, array $user): array
    {
        return ['status' => 200, 'data' => $this->configurationService->getForUser($user, (string) ($params['id'] ?? ''))];
    }

    /** @param array<string, string> $params @param array<string, mixed> $user @return array{status: int, data: array<string, mixed>} */
    public function saveConfiguration(Request $request, array $params, array $user): array
    {
        return ['status' => 200, 'data' => $this->configurationService->saveDraft($user, (string) ($params['id'] ?? ''), $request->body)];
    }

    /** @param array<string, string> $params @param array<string, mixed> $user @return array{status: int, data: array<string, mixed>} */
    public function publishConfiguration(array $params, array $user): array
    {
        return ['status' => 200, 'data' => $this->configurationService->publish($user, (string) ($params['id'] ?? ''))];
    }

    /** @param array<string, mixed> $user @return array{status: int, data: array<string, mixed>} */
    public function startSession(Request $request, array $user): array
    {
        $session = $this->sessionStartService->start($user, (string) ($request->body['examId'] ?? ''));
        return ['status' => 201, 'data' => [
            'sessionId' => (string) ($session['sessionId'] ?? ''),
            'examId' => (string) ($session['examId'] ?? ''),
            'state' => (string) ($session['state'] ?? ''),
            'startedAt' => $session['startedAt'] ?? null,
            'deadlineAt' => $session['deadlineAt'] ?? null,
        ]];
    }

    /** @param array<string, mixed> $user @return array{status: int, data: array<int, array<string, mixed>>} */
    public function listForStudent(array $user): array
    {
        return ['status' => 200, 'data' => $this->catalogService->listForStudent($user)];
    }
}
