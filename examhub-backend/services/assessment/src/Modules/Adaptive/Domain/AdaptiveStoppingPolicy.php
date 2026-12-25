<?php

declare(strict_types=1);

namespace ExamHub\Assessment\Modules\Adaptive\Domain;

final class AdaptiveStoppingPolicy
{
    public function __construct(
        private int $minimumLength,
        private int $maximumLength,
        private float $precisionTarget,
        private string $exhaustionPolicy = 'invalidate',
        private ?float $classificationThreshold = null,
        private float $classificationConfidenceZ = 1.96,
    ) {
        if ($minimumLength < 1 || $maximumLength < $minimumLength
            || !is_finite($precisionTarget) || $precisionTarget <= 0.0
            || !in_array($exhaustionPolicy, ['complete', 'invalidate'], true)
            || ($classificationThreshold !== null && !is_finite($classificationThreshold))
            || !is_finite($classificationConfidenceZ) || $classificationConfidenceZ <= 0.0) {
            throw new \InvalidArgumentException('Adaptive stopping configuration is invalid.');
        }
    }

    /**
     * @return array{
     *   stop: bool,
     *   valid: bool,
     *   reason: string,
     *   precisionMet: bool,
     *   coverageMet: bool,
     *   uncertainty: float,
     *   uncertaintySource: string,
     *   classification: ?string
     * }
     */
    public function evaluate(
        int $administeredCount,
        float $posteriorStandardDeviation,
        bool $coverageSatisfied,
        int $nowEpoch,
        int $deadlineEpoch,
        bool $itemBankExhausted,
        ?float $ability = null,
    ): array {
        if ($administeredCount < 0 || $administeredCount > $this->maximumLength
            || !is_finite($posteriorStandardDeviation) || $posteriorStandardDeviation < 0.0
            || $nowEpoch < 0 || $deadlineEpoch < 0
            || ($ability !== null && !is_finite($ability))) {
            throw new \InvalidArgumentException('Adaptive stopping state is invalid.');
        }
        $precisionMet = $administeredCount >= $this->minimumLength
            && $coverageSatisfied && $posteriorStandardDeviation <= $this->precisionTarget;
        $base = [
            'stop' => false,
            'valid' => true,
            'reason' => 'none',
            'precisionMet' => $precisionMet,
            'coverageMet' => $coverageSatisfied,
            'uncertainty' => $posteriorStandardDeviation,
            'uncertaintySource' => 'posterior_standard_deviation',
            'classification' => null,
        ];
        $minimumSatisfied = $administeredCount >= $this->minimumLength;
        if ($nowEpoch >= $deadlineEpoch) {
            return [
                ...$base,
                'stop' => true,
                'valid' => $minimumSatisfied && $coverageSatisfied,
                'reason' => 'time_limit',
            ];
        }
        if ($administeredCount === $this->maximumLength) {
            return [
                ...$base,
                'stop' => true,
                'valid' => $minimumSatisfied && $coverageSatisfied,
                'reason' => 'maximum_length',
            ];
        }
        if ($precisionMet) {
            return [...$base, 'stop' => true, 'reason' => 'precision'];
        }
        if ($minimumSatisfied && $coverageSatisfied && $this->classificationThreshold !== null && $ability !== null) {
            $distance = $ability - $this->classificationThreshold;
            $margin = $this->classificationConfidenceZ * $posteriorStandardDeviation;
            if ($distance > $margin || $distance < -$margin) {
                return [
                    ...$base,
                    'stop' => true,
                    'reason' => 'classification',
                    'classification' => $distance >= 0.0 ? 'pass' : 'fail',
                ];
            }
        }
        if ($itemBankExhausted) {
            return [
                ...$base,
                'stop' => true,
                'valid' => $this->exhaustionPolicy === 'complete' && $minimumSatisfied && $coverageSatisfied,
                'reason' => 'item_bank_exhausted',
            ];
        }
        return $base;
    }
}
