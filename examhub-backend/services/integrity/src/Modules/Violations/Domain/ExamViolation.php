<?php

declare(strict_types=1);

namespace ExamHub\Integrity\Modules\Violations\Domain;

final readonly class ExamViolation
{
    public function __construct(
        public string $id,
        public string $examId,
        public string $studentId,
        public ViolationType $type,
        public ?string $details,
        public ?string $createdAt = null,
    ) {
    }
}
