<?php

declare(strict_types=1);

namespace ExamHub\Analytics\Modules\Psychometrics\Domain;

final class GaussianQuadrature
{
    /**
     * Five-point Gauss-Hermite integration for N(mean, standardDeviation^2).
     *
     * @return array<int, array{ability: float, weight: float}>
     */
    public function normalPrior(float $mean = 0.0, float $standardDeviation = 1.0): array
    {
        if (!is_finite($mean) || !is_finite($standardDeviation) || $standardDeviation <= 0.0) {
            throw new \InvalidArgumentException('Normal prior parameters must be finite and SD positive.');
        }
        $nodes = [-2.8569700138728056, -1.355626179974266, 0.0, 1.355626179974266, 2.8569700138728056];
        $weights = [0.0112574113277207, 0.222075922005613, 0.533333333333333, 0.222075922005613, 0.0112574113277207];
        $result = [];
        foreach ($nodes as $index => $node) {
            $result[] = [
                'ability' => $mean + $standardDeviation * $node,
                'weight' => $weights[$index],
            ];
        }
        return $result;
    }
}
