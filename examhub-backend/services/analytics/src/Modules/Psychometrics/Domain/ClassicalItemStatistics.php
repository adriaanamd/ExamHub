<?php

declare(strict_types=1);

namespace ExamHub\Analytics\Modules\Psychometrics\Domain;

final class ClassicalItemStatistics
{
    /**
     * @param array<int, array{correct: bool, totalScore: float|int}> $responses
     * @return array{validN: int, difficulty: ?float, discrimination: ?float, groupSize: int, warning: ?string}
     */
    public function calculate(array $responses, float $groupFraction = 0.27): array
    {
        if (!is_finite($groupFraction) || $groupFraction <= 0.0 || $groupFraction >= 0.5) {
            throw new \InvalidArgumentException('Group fraction must be greater than 0 and less than 0.5.');
        }

        $valid = [];
        foreach ($responses as $index => $response) {
            if (!is_bool($response['correct'] ?? null) || !is_numeric($response['totalScore'] ?? null)) {
                continue;
            }
            $score = (float) $response['totalScore'];
            if (is_finite($score)) {
                $valid[] = ['correct' => $response['correct'], 'totalScore' => $score, 'order' => $index];
            }
        }

        $n = count($valid);
        $difficulty = $n > 0
            ? array_sum(array_map(static fn (array $row): int => $row['correct'] ? 1 : 0, $valid)) / $n
            : null;
        $groupSize = (int) floor($groupFraction * $n);
        if ($n < 4 || $groupSize < 1) {
            return [
                'validN' => $n,
                'difficulty' => $difficulty,
                'discrimination' => null,
                'groupSize' => 0,
                'warning' => 'Insufficient valid responses for upper/lower group discrimination.',
            ];
        }

        $ranked = $valid;
        usort($ranked, static function (array $left, array $right): int {
            $byScore = $right['totalScore'] <=> $left['totalScore'];
            return $byScore !== 0 ? $byScore : ($left['order'] <=> $right['order']);
        });
        $upper = array_slice($ranked, 0, $groupSize);
        $lower = array_slice($ranked, -$groupSize);
        $upperP = array_sum(array_map(static fn (array $row): int => $row['correct'] ? 1 : 0, $upper)) / $groupSize;
        $lowerP = array_sum(array_map(static fn (array $row): int => $row['correct'] ? 1 : 0, $lower)) / $groupSize;

        return [
            'validN' => $n,
            'difficulty' => $difficulty,
            'discrimination' => $upperP - $lowerP,
            'groupSize' => $groupSize,
            'warning' => null,
        ];
    }
}
