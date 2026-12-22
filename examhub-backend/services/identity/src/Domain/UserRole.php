<?php

declare(strict_types=1);

namespace ExamHub\Identity\Domain;

use ExamHub\SharedKernel\Support\ApiException;

final readonly class UserRole
{
    public const ALLOWED = ['student', 'teacher', 'admin'];

    private function __construct(public string $value)
    {
    }

    public static function fromString(string $raw): self
    {
        $candidate = trim($raw);
        if (!in_array($candidate, self::ALLOWED, true)) {
            throw new ApiException(422, 'Invalid role.');
        }

        return new self($candidate);
    }

    public function assertAllowedForPublicRegistration(): void
    {
        if ($this->value === 'admin') {
            throw new ApiException(403, 'Public registration for admin role is not allowed.');
        }
    }
}
