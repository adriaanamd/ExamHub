<?php

declare(strict_types=1);

namespace ExamHub\Integrity\Modules\Violations\Domain;

final readonly class ViolationType
{
    public const ALLOWED = ['tab_switch', 'window_blur', 'right_click', 'auto_submitted'];

    private function __construct(public string $value)
    {
    }

    public static function normalize(string $raw): self
    {
        $candidate = trim($raw);
        if (!in_array($candidate, self::ALLOWED, true)) {
            $candidate = 'tab_switch';
        }

        return new self($candidate);
    }

    public function isAutoSubmitted(): bool
    {
        return $this->value === 'auto_submitted';
    }
}
