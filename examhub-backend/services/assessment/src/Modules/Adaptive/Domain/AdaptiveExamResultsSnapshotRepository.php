<?php

declare(strict_types=1);

namespace ExamHub\Assessment\Modules\Adaptive\Domain;

interface AdaptiveExamResultsSnapshotRepository
{
    /** @return array<int, array<string, mixed>> Owner-scoped session and final-result rows without student identifiers. */
    public function findForOwner(string $examId, string $userId, string $role): array;

    /** @return array{outcome: string, releasedCount: int} */
    public function releaseCompletedResultsForOwner(string $examId, string $userId, string $role): array;
}
