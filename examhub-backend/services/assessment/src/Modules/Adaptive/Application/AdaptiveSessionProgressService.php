<?php

declare(strict_types=1);

namespace ExamHub\Assessment\Modules\Adaptive\Application;

use DateTimeImmutable;
use DateTimeZone;
use ExamHub\Assessment\Modules\Adaptive\Domain\AdaptiveSessionRepository;
use ExamHub\Assessment\Modules\Adaptive\Domain\AdaptiveStoppingPolicy;
use ExamHub\SharedKernel\Support\ApiException;

final class AdaptiveSessionProgressService
{
    private \Closure $clock;

    public function __construct(
        private AdaptiveSessionRepository $sessions,
        private AdaptiveNextItemService $nextItem,
        private AdaptiveFinalizationService $finalization,
        ?\Closure $clock = null,
    ) {
        $this->clock = $clock ?? static fn (): int => time();
    }

    /** @return array<string, mixed> */
    public function next(string $studentId, string $sessionId): array
    {
        $session = $this->sessions->findForStudent($sessionId, $studentId);
        if ($session === null) {
            throw new ApiException(404, 'Adaptive session was not found for this student.');
        }
        $configuration = is_array($session['configuration'] ?? null) ? $session['configuration'] : [];
        if (($session['state'] ?? '') !== 'active') {
            if (!in_array($session['state'] ?? '', ['completed', 'invalidated'], true)) {
                throw new ApiException(409, 'Adaptive session is not active.');
            }
            $result = $this->finalization->resultForStudent($studentId, $sessionId);
            if ($result === null) {
                throw new ApiException(409, 'Adaptive session final result is not available.');
            }
            $release = (bool) ($result['resultReleased'] ?? false);
            return [
                'status' => ($result['completionStatus'] ?? '') === 'invalidated' ? 'invalidated' : 'completed',
                'sessionId' => $sessionId,
                'stoppingReason' => (string) ($result['stoppingReason'] ?? ''),
                'resultReleased' => $release,
                'result' => $release ? $result : null,
            ];
        }
        $history = is_array($session['history'] ?? null) ? $session['history'] : [];
        $administered = count($history);
        $ability = (float) ($session['currentAbility'] ?? NAN);
        $variance = (float) ($session['posteriorVariance'] ?? NAN);
        if (!is_finite($variance) || $variance < 0.0) {
            throw new ApiException(409, 'Adaptive session measurement state is invalid.');
        }
        $policy = new AdaptiveStoppingPolicy(
            (int) ($configuration['minimumLength'] ?? 1),
            (int) ($configuration['maximumLength'] ?? 1),
            (float) ($configuration['precisionTarget'] ?? 0.3),
            (string) ($configuration['exhaustionPolicy'] ?? 'invalidate'),
            isset($configuration['classificationThreshold']) ? (float) $configuration['classificationThreshold'] : null,
        );
        $deadlineEpoch = $this->deadlineEpoch((string) ($session['deadlineAt'] ?? ''));
        $coverageSatisfied = $this->coverageSatisfied($history, $session['bankItems'] ?? [], $configuration);
        $decision = $policy->evaluate(
            $administered,
            sqrt($variance),
            $coverageSatisfied,
            ($this->clock)(),
            $deadlineEpoch,
            false,
            is_finite($ability) ? $ability : null,
        );
        if ($decision['stop']) {
            return $this->finalize($studentId, $sessionId, $decision, $configuration);
        }

        $delivery = $this->nextItem->next($studentId, $sessionId);
        if (($delivery['status'] ?? '') !== 'exhausted') {
            return $delivery;
        }
        $decision = $policy->evaluate(
            $administered,
            sqrt($variance),
            $coverageSatisfied,
            ($this->clock)(),
            $deadlineEpoch,
            true,
            is_finite($ability) ? $ability : null,
        );
        return $this->finalize($studentId, $sessionId, $decision, $configuration);
    }

    /** @param array<string, mixed> $decision @param array<string, mixed> $configuration @return array<string, mixed> */
    private function finalize(string $studentId, string $sessionId, array $decision, array $configuration): array
    {
        $stored = $this->finalization->finalize($studentId, $sessionId, $decision);
        if (!in_array($stored['status'] ?? '', ['finalized', 'duplicate'], true)) {
            throw new ApiException(409, 'Adaptive result could not be finalized safely.');
        }
        $result = is_array($stored['result'] ?? null) ? $stored['result'] : [];
        $release = (bool) ($stored['resultReleased'] ?? false);
        return [
            'status' => ($result['completionStatus'] ?? '') === 'invalidated' ? 'invalidated' : 'completed',
            'sessionId' => $sessionId,
            'stoppingReason' => (string) ($result['stoppingReason'] ?? $decision['reason']),
            'resultReleased' => $release,
            'result' => $release ? $result : null,
        ];
    }

    /** @param array<int, array<string, mixed>> $history @param mixed $rawBank @param array<string, mixed> $configuration */
    private function coverageSatisfied(array $history, mixed $rawBank, array $configuration): bool
    {
        $bank = [];
        foreach (is_array($rawBank) ? $rawBank : [] as $item) {
            if (is_array($item) && trim((string) ($item['itemId'] ?? '')) !== '') {
                $bank[(string) $item['itemId']] = trim((string) ($item['topic'] ?? ''));
            }
        }
        $administered = [];
        $topicCounts = [];
        foreach ($history as $response) {
            if (!is_array($response)) {
                continue;
            }
            $itemId = (string) ($response['itemId'] ?? '');
            if ($itemId !== '') {
                $administered[$itemId] = true;
                $topic = $bank[$itemId] ?? '';
                if ($topic !== '') {
                    $topicCounts[$topic] = (int) ($topicCounts[$topic] ?? 0) + 1;
                }
            }
        }
        foreach (is_array($configuration['mandatoryItemIds'] ?? null) ? $configuration['mandatoryItemIds'] : [] as $itemId) {
            if (!isset($administered[(string) $itemId])) {
                return false;
            }
        }
        foreach (is_array($configuration['topicQuotas'] ?? null) ? $configuration['topicQuotas'] : [] as $topic => $quota) {
            if (!is_array($quota) || (int) ($topicCounts[(string) $topic] ?? 0) < (int) ($quota['minimum'] ?? 0)
                || (int) ($topicCounts[(string) $topic] ?? 0) > (int) ($quota['maximum'] ?? PHP_INT_MAX)) {
                return false;
            }
        }
        return true;
    }

    private function deadlineEpoch(string $deadline): int
    {
        if (trim($deadline) === '') {
            throw new ApiException(409, 'Adaptive session deadline is unavailable.');
        }
        try {
            return (new DateTimeImmutable($deadline, new DateTimeZone('UTC')))->getTimestamp();
        } catch (\Throwable) {
            throw new ApiException(409, 'Adaptive session deadline is invalid.');
        }
    }
}
