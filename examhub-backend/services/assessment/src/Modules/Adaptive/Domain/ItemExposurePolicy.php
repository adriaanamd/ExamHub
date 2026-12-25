<?php

declare(strict_types=1);

namespace ExamHub\Assessment\Modules\Adaptive\Domain;

final class ItemExposurePolicy
{
    public function canReserve(int $administrations, int $activeReservations, int $maximumAdministrations): bool
    {
        if ($administrations < 0 || $activeReservations < 0 || $maximumAdministrations < 1) {
            throw new \InvalidArgumentException('Exposure counters and cap must be nonnegative, with a positive cap.');
        }
        return $administrations + $activeReservations < $maximumAdministrations;
    }

    public function exposureRate(int $eligibleSessions, int $administrations): ?float
    {
        if ($eligibleSessions < 0 || $administrations < 0 || $administrations > $eligibleSessions) {
            throw new \InvalidArgumentException('Exposure counters are inconsistent.');
        }
        return $eligibleSessions === 0 ? null : $administrations / $eligibleSessions;
    }

    public function penalizedInformation(float $information, float $exposureRate, float $penaltyStrength): float
    {
        if (!is_finite($information) || $information < 0.0
            || !is_finite($exposureRate) || $exposureRate < 0.0 || $exposureRate > 1.0
            || !is_finite($penaltyStrength) || $penaltyStrength < 0.0) {
            throw new \InvalidArgumentException('Exposure ranking inputs are invalid.');
        }
        return $information / (1.0 + $penaltyStrength * $exposureRate);
    }
}
