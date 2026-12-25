<?php

declare(strict_types=1);

namespace ExamHub\Analytics\Modules\Psychometrics\Domain;

final class DistractorAndCorrelationStatistics
{
    /**
     * @param array<int, array{option: ?string, correct: bool|null, totalScore: float|int}> $responses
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
        $validN = 0;
        $validCorrectness = [];
        $omitted = 0;
        foreach ($responses as $response) {
            if (!is_numeric($response['totalScore'] ?? null)) {
                continue;
            }
            $totalScore = (float) $response['totalScore'];
            if (!is_finite($totalScore)) {
                continue;
            }
            $validN++;
            $option = is_string($response['option'] ?? null) ? trim($response['option']) : '';
            if ($option === '') {
                $omitted++;
            } else {
                $counts[$option] = (int) ($counts[$option] ?? 0) + 1;
            }
            if (is_bool($response['correct'] ?? null)) {
                $correct = $response['correct'] ? 1.0 : 0.0;
                $validCorrectness[] = ['correct' => $correct, 'correctedTotal' => $totalScore - $correct];
            }
        }

        $n = $validN;
        $correlation = $this->pearson(
            array_column($validCorrectness, 'correct'),
            array_column($validCorrectness, 'correctedTotal'),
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
