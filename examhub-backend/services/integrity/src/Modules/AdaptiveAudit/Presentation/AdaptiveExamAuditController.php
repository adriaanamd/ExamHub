<?php

declare(strict_types=1);

namespace ExamHub\Integrity\Modules\AdaptiveAudit\Presentation;

use ExamHub\Integrity\Modules\AdaptiveAudit\Application\AdaptiveExamAuditService;
use ExamHub\SharedKernel\Http\Request;

final class AdaptiveExamAuditController
{
    public function __construct(private AdaptiveExamAuditService $service)
    {
    }

    /** @return array{status: int, data: array<string, mixed>} */
    public function record(Request $request): array
    {
        return ['status' => 202, 'data' => $this->service->record($request->body)];
    }

    /** @param array<string, string> $params @return array{status: int, data: array<int, array<string, mixed>>} */
    public function listSession(array $params): array
    {
        return ['status' => 200, 'data' => $this->service->listBySession((string) ($params['id'] ?? ''))];
    }
}
