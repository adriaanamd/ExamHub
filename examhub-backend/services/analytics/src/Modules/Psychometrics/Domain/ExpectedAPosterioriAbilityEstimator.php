<?php

declare(strict_types=1);

namespace ExamHub\Analytics\Modules\Psychometrics\Domain;

final class ExpectedAPosterioriAbilityEstimator
{
    /**
     * @param array<int, array{response: int, difficulty: float, discrimination?: float, guessing?: float}> $responses
     * @return array{ability: float, posteriorVariance: float, posteriorStandardDeviation: float, interval95: array{lower: float, upper: float}, gridPoints: int}
     */
    public function estimate(
        array $responses,
        string $model = 'rasch',
        float $priorMean = 0.0,
        float $priorStandardDeviation = 1.0,
        float $minimum = -6.0,
        float $maximum = 6.0,
        int $gridPoints = 1201,
    ): array {
        if ($responses === [] || !in_array($model, ['rasch', '2pl', '3pl'], true)
            || !is_finite($priorMean) || !is_finite($priorStandardDeviation) || $priorStandardDeviation <= 0.0
            || !is_finite($minimum) || !is_finite($maximum) || $maximum <= $minimum
            || $gridPoints < 101 || $gridPoints > 20001) {
            throw new \InvalidArgumentException('EAP configuration is invalid or outside resource limits.');
        }
        $points = [];
        $maximumLogWeight = -INF;
        $step = ($maximum - $minimum) / ($gridPoints - 1);
        for ($index = 0; $index < $gridPoints; $index++) {
            $theta = $minimum + $index * $step;
            $priorZ = ($theta - $priorMean) / $priorStandardDeviation;
            $logWeight = -0.5 * $priorZ * $priorZ + $this->logLikelihood($responses, $theta, $model);
            $points[] = ['theta' => $theta, 'logWeight' => $logWeight];
            $maximumLogWeight = max($maximumLogWeight, $logWeight);
        }
        $normalizer = 0.0;
        foreach ($points as &$point) {
            $point['weight'] = exp($point['logWeight'] - $maximumLogWeight);
            $normalizer += $point['weight'];
        }
        unset($point);
        if (!is_finite($normalizer) || $normalizer <= 0.0) {
            throw new \RuntimeException('Posterior normalization failed.');
        }
        $mean = 0.0;
        foreach ($points as &$point) {
            $point['weight'] /= $normalizer;
            $mean += $point['theta'] * $point['weight'];
        }
        unset($point);
        $variance = 0.0;
        foreach ($points as $point) {
            $variance += (($point['theta'] - $mean) ** 2) * $point['weight'];
        }
        return [
            'ability' => $mean,
            'posteriorVariance' => $variance,
            'posteriorStandardDeviation' => sqrt(max(0.0, $variance)),
            'interval95' => [
                'lower' => $this->quantile($points, 0.025),
                'upper' => $this->quantile($points, 0.975),
            ],
            'gridPoints' => $gridPoints,
        ];
    }

    /** @param array<int, array<string, mixed>> $responses */
    private function logLikelihood(array $responses, float $ability, string $model): float
    {
        $sum = 0.0;
        foreach ($responses as $item) {
            $response = $item['response'] ?? null;
            $difficulty = (float) ($item['difficulty'] ?? NAN);
            $discrimination = $model === 'rasch' ? 1.0 : (float) ($item['discrimination'] ?? NAN);
            if (!in_array($response, [0, 1], true) || !is_finite($difficulty)
                || !is_finite($discrimination) || $discrimination <= 0.0) {
                throw new \InvalidArgumentException('EAP response or item parameters are invalid.');
            }
            $linear = $discrimination * ($ability - $difficulty);
            if ($model === '3pl') {
                $guessing = (float) ($item['guessing'] ?? NAN);
                if (!is_finite($guessing) || $guessing < 0.0 || $guessing >= 1.0) {
                    throw new \InvalidArgumentException('EAP 3PL guessing parameter is invalid.');
                }
                $p = $guessing + (1.0 - $guessing) * LogisticPrimitives::sigmoid($linear);
                $sum += $response === 1 ? log($p) : log1p(-$p);
            } else {
                $sum += $response === 1 ? LogisticPrimitives::logSigmoid($linear) : LogisticPrimitives::logOneMinusSigmoid($linear);
            }
        }
        return $sum;
    }

    /** @param array<int, array{theta: float, weight: float, logWeight: float}> $points */
    private function quantile(array $points, float $probability): float
    {
        $cumulative = 0.0;
        foreach ($points as $point) {
            $cumulative += $point['weight'];
            if ($cumulative >= $probability) {
                return $point['theta'];
            }
        }
        return $points[array_key_last($points)]['theta'];
    }
}
