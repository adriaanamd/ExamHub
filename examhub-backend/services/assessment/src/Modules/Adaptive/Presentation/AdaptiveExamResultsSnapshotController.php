<?php

declare(strict_types=1);

namespace ExamHub\Assessment\Modules\Adaptive\Presentation;

use ExamHub\Assessment\Modules\Adaptive\Application\AdaptiveExamResultsSnapshotService;
use ExamHub\SharedKernel\Http\Request;

final class AdaptiveExamResultsSnapshotController
{
    public function __construct(private AdaptiveExamResultsSnapshotService $service)
    {
    }

    /** @param array<string, string> $params @return array{status: int, data: array<string, mixed>} */
    public function getForOwner(Request $request, array $params): array
    {
        return ['status' => 200, 'data' => $this->service->getForOwner([
            'id' => (string) ($request->body['userId'] ?? ''),
            'role' => (string) ($request->body['role'] ?? ''),
        ], (string) ($params['id'] ?? ''))];
    }
}
