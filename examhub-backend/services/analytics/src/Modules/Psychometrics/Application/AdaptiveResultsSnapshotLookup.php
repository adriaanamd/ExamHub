<?php

declare(strict_types=1);

namespace ExamHub\Analytics\Modules\Psychometrics\Application;

interface AdaptiveResultsSnapshotLookup
{
    /** @param array<string, mixed> $user @return array<string, mixed> De-identified session/result snapshot. */
    public function getForOwner(array $user, string $examId, string $correlationId): array;
}
