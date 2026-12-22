<?php

declare(strict_types=1);

namespace ExamHub\Integrity\Modules\Violations\Domain;

use ExamHub\SharedKernel\Support\ApiException;

final readonly class ViolationSeverity
{
    public const ALLOWED = ['low', 'medium', 'high', 'critical'];

    private function __construct(public string $value)
    {
    }

    public static function fromString(string $raw): self
    {
        $candidate = trim($raw);
        if (!in_array($candidate, self::ALLOWED, true)) {
            throw new ApiException(422, 'Invalid severity. Allowed: ' . implode(', ', self::ALLOWED));
        }

        return new self($candidate);
    }
}
