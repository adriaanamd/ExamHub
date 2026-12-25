<?php

declare(strict_types=1);

namespace ExamHub\Assessment\Modules\Adaptive\Application;

use ExamHub\Assessment\Modules\Adaptive\Domain\AbilityEstimatorPort;
use ExamHub\Assessment\Modules\Adaptive\Domain\AdaptiveSessionRepository;

final class AdaptiveResponseService
{
    public function __construct(
        private AdaptiveSessionRepository $repository,
        private ExactAnswerScorer $scorer,
        private AbilityEstimatorPort $abilityEstimator,
    ) {
    }

    /** @return array{status: string, response?: array<string, mixed>} */
    public function submit(
        string $studentId,
        string $sessionId,
        string $itemId,
        mixed $response,
        string $idempotencyKey,
    ): array {
        $idempotencyKey = trim($idempotencyKey);
        if ($studentId === '' || $sessionId === '' || $itemId === '' || $idempotencyKey === '' || strlen($idempotencyKey) > 255) {
            throw new \InvalidArgumentException('Adaptive response identifiers are invalid.');
        }
        $session = $this->repository->findForStudent($sessionId, $studentId);
        if ($session === null) {
            throw new \RuntimeException('Adaptive session was not found for this student.');
        }
        $idempotencyHash = hash('sha256', $idempotencyKey);
        $existing = $this->repository->findResponseByIdempotencyKey($sessionId, $idempotencyHash);
        if ($existing !== null) {
            return ['status' => 'duplicate', 'response' => $existing];
        }
        if (($session['state'] ?? '') !== 'active' || (string) ($session['activeItemId'] ?? '') !== $itemId) {
            throw new \RuntimeException('Response does not match the active item in this adaptive session.');
        }
        $activeItem = $session['activeItem'] ?? null;
        if (!is_array($activeItem) || (string) ($activeItem['itemId'] ?? '') !== $itemId) {
            throw new \RuntimeException('The active calibrated item snapshot is unavailable.');
        }
        $correct = $this->scorer->isCorrect($response, $activeItem);
        $history = is_array($session['history'] ?? null) ? $session['history'] : [];
        $history[] = ['itemId' => $itemId, 'correct' => $correct];
        $items = is_array($session['calibratedItems'] ?? null) ? $session['calibratedItems'] : [];
        $items[$itemId] = $activeItem;
        $estimate = $this->abilityEstimator->estimate(
            $history,
            $items,
            (string) ($session['estimator'] ?? 'eap'),
            is_array($session['prior'] ?? null) ? $session['prior'] : ['mean' => 0.0, 'standardDeviation' => 1.0],
        );
        $ability = (float) ($estimate['ability'] ?? NAN);
        $variance = (float) ($estimate['variance'] ?? NAN);
        if (!is_finite($ability) || !is_finite($variance) || $variance < 0.0) {
            throw new \RuntimeException('Ability estimator returned invalid numerical results.');
        }
        $stored = $this->repository->recordResponse([
            'sessionId' => $sessionId,
            'studentId' => $studentId,
            'itemId' => $itemId,
            'itemRevisionSha256' => (string) ($activeItem['revisionSha256'] ?? ''),
            'exposureWindow' => (string) ($session['exposureWindow'] ?? 'default'),
            'response' => $response,
            'correct' => $correct,
            'idempotencyHash' => $idempotencyHash,
            'ability' => $ability,
            'variance' => $variance,
            'expectedVersion' => (int) ($session['version'] ?? -1),
        ]);
        if (($stored['status'] ?? '') === 'conflict') {
            throw new \RuntimeException('Adaptive session changed while the response was being recorded.');
        }
        return $stored;
    }
}
