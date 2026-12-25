<?php

declare(strict_types=1);

namespace ExamHub\Analytics\Modules\Psychometrics\Domain;

interface CalibrationRunner
{
    /** @param array<string, mixed> $payload @return array<string, mixed> */
    public function fit(array $payload, ?callable $heartbeat = null): array;
}
