<?php

declare(strict_types=1);

namespace ExamHub\Integrity\Modules\AdaptiveAudit\Domain;

interface AdaptiveExamAuditRepository
{
    /** @param array<string, mixed> $event @return array{status: string} */
    public function record(array $event): array;

    /** @return array<int, array<string, mixed>> */
    public function findBySession(string $sessionId): array;
}
