<?php

declare(strict_types=1);

namespace ExamHub\Analytics\Modules\Psychometrics\Domain;

final class RaschItem
{
    public function probability(float $ability, float $difficulty): float
    {
        if (!is_finite($ability) || !is_finite($difficulty)) {
            throw new \InvalidArgumentException('Ability and difficulty must be finite.');
        }
        return LogisticPrimitives::sigmoid($ability - $difficulty);
    }

    public function discrimination(): float
    {
        return 1.0;
    }
}
