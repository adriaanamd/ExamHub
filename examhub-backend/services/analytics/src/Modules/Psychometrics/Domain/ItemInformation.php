<?php

declare(strict_types=1);

namespace ExamHub\Analytics\Modules\Psychometrics\Domain;

final class ItemInformation
{
    /** @param array{difficulty: float, discrimination?: float, guessing?: float} $item */
    public function probability(array $item, float $ability, string $model = 'rasch'): float
    {
        [$difficulty, $discrimination, $guessing] = $this->parameters($item, $ability, $model);
        return $guessing + (1.0 - $guessing)
            * LogisticPrimitives::sigmoid($discrimination * ($ability - $difficulty));
    }

    /** @param array{difficulty: float, discrimination?: float, guessing?: float} $item */
    public function derivative(array $item, float $ability, string $model = 'rasch'): float
    {
        [$difficulty, $discrimination, $guessing] = $this->parameters($item, $ability, $model);
        $p = LogisticPrimitives::sigmoid($discrimination * ($ability - $difficulty));
        return (1.0 - $guessing) * $discrimination * $p * (1.0 - $p);
    }

    /** @param array{difficulty: float, discrimination?: float, guessing?: float} $item */
    public function fisherInformation(array $item, float $ability, string $model = 'rasch'): float
    {
        $probability = $this->probability($item, $ability, $model);
        $derivative = $this->derivative($item, $ability, $model);
        $denominator = $probability * (1.0 - $probability);
        if ($denominator <= 1.0e-15) {
            return 0.0;
        }
        $information = ($derivative * $derivative) / $denominator;
        if (!is_finite($information) || $information < 0.0) {
            throw new \RuntimeException('IRT item information became invalid.');
        }
        return $information;
    }

    /** @param array{difficulty: float, discrimination?: float, guessing?: float} $item
     *  @return array{float, float, float}
     */
    private function parameters(array $item, float $ability, string $model): array
    {
        if (!in_array($model, ['rasch', '2pl', '3pl'], true) || !is_finite($ability)) {
            throw new \InvalidArgumentException('Information model or ability is invalid.');
        }
        $difficulty = (float) ($item['difficulty'] ?? NAN);
        $discrimination = $model === 'rasch' ? 1.0 : (float) ($item['discrimination'] ?? NAN);
        $guessing = $model === '3pl' ? (float) ($item['guessing'] ?? NAN) : 0.0;
        if (!is_finite($difficulty) || !is_finite($discrimination) || $discrimination <= 0.0
            || !is_finite($guessing) || $guessing < 0.0 || $guessing >= 1.0) {
            throw new \InvalidArgumentException('Information item parameters are invalid.');
        }
        return [$difficulty, $discrimination, $guessing];
    }
}
