<?php

declare(strict_types=1);

namespace ExamHub\Analytics\Modules\Psychometrics\Domain;

final class IrtModelComparison
{
    /**
     * @param array<int, array{model: string, logLikelihood: float, parameterCount: int, sampleSize: int}> $fits
     * @return array{models: array<int, array{model: string, logLikelihood: float, parameterCount: int, sampleSize: int, aic: float, bic: float, deltaAic: float}>, warning: ?string}
     */
    public function compare(array $fits): array
    {
        $results = [];
        foreach ($fits as $fit) {
            $name = trim((string) ($fit['model'] ?? ''));
            $logLikelihood = (float) ($fit['logLikelihood'] ?? NAN);
            $parameterCount = (int) ($fit['parameterCount'] ?? 0);
            $sampleSize = (int) ($fit['sampleSize'] ?? 0);
            if ($name === '' || !is_finite($logLikelihood) || $parameterCount < 1 || $sampleSize < 1) {
                throw new \InvalidArgumentException('Model comparison input is invalid.');
            }
            $results[] = [
                'model' => $name,
                'logLikelihood' => $logLikelihood,
                'parameterCount' => $parameterCount,
                'sampleSize' => $sampleSize,
                'aic' => 2.0 * $parameterCount - 2.0 * $logLikelihood,
                'bic' => log($sampleSize) * $parameterCount - 2.0 * $logLikelihood,
            ];
        }
        if ($results === []) {
            return ['models' => [], 'warning' => 'No comparable model fits were supplied.'];
        }
        usort($results, static fn (array $left, array $right): int => $left['aic'] <=> $right['aic']);
        $bestAic = $results[0]['aic'];
        foreach ($results as &$result) {
            $result['deltaAic'] = $result['aic'] - $bestAic;
        }
        unset($result);
        $sameDataset = count(array_unique(array_column($results, 'sampleSize'))) === 1;
        return [
            'models' => $results,
            'warning' => $sameDataset ? null : 'Model comparison is not interpretable across different sample sizes.',
        ];
    }
}
