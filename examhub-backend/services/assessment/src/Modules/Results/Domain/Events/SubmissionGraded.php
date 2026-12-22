<?php

declare(strict_types=1);

namespace ExamHub\Assessment\Modules\Results\Domain\Events;

use ExamHub\SharedKernel\Events\DomainEvent;

final readonly class SubmissionGraded implements DomainEvent
{
    public function __construct(
        public string $submissionId,
        public float $totalScore,
        public float $percentage,
        public string $grade,
        public string $occurredAt,
    ) {
    }

    public function eventName(): string
    {
        return 'assessment.submission.graded';
    }

    public function occurredAt(): string
    {
        return $this->occurredAt;
    }

    public function payload(): array
    {
        return [
            'submissionId' => $this->submissionId,
            'totalScore' => $this->totalScore,
            'percentage' => $this->percentage,
            'grade' => $this->grade,
        ];
    }
}
