<?php

declare(strict_types=1);

require_once __DIR__ . '/../bootstrap/autoload.php';

use ExamHub\Assessment\Modules\Adaptive\Application\AdaptiveFinalizationService;
use ExamHub\Assessment\Modules\Adaptive\Domain\AdaptiveFinalizationRepository;
use ExamHub\Assessment\Modules\Adaptive\Domain\AdaptiveResultScorer;
use ExamHub\Assessment\Modules\Adaptive\Domain\AdaptiveSessionRepository;

$sessions = new class implements AdaptiveSessionRepository {
    public function findForStudent(string $sessionId, string $studentId): ?array
    {
        return ['sessionId' => $sessionId, 'studentId' => $studentId, 'history' => [
            ['itemId' => 'q1', 'correct' => true], ['itemId' => 'q2', 'correct' => false],
        ], 'currentAbility' => 0.5, 'posteriorVariance' => 0.25, 'scaleSlope' => 10.0, 'scaleIntercept' => 50.0];
    }
    public function findResponseByIdempotencyKey(string $sessionId, string $idempotencyHash): ?array { return null; }
    public function recordResponse(array $response): array { return ['status' => 'conflict']; }
    public function claimNextItem(string $sessionId, string $studentId, int $expectedVersion, string $itemId, string $revisionSha256, string $exposureWindow, int $maximumExposure): array { return ['status' => 'conflict', 'activeItemId' => null]; }
};
$finalization = new class implements AdaptiveFinalizationRepository {
    public array $call = [];
    public bool $released = false;
    public function finalize(string $sessionId, string $studentId, string $stoppingReason, array $result): array
    {
        $this->call = compact('sessionId', 'studentId', 'stoppingReason', 'result');
        return ['status' => 'finalized', 'result' => $result];
    }
    public function releaseImmediately(string $sessionId, string $studentId): bool { return $this->released; }
    public function getForStudent(string $sessionId, string $studentId): ?array { return null; }
};
$service = new AdaptiveFinalizationService($sessions, $finalization, new AdaptiveResultScorer());
$completed = $service->finalize('student-1', 'session-1', [
    'stop' => true, 'valid' => true, 'reason' => 'maximum_length', 'precisionMet' => false,
]);
if ($completed['status'] !== 'finalized' || $completed['result']['rawPercentage'] !== 50.0
    || $completed['result']['scaledScore'] !== 55.0 || $completed['result']['scaledStandardError'] !== 5.0
    || $completed['result']['stoppingReason'] !== 'maximum_length' || $completed['result']['precisionMet'] !== false) {
    fwrite(STDERR, "Adaptive finalization lost raw, scaled, or stopping-rule detail.\n");
    exit(1);
}
$finalization->released = true;
$sessionsImmediate = new class implements AdaptiveSessionRepository {
    public function findForStudent(string $sessionId, string $studentId): ?array
    {
        return ['history' => [], 'currentAbility' => 0.0, 'posteriorVariance' => 1.0,
            'configuration' => ['resultReleasePolicy' => 'immediate']];
    }
    public function findResponseByIdempotencyKey(string $sessionId, string $idempotencyHash): ?array { return null; }
    public function recordResponse(array $response): array { return ['status' => 'conflict']; }
    public function claimNextItem(string $sessionId, string $studentId, int $expectedVersion, string $itemId, string $revisionSha256, string $exposureWindow, int $maximumExposure): array { return ['status' => 'conflict', 'activeItemId' => null]; }
};
$immediateService = new AdaptiveFinalizationService($sessionsImmediate, $finalization, new AdaptiveResultScorer());
$immediate = $immediateService->finalize('student-1', 'session-2', [
    'stop' => true, 'valid' => true, 'reason' => 'precision', 'precisionMet' => true,
]);
if (($immediate['resultReleased'] ?? false) !== true) {
    fwrite(STDERR, "Immediate adaptive result release was not persisted through the finalization repository.\n");
    exit(1);
}
try {
    $service->finalize('student-1', 'session-1', ['stop' => false, 'reason' => 'none']);
    fwrite(STDERR, "Adaptive result was finalized without a stopping decision.\n");
    exit(1);
} catch (InvalidArgumentException) {
}

fwrite(STDOUT, "Adaptive finalization service tests passed.\n");
