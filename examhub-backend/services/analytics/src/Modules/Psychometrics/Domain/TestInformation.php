<?php

declare(strict_types=1);

namespace ExamHub\Analytics\Modules\Psychometrics\Domain;

final class TestInformation
{
    public function __construct(private float $minimumReportableInformation = 1.0e-8)
    {
        if (!is_finite($minimumReportableInformation) || $minimumReportableInformation < 0.0) {
            throw new \InvalidArgumentException('Information threshold must be finite and nonnegative.');
        }
    }

    /**
     * @param array<int, array{difficulty: float, discrimination?: float, guessing?: float}> $items
     * @param array<int, float> $abilities
     * @return array<int, array{ability: float, information: float, standardError: ?float, status: string}>
     */
    public function curve(array $items, array $abilities, string $model = 'rasch'): array
    {
        $itemInformation = new ItemInformation();
        $curve = [];
        foreach ($abilities as $ability) {
            if (!is_finite($ability)) {
                throw new \InvalidArgumentException('Ability grid values must be finite.');
            }
            $total = 0.0;
            foreach ($items as $item) {
                $total += $itemInformation->fisherInformation($item, $ability, $model);
            }
            $curve[] = [
                'ability' => $ability,
                'information' => $total,
                'standardError' => $total > $this->minimumReportableInformation ? 1.0 / sqrt($total) : null,
                'status' => $total > $this->minimumReportableInformation ? 'defined' : 'zero_or_near_zero_information',
            ];
        }
        return $curve;
    }

    /** @return array{score: float, standardError: float} */
    public function transform(float $ability, float $standardError, float $slope, float $intercept): array
    {
        if (!is_finite($ability) || !is_finite($standardError) || $standardError < 0.0
            || !is_finite($slope) || $slope == 0.0 || !is_finite($intercept)) {
            throw new \InvalidArgumentException('Scale transform parameters are invalid.');
        }
        return [
            'score' => $slope * $ability + $intercept,
            'standardError' => abs($slope) * $standardError,
        ];
    }
}
