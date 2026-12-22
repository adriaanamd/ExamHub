<?php

declare(strict_types=1);

namespace ExamHub\Integrity\Modules\Violations\Domain\Events;

use ExamHub\SharedKernel\Events\DomainEvent;

final readonly class ViolationRecorded implements DomainEvent
{
    public function __construct(
        public string $examId,
        public string $studentId,
        public string $type,
        public string $occurredAt,
    ) {
    }

    public function eventName(): string
    {
        return 'integrity.violation.recorded';
    }

    public function occurredAt(): string
    {
        return $this->occurredAt;
    }

    public function payload(): array
    {
        return [
            'examId' => $this->examId,
            'studentId' => $this->studentId,
            'type' => $this->type,
        ];
    }
}
