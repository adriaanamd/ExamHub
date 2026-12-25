<?php

declare(strict_types=1);

namespace ExamHub\Analytics\Modules\Psychometrics\Domain;

final class MaximumAPosterioriAbilityEstimator
{
    /**
     * @param array<int, array{response: int, difficulty: float, discrimination?: float, guessing?: float}> $responses
     * @return array{ability: float, posteriorStandardDeviation: float, status: string, logPosterior: float}
     */
    public function estimate(
        array $responses,
        string $model = 'rasch',
        float $priorMean = 0.0,
        float $priorStandardDeviation = 1.0,
        float $minimum = -4.0,
        float $maximum = 4.0,
    ): array {
        if ($responses === [] || !in_array($model, ['rasch', '2pl', '3pl'], true)
            || !is_finite($priorMean) || !is_finite($priorStandardDeviation) || $priorStandardDeviation <= 0.0
            || !is_finite($minimum) || !is_finite($maximum) || $maximum <= $minimum) {
            throw new \InvalidArgumentException('MAP configuration is invalid.');
        }
        $objective = fn (float $theta): float => $this->logLikelihood($responses, $theta, $model)
            - 0.5 * (($theta - $priorMean) / $priorStandardDeviation) ** 2;
        $left = $minimum;
        $right = $maximum;
        $ratio = (sqrt(5.0) - 1.0) / 2.0;
        $x1 = $right - $ratio * ($right - $left);
        $x2 = $left + $ratio * ($right - $left);
        $f1 = $objective($x1);
        $f2 = $objective($x2);
        for ($iteration = 0; $iteration < 160 && ($right - $left) > 1.0e-8; $iteration++) {
            if ($f1 < $f2) {
                $left = $x1; $x1 = $x2; $f1 = $f2;
                $x2 = $left + $ratio * ($right - $left); $f2 = $objective($x2);
            } else {
                $right = $x2; $x2 = $x1; $f2 = $f1;
                $x1 = $right - $ratio * ($right - $left); $f1 = $objective($x1);
            }
        }
        $ability = ($left + $right) / 2.0;
        $precision = $this->information($responses, $ability, $model) + 1.0 / ($priorStandardDeviation ** 2);
        return [
            'ability' => $ability,
            'posteriorStandardDeviation' => 1.0 / sqrt($precision),
            'status' => abs($ability - $minimum) < 1.0e-5 || abs($ability - $maximum) < 1.0e-5 ? 'boundary_estimate' : 'estimated',
            'logPosterior' => $objective($ability),
        ];
    }

    /** @param array<int, array<string, mixed>> $responses */
    private function logLikelihood(array $responses, float $ability, string $model): float
    {
        $sum = 0.0;
        foreach ($responses as $item) {
            $y = $item['response'] ?? null;
            $a = $model === 'rasch' ? 1.0 : (float) ($item['discrimination'] ?? NAN);
            $b = (float) ($item['difficulty'] ?? NAN);
            if (!in_array($y, [0, 1], true) || !is_finite($a) || $a <= 0.0 || !is_finite($b)) {
                throw new \InvalidArgumentException('MAP response or item parameters are invalid.');
            }
            $linear = $a * ($ability - $b);
            if ($model === '3pl') {
                $c = (float) ($item['guessing'] ?? NAN);
                if (!is_finite($c) || $c < 0.0 || $c >= 1.0) {
                    throw new \InvalidArgumentException('MAP 3PL guessing parameter is invalid.');
                }
                $p = $c + (1.0 - $c) * LogisticPrimitives::sigmoid($linear);
                $sum += $y === 1 ? log($p) : log1p(-$p);
            } else {
                $sum += $y === 1 ? LogisticPrimitives::logSigmoid($linear) : LogisticPrimitives::logOneMinusSigmoid($linear);
            }
        }
        return $sum;
    }

    /** @param array<int, array<string, mixed>> $responses */
    private function information(array $responses, float $ability, string $model): float
    {
        $sum = 0.0;
        foreach ($responses as $item) {
            $a = $model === 'rasch' ? 1.0 : (float) ($item['discrimination'] ?? NAN);
            $b = (float) ($item['difficulty'] ?? NAN);
            $c = $model === '3pl' ? (float) ($item['guessing'] ?? NAN) : 0.0;
            $s = LogisticPrimitives::sigmoid($a * ($ability - $b));
            $p = $c + (1.0 - $c) * $s;
            $derivative = (1.0 - $c) * $a * $s * (1.0 - $s);
            if ($p > 0.0 && $p < 1.0) {
                $sum += $derivative ** 2 / ($p * (1.0 - $p));
            }
        }
        return $sum;
    }
}
