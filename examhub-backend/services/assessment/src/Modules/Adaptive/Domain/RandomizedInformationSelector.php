<?php

declare(strict_types=1);

namespace ExamHub\Assessment\Modules\Adaptive\Domain;

final class RandomizedInformationSelector
{
    /**
     * @param array<int, array<string, mixed>> $items
     * @param array<int, string> $administeredItemIds
     * @param array<int, array{ability: float, weight: float}> $posterior
     * @return array{itemId: string, selectionScore: float, candidateCount: int}|null
     */
    public function selectRandomesque(
        array $items,
        float $ability,
        int $topK,
        array $administeredItemIds = [],
        ?int $simulationSeed = null,
        bool $allowProvisional = false,
    ): ?array {
        if ($topK < 1 || !is_finite($ability)) {
            throw new \InvalidArgumentException('Randomesque configuration is invalid.');
        }
        $ranked = $this->rank($items, $administeredItemIds, fn (array $item): float => $this->information($item, $ability), $allowProvisional);
        if ($ranked === []) {
            return null;
        }
        $candidates = array_slice($ranked, 0, $topK);
        $index = $simulationSeed === null
            ? random_int(0, count($candidates) - 1)
            : hexdec(substr(hash('sha256', $simulationSeed . '|' . implode('|', array_column($candidates, 'itemId'))), 0, 8)) % count($candidates);
        return $candidates[$index] + ['candidateCount' => count($candidates)];
    }

    /**
     * @param array<int, array<string, mixed>> $items
     * @param array<int, array{ability: float, weight: float}> $posterior
     * @param array<int, string> $administeredItemIds
     * @return array{itemId: string, selectionScore: float, candidateCount: int}|null
     */
    public function selectPosteriorWeighted(
        array $items,
        array $posterior,
        array $administeredItemIds = [],
        bool $allowProvisional = false,
    ): ?array {
        if ($posterior === []) {
            throw new \InvalidArgumentException('Posterior distribution cannot be empty.');
        }
        $weightSum = 0.0;
        foreach ($posterior as $node) {
            if (!is_finite($node['ability'] ?? NAN) || !is_finite($node['weight'] ?? NAN) || $node['weight'] < 0.0) {
                throw new \InvalidArgumentException('Posterior nodes must have finite ability and nonnegative weight.');
            }
            $weightSum += $node['weight'];
        }
        if (abs($weightSum - 1.0) > 1.0e-8) {
            throw new \InvalidArgumentException('Posterior weights must sum to one.');
        }
        $ranked = $this->rank($items, $administeredItemIds, function (array $item) use ($posterior): float {
            $sum = 0.0;
            foreach ($posterior as $node) {
                $sum += $node['weight'] * $this->information($item, $node['ability']);
            }
            return $sum;
        }, $allowProvisional);
        return $ranked === [] ? null : ($ranked[0] + ['candidateCount' => count($ranked)]);
    }

    /** @param array<int, array<string, mixed>> $items @param array<int, string> $administered @return array<int, array{itemId: string, selectionScore: float}> */
    private function rank(array $items, array $administered, callable $score, bool $allowProvisional): array
    {
        $used = array_fill_keys($administered, true);
        $ranked = [];
        foreach ($items as $item) {
            $itemId = trim((string) ($item['itemId'] ?? ''));
            $allowedStatus = $allowProvisional ? ['calibrated', 'provisional'] : ['calibrated'];
            if ($itemId === '' || isset($used[$itemId]) || !in_array($item['status'] ?? '', $allowedStatus, true)) {
                continue;
            }
            $information = $score($item);
            if ($information > 1.0e-12) {
                $ranked[] = ['itemId' => $itemId, 'selectionScore' => $information];
            }
        }
        usort($ranked, static fn (array $left, array $right): int =>
            ($right['selectionScore'] <=> $left['selectionScore']) ?: strcmp($left['itemId'], $right['itemId']));
        return $ranked;
    }

    /** @param array<string, mixed> $item */
    private function information(array $item, float $ability): float
    {
        $model = (string) ($item['model'] ?? '');
        $difficulty = (float) ($item['difficulty'] ?? NAN);
        $a = $model === 'rasch' ? 1.0 : (float) ($item['discrimination'] ?? NAN);
        $c = $model === '3pl' ? (float) ($item['guessing'] ?? NAN) : 0.0;
        if (!in_array($model, ['rasch', '2pl', '3pl'], true) || !is_finite($difficulty)
            || !is_finite($a) || $a <= 0.0 || !is_finite($c) || $c < 0.0 || $c >= 1.0) {
            throw new \InvalidArgumentException('Selection item parameters are invalid.');
        }
        $linear = max(-700.0, min(700.0, $a * ($ability - $difficulty)));
        $s = $linear >= 0.0 ? 1.0 / (1.0 + exp(-$linear)) : exp($linear) / (1.0 + exp($linear));
        $p = $c + (1.0 - $c) * $s;
        $derivative = (1.0 - $c) * $a * $s * (1.0 - $s);
        return $p > 1.0e-15 && $p < 1.0 - 1.0e-15 ? ($derivative ** 2) / ($p * (1.0 - $p)) : 0.0;
    }
}
