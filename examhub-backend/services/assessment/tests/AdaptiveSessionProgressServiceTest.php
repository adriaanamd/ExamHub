<?php

declare(strict_types=1);

require_once __DIR__ . '/../bootstrap/autoload.php';

use ExamHub\Assessment\Modules\Adaptive\Application\AdaptiveFinalizationService;
use ExamHub\Assessment\Modules\Adaptive\Application\AdaptiveNextItemService;
use ExamHub\Assessment\Modules\Adaptive\Application\AdaptiveSessionDeliveryService;
use ExamHub\Assessment\Modules\Adaptive\Application\AdaptiveSessionProgressService;
use ExamHub\Assessment\Modules\Adaptive\Domain\AdaptiveFinalizationRepository;
use ExamHub\Assessment\Modules\Adaptive\Domain\AdaptiveResultScorer;
use ExamHub\Assessment\Modules\Adaptive\Domain\AdaptiveSessionRepository;
use ExamHub\Assessment\Modules\Adaptive\Domain\ContentQuotaFeasibility;
use ExamHub\Assessment\Modules\Adaptive\Domain\MaximumInformationSelector;
use ExamHub\Assessment\Modules\Adaptive\Domain\RandomizedInformationSelector;

$repository = new class implements AdaptiveSessionRepository {
    public array $session = [];
    public function findForStudent(string $sessionId, string $studentId): ?array { return $sessionId === 'session-1' && $studentId === 'student-1' ? $this->session : null; }
    public function findResponseByIdempotencyKey(string $sessionId, string $idempotencyHash): ?array { return null; }
    public function recordResponse(array $response): array { return ['status' => 'conflict']; }
    public function claimNextItem(string $sessionId, string $studentId, int $expectedVersion, string $itemId, string $revisionSha256, string $exposureWindow, int $maximumExposure): array { return ['status' => 'conflict', 'activeItemId' => null]; }
};
$finalizationRepository = new class implements AdaptiveFinalizationRepository {
    public array $calls = [];
    public function finalize(string $sessionId, string $studentId, string $stoppingReason, array $result): array
    {
        $this->calls[] = compact('sessionId', 'studentId', 'stoppingReason', 'result');
        return ['status' => 'finalized', 'result' => $result + ['stoppingReason' => $stoppingReason]];
    }
    public function releaseImmediately(string $sessionId, string $studentId): bool { return false; }
    public function getForStudent(string $sessionId, string $studentId): ?array
    {
        return ['completionStatus' => 'completed', 'stoppingReason' => 'maximum_length', 'resultReleased' => true,
            'administeredCount' => 2, 'correctCount' => 1, 'rawPercentage' => 50.0, 'ability' => 0.25,
            'posteriorVariance' => 0.5, 'abilityStandardError' => sqrt(0.5), 'scaledScore' => 52.5,
            'scaledStandardError' => 7.071, 'precisionMet' => false];
    }
};
$nextItem = new AdaptiveNextItemService($repository, new AdaptiveSessionDeliveryService($repository), new MaximumInformationSelector(), new RandomizedInformationSelector(), new ContentQuotaFeasibility());
$finalizer = new AdaptiveFinalizationService($repository, $finalizationRepository, new AdaptiveResultScorer());
$progress = new AdaptiveSessionProgressService($repository, $nextItem, $finalizer, static fn (): int => 1);

$repository->session = [
    'sessionId' => 'session-1', 'studentId' => 'student-1', 'state' => 'active', 'history' => [
        ['itemId' => 'q-1', 'correct' => true], ['itemId' => 'q-2', 'correct' => false],
    ],
    'bankItems' => [], 'currentAbility' => 0.25, 'posteriorVariance' => 0.5,
    'deadlineAt' => '2099-01-01 00:00:00', 'scaleSlope' => 10.0, 'scaleIntercept' => 50.0,
    'configuration' => ['minimumLength' => 2, 'maximumLength' => 2, 'precisionTarget' => 0.1, 'exhaustionPolicy' => 'invalidate', 'maximumExposure' => 10],
];
$maximum = $progress->next('student-1', 'session-1');
if (($maximum['stoppingReason'] ?? '') !== 'maximum_length' || ($maximum['resultReleased'] ?? true) !== false
    || $maximum['result'] !== null || ($finalizationRepository->calls[0]['result']['precisionMet'] ?? true) !== false) {
    fwrite(STDERR, "Maximum-length stopping was not finalized separately from precision or teacher result release.\n");
    exit(1);
}
$repository->session = [
    'sessionId' => 'session-1', 'studentId' => 'student-1', 'state' => 'completed', 'history' => [],
    'bankItems' => [], 'currentAbility' => 0.25, 'posteriorVariance' => 0.5,
    'configuration' => ['minimumLength' => 2, 'maximumLength' => 2],
];
$recoveredResult = $progress->next('student-1', 'session-1');
if (($recoveredResult['resultReleased'] ?? false) !== true
    || ($recoveredResult['result']['stoppingReason'] ?? '') !== 'maximum_length') {
    fwrite(STDERR, "A completed adaptive result could not be recovered after a network interruption.\n");
    exit(1);
}

$repository->session = [
    'sessionId' => 'session-1', 'studentId' => 'student-1', 'state' => 'active', 'history' => [],
    'bankItems' => [], 'currentAbility' => 0.0, 'posteriorVariance' => 1.0,
    'deadlineAt' => '2099-01-01 00:00:00', 'configuration' => [
        'minimumLength' => 1, 'maximumLength' => 3, 'precisionTarget' => 0.1, 'exhaustionPolicy' => 'invalidate', 'maximumExposure' => 10,
    ],
];
$exhausted = $progress->next('student-1', 'session-1');
if (($exhausted['status'] ?? '') !== 'invalidated' || ($exhausted['stoppingReason'] ?? '') !== 'item_bank_exhausted') {
    fwrite(STDERR, "Item-bank exhaustion did not follow the configured invalidation policy.\n");
    exit(1);
}

fwrite(STDOUT, "Adaptive session progress and stopping tests passed.\n");
