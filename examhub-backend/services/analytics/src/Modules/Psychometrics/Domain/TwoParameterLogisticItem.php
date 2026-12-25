<?php

declare(strict_types=1);

namespace ExamHub\Analytics\Modules\Psychometrics\Domain;

final class TwoParameterLogisticItem
{
    public function __construct(
        private float $minimumDiscrimination = 0.05,
        private float $maximumDiscrimination = 5.0,
    ) {
        if (!is_finite($minimumDiscrimination) || !is_finite($maximumDiscrimination)
            || $minimumDiscrimination <= 0.0 || $maximumDiscrimination < $minimumDiscrimination) {
            throw new \InvalidArgumentException('Discrimination bounds must be finite, positive and ordered.');
        }
    }

    public function probability(float $ability, float $difficulty, float $discrimination): float
    {
        if (!is_finite($ability) || !is_finite($difficulty)
            || !is_finite($discrimination) || $discrimination < $this->minimumDiscrimination
            || $discrimination > $this->maximumDiscrimination) {
            throw new \InvalidArgumentException('2PL parameters are outside configured finite bounds.');
        }
        return LogisticPrimitives::sigmoid($discrimination * ($ability - $difficulty));
    }
}
