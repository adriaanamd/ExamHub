<?php

declare(strict_types=1);

namespace ExamHub\Analytics\Modules\Psychometrics\Application;

use ExamHub\Analytics\Modules\Psychometrics\Domain\AdaptiveResultsSnapshotLookup;
use ExamHub\SharedKernel\Support\ApiException;

final class AdaptiveResultsReportService
{
    private const ABILITY_BIN_WIDTH = 0.5;

    public function __construct(private AdaptiveResultsSnapshotLookup $lookup)
    {
    }

    /** @param array<string, mixed> $user @return array<string, mixed> */
    public function getReport(array $user, string $examId, string $correlationId): array
    {
        $role = (string) ($user['role'] ?? '');
        if (!in_array($role, ['teacher', 'admin'], true) || trim((string) ($user['id'] ?? '')) === '' || trim($examId) === '') {
            throw new ApiException(403, 'Adaptive result reports require an authorized teacher or administrator.');
        }
        $snapshot = $this->lookup->getForOwner($user, $examId, $correlationId);
        $sessions = array_values(array_filter($snapshot['sessions'], 'is_array'));
        $finalized = array_values(array_filter(
            $sessions,
            static fn (array $session): bool => is_string($session['completionStatus'] ?? null),
        ));
        $validResults = array_values(array_filter(
            $finalized,
            static fn (array $session): bool => ($session['completionStatus'] ?? '') === 'completed',
        ));

        $sessionCounts = ['total' => 0, 'active' => 0, 'completed' => 0, 'invalidated' => 0, 'expired' => 0];
        foreach ($sessions as $session) {
            $state = (string) ($session['state'] ?? '');
            if (!isset($sessionCounts[$state])) continue;
            $sessionCounts['total']++;
            $sessionCounts[$state]++;
        }

        $stoppingReasons = [];
        foreach ($finalized as $session) {
            $reason = (string) ($session['stoppingReason'] ?? 'unknown');
            $stoppingReasons[$reason] = ($stoppingReasons[$reason] ?? 0) + 1;
        }
        ksort($stoppingReasons, SORT_STRING);

        $abilities = self::finiteValues($validResults, 'abilityEstimate');
        $precisionMetCount = count(array_filter($validResults, static fn (array $row): bool => ($row['precisionMet'] ?? false) === true));
        $validCount = count($validResults);
        return [
            'exam' => [
                'id' => (string) ($snapshot['exam']['id'] ?? $examId),
                'title' => (string) ($snapshot['exam']['title'] ?? ''),
                'className' => (string) ($snapshot['exam']['className'] ?? ''),
                'subject' => (string) ($snapshot['exam']['subject'] ?? ''),
            ],
            'sessionCounts' => $sessionCounts,
            'results' => [
                'sampleSize' => $validCount,
                'meanRawPercentage' => self::mean(self::finiteValues($validResults, 'rawPercentage')),
                'meanAbility' => self::mean($abilities),
                'medianAbility' => self::median($abilities),
                'sampleStandardDeviationAbility' => self::sampleStandardDeviation($abilities),
                'meanAbilityStandardError' => self::mean(self::finiteValues($validResults, 'abilityStandardError')),
                'meanScaledScore' => self::mean(self::finiteValues($validResults, 'scaledScore')),
                'meanScaledStandardError' => self::mean(self::finiteValues($validResults, 'scaledStandardError')),
                'precisionMetCount' => $precisionMetCount,
                'precisionRate' => $validCount === 0 ? null : $precisionMetCount / $validCount,
                'stoppingReasons' => $stoppingReasons,
                'abilityDistribution' => [
                    'binWidth' => self::ABILITY_BIN_WIDTH,
                    'bins' => self::abilityBins($abilities),
                ],
            ],
            'interpretation' => 'Ability values are specific to this calibrated assessment construct and are not IQ scores or automatic academic grades.',
            'warnings' => $validCount === 0 ? ['No valid completed adaptive results are available yet.'] : [],
        ];
    }

    /** @param array<int, array<string, mixed>> $rows @return array<int, float> */
    private static function finiteValues(array $rows, string $key): array
    {
        $values = [];
        foreach ($rows as $row) {
            $value = $row[$key] ?? null;
            if ((is_int($value) || is_float($value)) && is_finite((float) $value)) $values[] = (float) $value;
        }
        return $values;
    }

    /** @param array<int, float> $values */
    private static function mean(array $values): ?float
    {
        return $values === [] ? null : array_sum($values) / count($values);
    }

    /** @param array<int, float> $values */
    private static function median(array $values): ?float
    {
        if ($values === []) return null;
        sort($values, SORT_NUMERIC);
        $middle = intdiv(count($values), 2);
        return count($values) % 2 === 1 ? $values[$middle] : ($values[$middle - 1] + $values[$middle]) / 2.0;
    }

    /** @param array<int, float> $values */
    private static function sampleStandardDeviation(array $values): ?float
    {
        if (count($values) < 2) return null;
        $mean = array_sum($values) / count($values);
        $sumSquares = array_sum(array_map(static fn (float $value): float => ($value - $mean) ** 2, $values));
        return sqrt($sumSquares / (count($values) - 1));
    }

    /** @param array<int, float> $values @return array<int, array{range: string, count: int}> */
    private static function abilityBins(array $values): array
    {
        $counts = [];
        foreach ($values as $value) {
            $lower = floor($value / self::ABILITY_BIN_WIDTH) * self::ABILITY_BIN_WIDTH;
            $key = number_format($lower, 2, '.', '');
            $counts[$key] = ($counts[$key] ?? 0) + 1;
        }
        ksort($counts, SORT_NUMERIC);
        $bins = [];
        foreach ($counts as $lower => $count) {
            $start = (float) $lower;
            $end = $start + self::ABILITY_BIN_WIDTH;
            $bins[] = ['range' => sprintf('%.2f to < %.2f', $start, $end), 'count' => $count];
        }
        return $bins;
    }
}
