<?php

declare(strict_types=1);

namespace ExamHub\Integrity\Modules\Violations\Domain;

interface ViolationRepository
{
    /**
     * @return array<string, mixed>
     */
    public function record(string $examId, string $studentId, ViolationType $type, ?string $details): array;

    /**
     * @return array<int, array<string, mixed>>
     */
    public function listByExam(string $examId): array;
}
