<?php

declare(strict_types=1);

namespace ExamHub\Integrity\Modules\Violations\Domain;

use ExamHub\SharedKernel\Support\ApiException;

final readonly class ViolationOutcome
{
    public const ALLOWED = ['pending', 'dismissed', 'warned', 'score_penalized', 'invalidated'];

    private function __construct(public string $value)
    {
    }

    public static function fromString(string $raw): self
    {
        $candidate = trim($raw);
        if (!in_array($candidate, self::ALLOWED, true)) {
            throw new ApiException(422, 'Invalid outcome. Allowed: ' . implode(', ', self::ALLOWED));
        }

        return new self($candidate);
    }
}
