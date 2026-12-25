<?php

declare(strict_types=1);

namespace ExamHub\Analytics\Modules\Psychometrics\Domain;

final class ThreeParameterLogisticItem
{
    public function __construct(
        private float $minimumDiscrimination = 0.05,
        private float $maximumDiscrimination = 5.0,
        private float $minimumGuessing = 0.0,
        private float $maximumGuessing = 0.35,
    ) {
        if (!is_finite($minimumDiscrimination) || !is_finite($maximumDiscrimination)
            || $minimumDiscrimination <= 0.0 || $maximumDiscrimination < $minimumDiscrimination
            || !is_finite($minimumGuessing) || !is_finite($maximumGuessing)
            || $minimumGuessing < 0.0 || $maximumGuessing >= 1.0 || $maximumGuessing < $minimumGuessing) {
            throw new \InvalidArgumentException('3PL parameter bounds are invalid.');
        }
    }

    public function probability(float $ability, float $difficulty, float $discrimination, float $guessing): float
    {
        if (!is_finite($ability) || !is_finite($difficulty)
            || !is_finite($discrimination) || $discrimination < $this->minimumDiscrimination
            || $discrimination > $this->maximumDiscrimination
            || !is_finite($guessing) || $guessing < $this->minimumGuessing
            || $guessing > $this->maximumGuessing) {
            throw new \InvalidArgumentException('3PL parameters are outside configured finite bounds.');
        }
        return $guessing + (1.0 - $guessing)
            * LogisticPrimitives::sigmoid($discrimination * ($ability - $difficulty));
    }
}
