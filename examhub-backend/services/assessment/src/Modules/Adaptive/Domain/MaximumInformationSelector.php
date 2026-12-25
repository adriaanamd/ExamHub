<?php

declare(strict_types=1);

namespace ExamHub\Assessment\Modules\Adaptive\Domain;

final class MaximumInformationSelector
{
    /**
     * @param array<int, array{itemId: string, model: string, difficulty: float, discrimination?: float, guessing?: float, status: string}> $items
     * @param array<int, string> $administeredItemIds
     */
    public function select(
        array $items,
        float $ability,
        array $administeredItemIds = [],
        float $minimumInformation = 1.0e-12,
        bool $allowProvisional = false,
    ): ?array {
        if (!is_finite($ability) || !is_finite($minimumInformation) || $minimumInformation < 0.0) {
            throw new \InvalidArgumentException('Selection ability or information threshold is invalid.');
        }
        $administered = array_fill_keys($administeredItemIds, true);
        $ranked = [];
        foreach ($items as $item) {
            $itemId = trim((string) ($item['itemId'] ?? ''));
            $status = (string) ($item['status'] ?? '');
            if ($itemId === '' || isset($administered[$itemId])
                || !in_array($status, $allowProvisional ? ['calibrated', 'provisional'] : ['calibrated'], true)) {
                continue;
            }
            $information = $this->information($item, $ability);
            if ($information > $minimumInformation) {
                $ranked[] = ['item' => $item, 'information' => $information];
            }
        }
        usort($ranked, static function (array $left, array $right): int {
            $byInformation = $right['information'] <=> $left['information'];
            return $byInformation !== 0
                ? $byInformation
                : strcmp((string) $left['item']['itemId'], (string) $right['item']['itemId']);
        });
        if ($ranked === []) {
            return null;
        }
        return ['itemId' => (string) $ranked[0]['item']['itemId'], 'information' => $ranked[0]['information']];
    }

    /** @param array<string, mixed> $item */
    private function information(array $item, float $ability): float
    {
        $model = (string) ($item['model'] ?? '');
        $difficulty = (float) ($item['difficulty'] ?? NAN);
        $discrimination = $model === 'rasch' ? 1.0 : (float) ($item['discrimination'] ?? NAN);
        $guessing = $model === '3pl' ? (float) ($item['guessing'] ?? NAN) : 0.0;
        if (!in_array($model, ['rasch', '2pl', '3pl'], true) || !is_finite($difficulty)
            || !is_finite($discrimination) || $discrimination <= 0.0
            || !is_finite($guessing) || $guessing < 0.0 || $guessing >= 1.0) {
            throw new \InvalidArgumentException('Candidate IRT parameters are invalid.');
        }
        $linear = max(-700.0, min(700.0, $discrimination * ($ability - $difficulty)));
        $logistic = $linear >= 0.0
            ? 1.0 / (1.0 + exp(-$linear))
            : exp($linear) / (1.0 + exp($linear));
        $probability = $guessing + (1.0 - $guessing) * $logistic;
        $derivative = (1.0 - $guessing) * $discrimination * $logistic * (1.0 - $logistic);
        $denominator = $probability * (1.0 - $probability);
        return $denominator > 1.0e-15 ? ($derivative ** 2) / $denominator : 0.0;
    }
}
