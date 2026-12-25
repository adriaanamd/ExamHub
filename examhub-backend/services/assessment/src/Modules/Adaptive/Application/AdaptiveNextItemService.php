<?php

declare(strict_types=1);

namespace ExamHub\Assessment\Modules\Adaptive\Application;

use ExamHub\Assessment\Modules\Adaptive\Domain\AdaptiveSessionRepository;
use ExamHub\Assessment\Modules\Adaptive\Domain\ContentQuotaFeasibility;
use ExamHub\Assessment\Modules\Adaptive\Domain\MaximumInformationSelector;
use ExamHub\Assessment\Modules\Adaptive\Domain\RandomizedInformationSelector;

final class AdaptiveNextItemService
{
    public function __construct(
        private AdaptiveSessionRepository $sessions,
        private AdaptiveSessionDeliveryService $delivery,
        private MaximumInformationSelector $maximumInformation,
        private RandomizedInformationSelector $randomizedInformation,
        private ContentQuotaFeasibility $feasibility,
    ) {
    }

    /** @return array{status: string, sessionId: string, item?: array<string, mixed>, administeredCount: int} */
    public function next(string $studentId, string $sessionId, ?int $simulationSeed = null): array
    {
        $session = $this->sessions->findForStudent($sessionId, $studentId);
        if ($session === null) {
            throw new \RuntimeException('Adaptive session was not found for this student.');
        }
        if (($session['state'] ?? '') !== 'active') {
            throw new \RuntimeException('Adaptive session is not active.');
        }
        $configuration = is_array($session['configuration'] ?? null) ? $session['configuration'] : [];
        $history = is_array($session['history'] ?? null) ? $session['history'] : [];
        $administered = array_values(array_unique(array_filter(array_map(
            static fn (array $response): string => trim((string) ($response['itemId'] ?? '')),
            array_filter($history, 'is_array'),
        ))));
        $maximumLength = (int) ($configuration['maximumLength'] ?? 0);
        if ($maximumLength < 1 || count($administered) >= $maximumLength) {
            return ['status' => 'exhausted', 'sessionId' => $sessionId, 'administeredCount' => count($administered)];
        }
        $maximumExposure = (int) ($configuration['maximumExposure'] ?? 0);
        $exposureWindow = (string) ($configuration['exposureWindow'] ?? 'default');
        if ($maximumExposure < 1 || $exposureWindow === '') {
            throw new \RuntimeException('Adaptive exposure configuration is invalid.');
        }

        $activeItemId = trim((string) ($session['activeItemId'] ?? ''));
        $bankItems = is_array($session['bankItems'] ?? null) ? $session['bankItems'] : [];
        if ($activeItemId !== '') {
            $activeItem = is_array($session['activeItem'] ?? null) ? $session['activeItem'] : [];
            return $this->deliver($studentId, $sessionId, $activeItemId, $activeItem, $exposureWindow, $maximumExposure);
        }

        $pilotMode = ($configuration['pilotMode'] ?? false) === true;
        $excluded = $this->stringList($configuration['excludedItemIds'] ?? []);
        $eligibleItems = [];
        foreach ($bankItems as $item) {
            if (!is_array($item)) {
                continue;
            }
            $itemId = trim((string) ($item['itemId'] ?? ''));
            $status = (string) ($item['status'] ?? '');
            if ($itemId === '' || in_array($itemId, $administered, true) || in_array($itemId, $excluded, true)
                || !in_array($status, $pilotMode ? ['calibrated', 'provisional'] : ['calibrated'], true)) {
                continue;
            }
            $eligibleItems[] = $item;
        }
        $selectionPool = $this->contentFeasiblePool($eligibleItems, $bankItems, $configuration, $administered, $maximumLength);
        if ($selectionPool === []) {
            return ['status' => 'exhausted', 'sessionId' => $sessionId, 'administeredCount' => count($administered)];
        }

        $mandatory = array_values(array_diff($this->stringList($configuration['mandatoryItemIds'] ?? []), $administered));
        if ($mandatory !== []) {
            $mandatoryCandidates = array_values(array_filter(
                $selectionPool,
                static fn (array $item): bool => (string) ($item['itemId'] ?? '') === $mandatory[0],
            ));
            if ($mandatoryCandidates === []) {
                throw new \RuntimeException('A mandatory adaptive item is unavailable under current bank and content constraints.');
            }
            $chosen = $mandatoryCandidates[0];
        } else {
            $strategy = (string) ($configuration['selectionStrategy'] ?? 'max_information');
            $ability = (float) ($session['currentAbility'] ?? NAN);
            $allowProvisional = $pilotMode;
            if ($strategy === 'max_information') {
                $selection = $this->maximumInformation->select($selectionPool, $ability, $administered, allowProvisional: $allowProvisional);
            } elseif ($strategy === 'randomesque') {
                $selection = $this->randomizedInformation->selectRandomesque(
                    $selectionPool,
                    $ability,
                    max(1, min(20, (int) ($configuration['randomesqueTopK'] ?? 5))),
                    $administered,
                    $simulationSeed,
                    $allowProvisional,
                );
            } elseif ($strategy === 'posterior_weighted') {
                $selection = $this->randomizedInformation->selectPosteriorWeighted(
                    $selectionPool,
                    $this->posteriorNodes($ability, (float) ($session['posteriorVariance'] ?? NAN)),
                    $administered,
                    $allowProvisional,
                );
            } else {
                throw new \RuntimeException('Adaptive item selection strategy is unsupported.');
            }
            $chosenId = (string) ($selection['itemId'] ?? '');
            $chosen = null;
            foreach ($selectionPool as $item) {
                if (($item['itemId'] ?? '') === $chosenId) {
                    $chosen = $item;
                    break;
                }
            }
            if (!is_array($chosen)) {
                return ['status' => 'exhausted', 'sessionId' => $sessionId, 'administeredCount' => count($administered)];
            }
        }

        return $this->deliver($studentId, $sessionId, (string) $chosen['itemId'], $chosen, $exposureWindow, $maximumExposure);
    }

    /** @param array<string, mixed> $item @return array<string, mixed> */
    private function deliver(string $studentId, string $sessionId, string $itemId, array $item, string $window, int $maximumExposure): array
    {
        $revision = (string) ($item['revisionSha256'] ?? '');
        if (strlen($revision) !== 64) {
            throw new \RuntimeException('Adaptive item revision is unavailable for reservation.');
        }
        return ['status' => 'item'] + $this->delivery->deliver($studentId, $sessionId, $itemId, $revision, $window, $maximumExposure);
    }

    /** @param array<int, array<string, mixed>> $eligibleItems @param array<int, array<string, mixed>> $bankItems @param array<string, mixed> $configuration @param array<int, string> $administered @return array<int, array<string, mixed>> */
    private function contentFeasiblePool(array $eligibleItems, array $bankItems, array $configuration, array $administered, int $maximumLength): array
    {
        $minimumLength = (int) ($configuration['minimumLength'] ?? 0);
        if ($minimumLength < 1 || $maximumLength < $minimumLength) {
            throw new \RuntimeException('Adaptive examination length configuration is invalid.');
        }
        $eligibleById = [];
        foreach ($eligibleItems as $item) {
            $eligibleById[(string) $item['itemId']] = true;
        }
        $feasibilityItems = [];
        foreach ($bankItems as $item) {
            if (!is_array($item)) {
                continue;
            }
            $itemId = trim((string) ($item['itemId'] ?? ''));
            if ($itemId !== '') {
                $feasibilityItems[] = [
                    'itemId' => $itemId,
                    'topic' => isset($item['topic']) ? (string) $item['topic'] : null,
                    'eligible' => isset($eligibleById[$itemId]) || in_array($itemId, $administered, true),
                ];
            }
        }
        $topicQuotas = is_array($configuration['topicQuotas'] ?? null) ? $configuration['topicQuotas'] : [];
        $mandatory = $this->stringList($configuration['mandatoryItemIds'] ?? []);
        $excluded = $this->stringList($configuration['excludedItemIds'] ?? []);
        $pool = [];
        foreach ($eligibleItems as $candidate) {
            $selected = [...$administered, (string) $candidate['itemId']];
            $result = $this->feasibility->check(
                $feasibilityItems,
                $topicQuotas,
                $mandatory,
                $excluded,
                $minimumLength,
                $maximumLength,
                $selected,
            );
            if ($result['feasible']) {
                $pool[] = $candidate;
            }
        }
        return $pool;
    }

    /** @return array<int, array{ability: float, weight: float}> */
    private function posteriorNodes(float $mean, float $variance): array
    {
        if (!is_finite($mean) || !is_finite($variance) || $variance < 0.0) {
            throw new \RuntimeException('Adaptive posterior state is invalid.');
        }
        $standardDeviation = sqrt(max($variance, 1.0e-8));
        $nodes = [];
        $weightSum = 0.0;
        for ($index = 0; $index <= 40; $index++) {
            $z = -4.0 + 0.2 * $index;
            $weight = exp(-0.5 * $z * $z);
            $nodes[] = ['ability' => $mean + $standardDeviation * $z, 'weight' => $weight];
            $weightSum += $weight;
        }
        foreach ($nodes as &$node) {
            $node['weight'] /= $weightSum;
        }
        unset($node);
        return $nodes;
    }

    /** @return array<int, string> */
    private function stringList(mixed $value): array
    {
        if (!is_array($value)) {
            return [];
        }
        return array_values(array_filter(array_map(static fn (mixed $entry): string => trim((string) $entry), $value)));
    }
}
