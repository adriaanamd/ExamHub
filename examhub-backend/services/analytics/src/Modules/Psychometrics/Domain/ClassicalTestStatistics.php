<?php

declare(strict_types=1);

namespace ExamHub\Analytics\Modules\Psychometrics\Domain;

final class ClassicalTestStatistics
{
    /**
     * @param array<int, array<string, int|null>> $attempts item id => 0/1/null
     * @return array{attemptN: int, itemN: int, mean: ?float, median: ?float, variance: ?float, standardDeviation: ?float, kr20: ?float, cronbachAlpha: ?float, sem: ?float, missingPolicy: string, warning: ?string}
     */
    public function calculate(array $attempts, string $missingPolicy = 'exclude_attempt'): array
    {
        if (!in_array($missingPolicy, ['exclude_attempt', 'incorrect'], true)) {
            throw new \InvalidArgumentException('Missing policy must be exclude_attempt or incorrect.');
        }
        $rows = [];
        $itemIds = [];
        foreach ($attempts as $attempt) {
            $row = [];
            foreach ($attempt as $itemId => $value) {
                $itemIds[(string) $itemId] = true;
                if ($value !== null && $value !== 0 && $value !== 1) {
                    throw new \InvalidArgumentException('Response values must be 0, 1 or null.');
                }
                $row[(string) $itemId] = $value;
            }
            $rows[] = $row;
        }
        $itemKeys = array_keys($itemIds);
        $scored = [];
        foreach ($rows as $row) {
            $scores = [];
            $complete = true;
            foreach ($itemKeys as $itemId) {
                if (!array_key_exists($itemId, $row) || $row[$itemId] === null) {
                    $complete = false;
                    $scores[$itemId] = 0;
                } else {
                    $scores[$itemId] = $row[$itemId];
                }
            }
            if ($missingPolicy === 'incorrect' || $complete) {
                $scored[] = $scores;
            }
        }

        $n = count($scored);
        $k = count($itemKeys);
        $totalScores = array_map(static fn (array $row): int => array_sum($row), $scored);
        $mean = $n > 0 ? array_sum($totalScores) / $n : null;
        $sorted = $totalScores;
        sort($sorted, SORT_NUMERIC);
        $median = $n > 0 ? ($n % 2 === 1
            ? (float) $sorted[intdiv($n, 2)]
            : ($sorted[$n / 2 - 1] + $sorted[$n / 2]) / 2.0) : null;
        $variance = $n > 1 ? $this->sampleVariance($totalScores) : null;
        $sd = $variance !== null ? sqrt($variance) : null;
        $sumItemVariances = 0.0;
        $sumPQ = 0.0;
        if ($n > 1) {
            foreach ($itemKeys as $itemId) {
                $values = array_map(static fn (array $row): int => $row[$itemId], $scored);
                $p = array_sum($values) / $n;
                $sumItemVariances += $this->sampleVariance($values);
                $sumPQ += $p * (1.0 - $p);
            }
        }
        $alpha = $k > 1 && $variance !== null && $variance > 0.0
            ? ($k / ($k - 1.0)) * (1.0 - $sumItemVariances / $variance)
            : null;
        $populationTotalVariance = $n > 1 && $variance !== null ? $variance * ($n - 1.0) / $n : null;
        $kr20 = $k > 1 && $populationTotalVariance !== null && $populationTotalVariance > 0.0
            ? ($k / ($k - 1.0)) * (1.0 - $sumPQ / $populationTotalVariance)
            : null;
        $warning = $n < 2 ? 'At least two scored attempts are required for variance and reliability.' : null;
        if ($variance === 0.0) {
            $warning = 'Reliability is undefined because total-score variance is zero.';
            $alpha = null;
            $kr20 = null;
        }
        if ($alpha !== null && ($alpha < 0.0 || $alpha > 1.0)) {
            $warning = 'Cronbach alpha is outside [0, 1]; SEM is not reported.';
        }
        $sem = $alpha !== null && $sd !== null && $alpha >= 0.0 && $alpha <= 1.0
            ? $sd * sqrt(1.0 - $alpha)
            : null;

        return [
            'attemptN' => $n,
            'itemN' => $k,
            'mean' => $mean,
            'median' => $median,
            'variance' => $variance,
            'standardDeviation' => $sd,
            'kr20' => $kr20,
            'cronbachAlpha' => $alpha,
            'sem' => $sem,
            'missingPolicy' => $missingPolicy,
            'warning' => $warning,
        ];
    }

    /** @param array<int, int|float> $values */
    private function sampleVariance(array $values): float
    {
        $n = count($values);
        if ($n < 2) {
            return 0.0;
        }
        $mean = array_sum($values) / $n;
        $sum = 0.0;
        foreach ($values as $value) {
            $sum += ((float) $value - $mean) ** 2;
        }
        return $sum / ($n - 1);
    }
}
