<?php

declare(strict_types=1);

namespace ExamHub\Identity\Modules\Auth\Domain\Events;

use ExamHub\SharedKernel\Events\DomainEvent;

final readonly class UserAuthenticated implements DomainEvent
{
    public function __construct(
        public string $userId,
        public string $role,
        public string $occurredAt,
    ) {
    }

    public function eventName(): string
    {
        return 'identity.user.authenticated';
    }

    public function occurredAt(): string
    {
        return $this->occurredAt;
    }

    public function payload(): array
    {
        return ['userId' => $this->userId, 'role' => $this->role];
    }
}
