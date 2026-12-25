<?php

declare(strict_types=1);

namespace ExamHub\Assessment\Modules\Adaptive\Domain;

final class AdaptiveExamConfiguration
{
    /**
     * @param array<string, array{minimum: int, maximum: int}> $topicQuotas
     * @param array<int, string> $mandatoryItemIds
     * @param array<int, string> $excludedItemIds
     */
    public function __construct(
        public readonly string $examId,
        public readonly string $constructId,
        public readonly string $selectionStrategy,
        public readonly string $abilityEstimator,
        public readonly int $minimumLength,
        public readonly int $maximumLength,
        public readonly float $precisionTarget,
        public readonly int $durationSeconds,
        public readonly array $topicQuotas,
        public readonly array $mandatoryItemIds,
        public readonly array $excludedItemIds,
        public readonly int $maximumExposure,
        public readonly float $priorMean = 0.0,
        public readonly float $priorStandardDeviation = 1.0,
        public readonly float $scaleSlope = 1.0,
        public readonly float $scaleIntercept = 0.0,
        public readonly bool $pilotMode = false,
        public readonly string $resultReleasePolicy = 'teacher_approval',
    ) {
        if ($examId === '' || $constructId === ''
            || !in_array($selectionStrategy, ['max_information', 'randomesque', 'posterior_weighted'], true)
            || !in_array($abilityEstimator, ['mle', 'map', 'eap'], true)
            || $minimumLength < 1 || $maximumLength < $minimumLength
            || !is_finite($precisionTarget) || $precisionTarget <= 0.0
            || $durationSeconds < 1 || $maximumExposure < 1
            || !is_finite($priorMean) || !is_finite($priorStandardDeviation) || $priorStandardDeviation <= 0.0
            || !is_finite($scaleSlope) || $scaleSlope == 0.0 || !is_finite($scaleIntercept)
            || !in_array($resultReleasePolicy, ['teacher_approval', 'immediate'], true)) {
            throw new \InvalidArgumentException('Adaptive examination configuration is invalid.');
        }
        foreach ($topicQuotas as $topic => $quota) {
            if (trim($topic) === '' || !isset($quota['minimum'], $quota['maximum'])
                || $quota['minimum'] < 0 || $quota['maximum'] < $quota['minimum']
                || $quota['maximum'] > $maximumLength) {
                throw new \InvalidArgumentException('Adaptive topic quota is invalid.');
            }
        }
        if (count(array_unique($mandatoryItemIds)) !== count($mandatoryItemIds)
            || count(array_unique($excludedItemIds)) !== count($excludedItemIds)
            || array_intersect($mandatoryItemIds, $excludedItemIds) !== []) {
            throw new \InvalidArgumentException('Mandatory and excluded item lists conflict or contain duplicates.');
        }
    }
}
