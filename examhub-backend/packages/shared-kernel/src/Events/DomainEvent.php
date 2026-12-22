<?php

declare(strict_types=1);

namespace ExamHub\SharedKernel\Events;

interface DomainEvent
{
    public function eventName(): string;

    public function occurredAt(): string;

    /**
     * @return array<string, mixed>
     */
    public function payload(): array;
}
