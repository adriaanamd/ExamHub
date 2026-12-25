<?php

declare(strict_types=1);

namespace ExamHub\Assessment\Modules\Adaptive\Domain;

interface AbilityEstimatorPort
{
    /** @return array{ability: float, variance: float} */
    public function estimate(array $responses, array $items, string $method, array $prior): array;
}
