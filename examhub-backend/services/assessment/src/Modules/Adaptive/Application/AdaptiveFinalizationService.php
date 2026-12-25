<?php

declare(strict_types=1);

namespace ExamHub\Assessment\Modules\Adaptive\Application;

use ExamHub\Assessment\Modules\Adaptive\Domain\AdaptiveFinalizationRepository;
use ExamHub\Assessment\Modules\Adaptive\Domain\AdaptiveResultScorer;
use ExamHub\Assessment\Modules\Adaptive\Domain\AdaptiveSessionRepository;

final class AdaptiveFinalizationService
{
    public function __construct(
        private AdaptiveSessionRepository $sessions,
        private AdaptiveFinalizationRepository $finalization,
        private AdaptiveResultScorer $scorer,
    ) {
    }

    /** @param array<string, mixed> $stoppingDecision @return array{status: string, result?: array<string, mixed>} */
    public function finalize(string $studentId, string $sessionId, array $stoppingDecision): array
    {
        if (($stoppingDecision['stop'] ?? false) !== true
            || !in_array($stoppingDecision['reason'] ?? '', [
                'precision', 'maximum_length', 'time_limit', 'item_bank_exhausted', 'classification', 'invalidated',
            ], true)) {
            throw new \InvalidArgumentException('Adaptive session has no valid stopping decision.');
        }
        $session = $this->sessions->findForStudent($sessionId, $studentId);
        if ($session === null) {
            throw new \RuntimeException('Adaptive session was not found for this student.');
        }
        $responses = is_array($session['history'] ?? null) ? $session['history'] : [];
        $result = $this->scorer->score(
            $responses,
            (float) ($session['currentAbility'] ?? NAN),
            (float) ($session['posteriorVariance'] ?? NAN),
            (float) ($session['scaleSlope'] ?? 1.0),
            (float) ($session['scaleIntercept'] ?? 0.0),
            (bool) ($stoppingDecision['valid'] ?? false),
            (bool) ($stoppingDecision['precisionMet'] ?? false),
        );
        $result['stoppingReason'] = (string) $stoppingDecision['reason'];
        $stored = $this->finalization->finalize($sessionId, $studentId, $result['stoppingReason'], $result);
        if (($stored['status'] ?? '') === 'finalized' || ($stored['status'] ?? '') === 'duplicate') {
            $releasePolicy = (string) ($session['configuration']['resultReleasePolicy'] ?? 'teacher_approval');
            $stored['resultReleased'] = $releasePolicy === 'immediate'
                ? $this->finalization->releaseImmediately($sessionId, $studentId)
                : (bool) ($stored['result']['resultReleased'] ?? false);
        }
        return $stored;
    }

    /** @return array<string, mixed>|null */
    public function resultForStudent(string $studentId, string $sessionId): ?array
    {
        return $this->finalization->getForStudent($sessionId, $studentId);
    }
}
