<?php

declare(strict_types=1);

namespace ExamHub\Assessment\Modules\Adaptive\Domain;

interface AdaptiveSessionStartRepository
{
    /** @return array<string, mixed>|null Existing active/completed attempt is returned idempotently. */
    public function start(string $sessionId, string $examId, string $studentId): ?array;
}
