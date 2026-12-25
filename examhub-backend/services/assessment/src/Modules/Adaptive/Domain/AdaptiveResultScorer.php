<?php

declare(strict_types=1);

namespace ExamHub\Assessment\Modules\Adaptive\Domain;

final class AdaptiveResultScorer
{
    /**
     * @param array<int, array{correct: bool}> $responses
     * @return array{
     *   correctCount: int,
     *   administeredCount: int,
     *   rawPercentage: ?float,
     *   ability: float,
     *   posteriorVariance: float,
     *   abilityStandardError: float,
     *   scaleSlope: float,
     *   scaleIntercept: float,
     *   scaledScore: float,
     *   scaledStandardError: float,
     *   precisionMet: bool,
     *   completionStatus: string
     * }
     */
    public function score(
        array $responses,
        float $ability,
        float $posteriorVariance,
        float $scaleSlope,
        float $scaleIntercept,
        bool $valid,
        bool $precisionMet,
    ): array {
        if (!is_finite($ability) || !is_finite($posteriorVariance) || $posteriorVariance < 0.0
            || !is_finite($scaleSlope) || $scaleSlope == 0.0 || !is_finite($scaleIntercept)) {
            throw new \InvalidArgumentException('Adaptive final score inputs are invalid.');
        }
        $correctCount = 0;
        foreach ($responses as $response) {
            if (!array_key_exists('correct', $response) || !is_bool($response['correct'])) {
                throw new \InvalidArgumentException('Adaptive response history has an invalid score.');
            }
            $correctCount += $response['correct'] ? 1 : 0;
        }
        $administeredCount = count($responses);
        $abilityStandardError = sqrt($posteriorVariance);
        return [
            'correctCount' => $correctCount,
            'administeredCount' => $administeredCount,
            'rawPercentage' => $administeredCount === 0 ? null : 100.0 * $correctCount / $administeredCount,
            'ability' => $ability,
            'posteriorVariance' => $posteriorVariance,
            'abilityStandardError' => $abilityStandardError,
            'scaleSlope' => $scaleSlope,
            'scaleIntercept' => $scaleIntercept,
            'scaledScore' => $scaleSlope * $ability + $scaleIntercept,
            'scaledStandardError' => abs($scaleSlope) * $abilityStandardError,
            'precisionMet' => $precisionMet,
            'completionStatus' => $valid ? 'completed' : 'invalidated',
        ];
    }
}
