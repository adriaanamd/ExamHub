<?php

declare(strict_types=1);

namespace ExamHub\Analytics\Modules\Psychometrics\Domain;

final class MaximumLikelihoodAbilityEstimator
{
    /**
     * @param array<int, array{response: int, difficulty: float, discrimination?: float, guessing?: float}> $responses
     * @return array{ability: float, standardError: ?float, status: string, logLikelihood: float}
     */
    public function estimate(array $responses, string $model = 'rasch', float $minimum = -4.0, float $maximum = 4.0): array
    {
        if ($responses === [] || !in_array($model, ['rasch', '2pl', '3pl'], true)
            || !is_finite($minimum) || !is_finite($maximum) || $maximum <= $minimum) {
            throw new \InvalidArgumentException('MLE requires responses, a supported model and ordered finite bounds.');
        }
        $left = $minimum;
        $right = $maximum;
        $ratio = (sqrt(5.0) - 1.0) / 2.0;
        $x1 = $right - $ratio * ($right - $left);
        $x2 = $left + $ratio * ($right - $left);
        $f1 = $this->logLikelihood($responses, $x1, $model);
        $f2 = $this->logLikelihood($responses, $x2, $model);
        for ($iteration = 0; $iteration < 160 && ($right - $left) > 1.0e-8; $iteration++) {
            if ($f1 < $f2) {
                $left = $x1;
                $x1 = $x2;
                $f1 = $f2;
                $x2 = $left + $ratio * ($right - $left);
                $f2 = $this->logLikelihood($responses, $x2, $model);
            } else {
                $right = $x2;
                $x2 = $x1;
                $f2 = $f1;
                $x1 = $right - $ratio * ($right - $left);
                $f1 = $this->logLikelihood($responses, $x1, $model);
            }
        }
        $ability = ($left + $right) / 2.0;
        $information = $this->information($responses, $ability, $model);
        $status = abs($ability - $minimum) < 1.0e-5 || abs($ability - $maximum) < 1.0e-5
            ? 'boundary_estimate'
            : 'estimated';
        return [
            'ability' => $ability,
            'standardError' => $information > 0.0 ? 1.0 / sqrt($information) : null,
            'status' => $status,
            'logLikelihood' => $this->logLikelihood($responses, $ability, $model),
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
                throw new \InvalidArgumentException('MLE response or item parameters are invalid.');
            }
            $linear = $discrimination * ($ability - $difficulty);
            if ($model === '3pl') {
                $guessing = (float) ($item['guessing'] ?? NAN);
                if (!is_finite($guessing) || $guessing < 0.0 || $guessing >= 1.0) {
                    throw new \InvalidArgumentException('3PL guessing parameter is invalid.');
                }
                $probability = $guessing + (1.0 - $guessing) * LogisticPrimitives::sigmoid($linear);
                $sum += $response === 1 ? log($probability) : log1p(-$probability);
            } else {
                $sum += $response === 1
                    ? LogisticPrimitives::logSigmoid($linear)
                    : LogisticPrimitives::logOneMinusSigmoid($linear);
            }
        }
        return $sum;
    }

    /** @param array<int, array<string, mixed>> $responses */
    private function information(array $responses, float $ability, string $model): float
    {
        $total = 0.0;
        foreach ($responses as $item) {
            $a = $model === 'rasch' ? 1.0 : (float) ($item['discrimination'] ?? NAN);
            $b = (float) ($item['difficulty'] ?? NAN);
            $p = LogisticPrimitives::sigmoid($a * ($ability - $b));
            $c = $model === '3pl' ? (float) ($item['guessing'] ?? NAN) : 0.0;
            $probability = $c + (1.0 - $c) * $p;
            $derivative = (1.0 - $c) * $a * $p * (1.0 - $p);
            if ($probability > 0.0 && $probability < 1.0) {
                $total += ($derivative ** 2) / ($probability * (1.0 - $probability));
            }
        }
        return $total;
    }
}
