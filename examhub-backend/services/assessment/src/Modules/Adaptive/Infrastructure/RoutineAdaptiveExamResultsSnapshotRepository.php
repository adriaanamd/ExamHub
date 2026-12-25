<?php

declare(strict_types=1);

namespace ExamHub\Assessment\Modules\Adaptive\Infrastructure;

use ExamHub\Assessment\Modules\Adaptive\Domain\AdaptiveExamResultsSnapshotRepository;
use ExamHub\SharedKernel\Database\RoutineGateway;

final class RoutineAdaptiveExamResultsSnapshotRepository implements AdaptiveExamResultsSnapshotRepository
{
    public function __construct(private RoutineGateway $gateway)
    {
    }

    public function findForOwner(string $examId, string $userId, string $role): array
    {
        return $this->gateway->call('sp_adaptive_exam_results_snapshot_for_owner', [$examId, $userId, $role]);
    }

    public function releaseCompletedResultsForOwner(string $examId, string $userId, string $role): array
    {
        $row = $this->gateway->call('sp_adaptive_exam_results_release_for_teacher', [$examId, $role, $userId])[0] ?? [];
        return [
            'outcome' => (string) ($row['outcome'] ?? 'invalid_request'),
            'releasedCount' => (int) ($row['releasedCount'] ?? 0),
        ];
    }
}
