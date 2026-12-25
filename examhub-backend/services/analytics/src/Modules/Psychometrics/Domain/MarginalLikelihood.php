<?php

declare(strict_types=1);

namespace ExamHub\Analytics\Modules\Psychometrics\Domain;

final class MarginalLikelihood
{
    /**
     * @param array<int, array<string, int|null>> $patterns item id => 0/1/null
     * @param array<string, array{difficulty: float, discrimination?: float, guessing?: float}> $items
     * @param array<int, array{ability: float, weight: float}> $quadrature
     */
    public function evaluate(array $patterns, array $items, array $quadrature, string $model = 'rasch'): float
    {
        if (!in_array($model, ['rasch', '2pl', '3pl'], true) || $quadrature === []) {
            throw new \InvalidArgumentException('A supported model and nonempty quadrature are required.');
        }
        $itemIds = array_keys($items);
        $logLikelihood = 0.0;
        foreach ($patterns as $pattern) {
            $nodeLogLikelihoods = [];
            foreach ($quadrature as $node) {
                $weight = (float) ($node['weight'] ?? 0.0);
                $ability = (float) ($node['ability'] ?? NAN);
                if (!is_finite($weight) || $weight <= 0.0 || !is_finite($ability)) {
                    throw new \InvalidArgumentException('Quadrature nodes require finite abilities and positive weights.');
                }
                $conditional = log($weight);
                foreach ($itemIds as $itemId) {
                    $response = $pattern[$itemId] ?? null;
                    if ($response === null) {
                        continue;
                    }
                    if ($response !== 0 && $response !== 1) {
                        throw new \InvalidArgumentException('Responses must be binary or null.');
                    }
                    $item = $items[$itemId];
                    $discrimination = $model === 'rasch' ? 1.0 : (float) ($item['discrimination'] ?? NAN);
                    $difficulty = (float) ($item['difficulty'] ?? NAN);
                    if (!is_finite($difficulty) || !is_finite($discrimination) || $discrimination <= 0.0) {
                        throw new \InvalidArgumentException('IRT item parameters are invalid.');
                    }
                    $linearPredictor = $discrimination * ($ability - $difficulty);
                    if ($model === '3pl') {
                        $guessing = (float) ($item['guessing'] ?? NAN);
                        if (!is_finite($guessing) || $guessing < 0.0 || $guessing >= 1.0) {
                            throw new \InvalidArgumentException('3PL guessing parameter must be in [0, 1).');
                        }
                        $p = $guessing + (1.0 - $guessing) * LogisticPrimitives::sigmoid($linearPredictor);
                        $conditional += $response === 1 ? log($p) : log1p(-$p);
                    } else {
                        $conditional += $response === 1
                            ? LogisticPrimitives::logSigmoid($linearPredictor)
                            : LogisticPrimitives::logOneMinusSigmoid($linearPredictor);
                    }
                }
                $nodeLogLikelihoods[] = $conditional;
            }
            $maximum = max($nodeLogLikelihoods);
            $logLikelihood += $maximum + log(array_sum(array_map(
                static fn (float $value): float => exp($value - $maximum),
                $nodeLogLikelihoods,
            )));
        }
        return $logLikelihood;
    }
}
