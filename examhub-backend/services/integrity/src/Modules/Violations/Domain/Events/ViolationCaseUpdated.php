<?php

declare(strict_types=1);

namespace ExamHub\Integrity\Modules\Violations\Domain\Events;

use ExamHub\SharedKernel\Events\DomainEvent;

final readonly class ViolationCaseUpdated implements DomainEvent
{
    public function __construct(
        public string $caseId,
        public string $examId,
        public string $studentId,
        public string $severity,
        public string $outcome,
        public string $reviewedBy,
        public string $occurredAt,
    ) {
    }

    public function eventName(): string
    {
        return 'integrity.violation_case.updated';
    }

    public function occurredAt(): string
    {
        return $this->occurredAt;
    }

    public function payload(): array
    {
        return [
            'caseId' => $this->caseId,
            'examId' => $this->examId,
            'studentId' => $this->studentId,
            'severity' => $this->severity,
            'outcome' => $this->outcome,
            'reviewedBy' => $this->reviewedBy,
        ];
    }
}
