<?php

declare(strict_types=1);

namespace ExamHub\Assessment\Modules\Adaptive\Domain;

interface AdaptiveFinalizationRepository
{
    /** @param array<string, mixed> $result @return array{status: string, result?: array<string, mixed>} */
    public function finalize(string $sessionId, string $studentId, string $stoppingReason, array $result): array;

    public function releaseImmediately(string $sessionId, string $studentId): bool;

    /** @return array<string, mixed>|null */
    public function getForStudent(string $sessionId, string $studentId): ?array;
}
