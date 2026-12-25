<?php

declare(strict_types=1);

namespace ExamHub\Analytics\Modules\Psychometrics\Domain;

final class LogisticPrimitives
{
    public static function sigmoid(float $value): float
    {
        if (!is_finite($value)) {
            throw new \InvalidArgumentException('Logistic input must be finite.');
        }
        if ($value >= 0.0) {
            return 1.0 / (1.0 + exp(-$value));
        }
        $exponential = exp($value);
        return $exponential / (1.0 + $exponential);
    }

    public static function logSigmoid(float $value): float
    {
        if (!is_finite($value)) {
            throw new \InvalidArgumentException('Logistic input must be finite.');
        }
        return $value >= 0.0
            ? -log1p(exp(-$value))
            : $value - log1p(exp($value));
    }

    public static function logOneMinusSigmoid(float $value): float
    {
        return self::logSigmoid(-$value);
    }

    /**
     * @param array<int, array{response: int, linearPredictor: float}> $observations
     */
    public static function bernoulliLogLikelihood(array $observations): float
    {
        $sum = 0.0;
        foreach ($observations as $observation) {
            if (!in_array($observation['response'] ?? null, [0, 1], true)
                || !is_numeric($observation['linearPredictor'] ?? null)) {
                throw new \InvalidArgumentException('Each Bernoulli observation needs a binary response and finite predictor.');
            }
            $predictor = (float) $observation['linearPredictor'];
            if (!is_finite($predictor)) {
                throw new \InvalidArgumentException('Logistic input must be finite.');
            }
            $sum += $observation['response'] === 1
                ? self::logSigmoid($predictor)
                : self::logOneMinusSigmoid($predictor);
        }
        return $sum;
    }
}
