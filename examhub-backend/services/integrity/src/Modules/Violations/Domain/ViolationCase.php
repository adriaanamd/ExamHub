<?php

declare(strict_types=1);

namespace ExamHub\Integrity\Modules\Violations\Domain;

final readonly class ViolationCase
{
    public function __construct(
        public string $id,
        public string $examId,
        public string $studentId,
        public ViolationSeverity $severity,
        public ViolationOutcome $outcome,
        public ?string $notes,
        public string $reviewedBy,
    ) {
    }
}
