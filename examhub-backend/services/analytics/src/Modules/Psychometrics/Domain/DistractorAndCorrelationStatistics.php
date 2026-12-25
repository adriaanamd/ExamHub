<?php

declare(strict_types=1);

namespace ExamHub\Analytics\Modules\Psychometrics\Domain;

final class DistractorAndCorrelationStatistics
{
    /**
     * @param array<int, array{option: ?string, correct: bool, totalScore: float|int}> $responses
     * @param array<int, string> $options
     * @return array{validN: int, omittedN: int, omissionRate: ?float, options: array<int, array{option: string, count: int, frequency: ?float}>, correctedPointBiserial: ?float}
     */
    public function calculate(array $responses, array $options): array
    {
        $counts = [];
        foreach ($options as $option) {
            $key = trim($option);
            if ($key !== '') {
                $counts[$key] = 0;
            }
        }
        $valid = [];
        $omitted = 0;
        foreach ($responses as $response) {
            if (!is_bool($response['correct'] ?? null) || !is_numeric($response['totalScore'] ?? null)) {
                continue;
            }
            $totalScore = (float) $response['totalScore'];
            if (!is_finite($totalScore)) {
                continue;
            }
            $option = is_string($response['option'] ?? null) ? trim($response['option']) : '';
            if ($option === '') {
                $omitted++;
            } else {
                $counts[$option] = (int) ($counts[$option] ?? 0) + 1;
            }
            $valid[] = ['correct' => $response['correct'] ? 1.0 : 0.0, 'correctedTotal' => $totalScore - ($response['correct'] ? 1.0 : 0.0)];
        }

        $n = count($valid);
        $correlation = $this->pearson(
            array_column($valid, 'correct'),
            array_column($valid, 'correctedTotal'),
        );
        $optionRows = [];
        foreach ($counts as $option => $count) {
            $optionRows[] = ['option' => $option, 'count' => $count, 'frequency' => $n > 0 ? $count / $n : null];
        }

        return [
            'validN' => $n,
            'omittedN' => $omitted,
            'omissionRate' => $n > 0 ? $omitted / $n : null,
            'options' => $optionRows,
            'correctedPointBiserial' => $correlation,
        ];
    }

    /** @param array<int, float> $left @param array<int, float> $right */
    private function pearson(array $left, array $right): ?float
    {
        $n = count($left);
        if ($n < 2 || $n !== count($right)) {
            return null;
        }
        $meanLeft = array_sum($left) / $n;
        $meanRight = array_sum($right) / $n;
        $covariance = 0.0;
        $varianceLeft = 0.0;
        $varianceRight = 0.0;
        for ($index = 0; $index < $n; $index++) {
            $deltaLeft = $left[$index] - $meanLeft;
            $deltaRight = $right[$index] - $meanRight;
            $covariance += $deltaLeft * $deltaRight;
            $varianceLeft += $deltaLeft * $deltaLeft;
            $varianceRight += $deltaRight * $deltaRight;
        }
        $denominator = sqrt($varianceLeft * $varianceRight);
        return $denominator > 0.0 ? $covariance / $denominator : null;
    }
}
