<?php

declare(strict_types=1);

namespace ExamHub\Assessment\Modules\Results\Domain\Events;

use ExamHub\SharedKernel\Events\DomainEvent;

final readonly class AttemptSubmitted implements DomainEvent
{
    public function __construct(
        public string $submissionId,
        public string $examId,
        public string $studentId,
        public string $status,
        public ?float $totalScore,
        public string $occurredAt,
    ) {
    }

    public function eventName(): string
    {
        return 'assessment.attempt.submitted';
    }

    public function occurredAt(): string
    {
        return $this->occurredAt;
    }

    public function payload(): array
    {
        return [
            'submissionId' => $this->submissionId,
            'examId' => $this->examId,
            'studentId' => $this->studentId,
            'status' => $this->status,
            'totalScore' => $this->totalScore,
        ];
    }
}
