<?php

declare(strict_types=1);

namespace ExamHub\Assessment\Modules\Adaptive\Domain;

final class ContentQuotaFeasibility
{
    /**
     * @param array<int, array{itemId: string, topic: ?string, eligible: bool}> $items
     * @param array<string, array{minimum: int, maximum: int}> $topicQuotas
     * @param array<int, string> $mandatoryItemIds
     * @param array<int, string> $excludedItemIds
     * @return array{feasible: bool, reasons: array<int, string>, availableItemCount: int}
     */
    public function check(
        array $items,
        array $topicQuotas,
        array $mandatoryItemIds,
        array $excludedItemIds,
        int $minimumLength,
        int $maximumLength,
        array $selectedItemIds = [],
    ): array {
        if ($minimumLength < 1 || $maximumLength < $minimumLength) {
            throw new \InvalidArgumentException('Examination length bounds are invalid.');
        }
        $excluded = array_fill_keys($excludedItemIds, true);
        $selected = array_fill_keys($selectedItemIds, true);
        $byId = [];
        foreach ($items as $item) {
            $itemId = trim((string) ($item['itemId'] ?? ''));
            if ($itemId !== '' && ($item['eligible'] ?? false) === true && !isset($excluded[$itemId])) {
                $byId[$itemId] = $item;
            }
        }
        $reasons = [];
        foreach ($mandatoryItemIds as $mandatoryId) {
            if (!isset($byId[$mandatoryId])) {
                $reasons[] = 'mandatory_item_unavailable:' . $mandatoryId;
            }
        }
        $availableItemCount = count(array_diff_key($byId, $selected));
        if (count(array_intersect_key($selected, $byId)) > $maximumLength) {
            $reasons[] = 'selected_items_exceed_maximum_length';
        }
        if (count($byId) < $minimumLength) {
            $reasons[] = 'insufficient_eligible_items_for_minimum_length';
        }

        $selectedTopics = [];
        foreach ($selected as $itemId => $_) {
            if (isset($byId[$itemId])) {
                $topic = trim((string) ($byId[$itemId]['topic'] ?? ''));
                if ($topic !== '') {
                    $selectedTopics[$topic] = (int) ($selectedTopics[$topic] ?? 0) + 1;
                }
            }
        }
        $requiredRemaining = 0;
        foreach ($topicQuotas as $topic => $quota) {
            $minimum = (int) ($quota['minimum'] ?? -1);
            $maximum = (int) ($quota['maximum'] ?? -1);
            if ($minimum < 0 || $maximum < $minimum || $maximum > $maximumLength) {
                throw new \InvalidArgumentException('Topic quota bounds are invalid.');
            }
            $selectedCount = (int) ($selectedTopics[$topic] ?? 0);
            $topicAvailable = 0;
            foreach ($byId as $itemId => $item) {
                if (!isset($selected[$itemId]) && trim((string) ($item['topic'] ?? '')) === $topic) {
                    $topicAvailable++;
                }
            }
            $deficit = max(0, $minimum - $selectedCount);
            $requiredRemaining += $deficit;
            if ($selectedCount > $maximum) {
                $reasons[] = 'topic_maximum_exceeded:' . $topic;
            }
            if ($topicAvailable < $deficit) {
                $reasons[] = 'topic_minimum_unreachable:' . $topic;
            }
        }
        $slotsRemaining = max(0, $maximumLength - count(array_intersect_key($selected, $byId)));
        if ($requiredRemaining > $slotsRemaining) {
            $reasons[] = 'topic_minima_exceed_remaining_length';
        }
        return [
            'feasible' => $reasons === [],
            'reasons' => array_values(array_unique($reasons)),
            'availableItemCount' => $availableItemCount,
        ];
    }
}
