<?php

declare(strict_types=1);

require_once __DIR__ . '/../bootstrap/autoload.php';

use ExamHub\Assessment\Modules\Adaptive\Domain\AbilityEstimatorPort;
use ExamHub\Assessment\Modules\Adaptive\Application\AdaptiveNextItemService;
use ExamHub\Assessment\Modules\Adaptive\Application\AdaptiveFinalizationService;
use ExamHub\Assessment\Modules\Adaptive\Application\AdaptiveResponseService;
use ExamHub\Assessment\Modules\Adaptive\Application\AdaptiveSessionDeliveryService;
use ExamHub\Assessment\Modules\Adaptive\Application\AdaptiveSessionProgressService;
use ExamHub\Assessment\Modules\Adaptive\Application\ExactAnswerScorer;
use ExamHub\Assessment\Modules\Adaptive\Domain\AdaptiveFinalizationRepository;
use ExamHub\Assessment\Modules\Adaptive\Domain\AdaptiveResultScorer;
use ExamHub\Assessment\Modules\Adaptive\Domain\AdaptiveSessionRepository;
use ExamHub\Assessment\Modules\Adaptive\Domain\ContentQuotaFeasibility;
use ExamHub\Assessment\Modules\Adaptive\Domain\MaximumInformationSelector;
use ExamHub\Assessment\Modules\Adaptive\Domain\RandomizedInformationSelector;
use ExamHub\Assessment\Modules\Adaptive\Presentation\AdaptiveSessionController;
use ExamHub\SharedKernel\Http\Request;
use ExamHub\SharedKernel\Support\ApiException;

$revision = str_repeat('b', 64);
$repository = new class($revision) implements AdaptiveSessionRepository {
    public array $session;
    public array $stored = [];
    public function __construct(string $revision)
    {
        $item = ['itemId' => 'q-1', 'revisionSha256' => $revision, 'text' => 'Question?', 'type' => 'mcq', 'options' => ['correct', 'wrong'], 'answerKey' => 'correct', 'model' => 'rasch', 'difficulty' => 0.0, 'discrimination' => 1.0, 'guessing' => 0.0, 'status' => 'calibrated'];
        $this->session = [
            'sessionId' => 'session-1', 'studentId' => 'student-1', 'state' => 'active', 'version' => 2,
            'activeItemId' => 'q-1', 'activeItem' => $item, 'history' => [], 'bankItems' => [$item],
            'calibratedItems' => ['q-1' => $item], 'configuration' => ['maximumLength' => 2, 'maximumExposure' => 2],
            'currentAbility' => 0.0, 'posteriorVariance' => 1.0, 'estimator' => 'eap',
            'deadlineAt' => '2099-01-01 00:00:00',
            'prior' => ['mean' => 0.0, 'standardDeviation' => 1.0],
        ];
    }
    public function findForStudent(string $sessionId, string $studentId): ?array { return $sessionId === 'session-1' && $studentId === 'student-1' ? $this->session : null; }
    public function findResponseByIdempotencyKey(string $sessionId, string $idempotencyHash): ?array { return $this->stored[$idempotencyHash] ?? null; }
    public function recordResponse(array $response): array
    {
        $this->stored[$response['idempotencyHash']] = ['itemId' => $response['itemId']];
        return ['status' => 'recorded', 'response' => ['itemId' => $response['itemId'], 'correct' => $response['correct'], 'ability' => $response['ability'], 'variance' => $response['variance']]];
    }
    public function claimNextItem(string $sessionId, string $studentId, int $expectedVersion, string $itemId, string $revisionSha256, string $exposureWindow, int $maximumExposure): array { return ['status' => 'conflict', 'activeItemId' => null]; }
};
$estimator = new class implements AbilityEstimatorPort {
    public function estimate(array $responses, array $items, string $method, array $prior): array { return ['ability' => 0.5, 'variance' => 0.25]; }
};
$next = new AdaptiveNextItemService($repository, new AdaptiveSessionDeliveryService($repository), new MaximumInformationSelector(), new RandomizedInformationSelector(), new ContentQuotaFeasibility());
$finalization = new AdaptiveFinalizationService($repository, new class implements AdaptiveFinalizationRepository {
    public function finalize(string $sessionId, string $studentId, string $stoppingReason, array $result): array { return ['status' => 'finalized', 'result' => $result + ['stoppingReason' => $stoppingReason]]; }
    public function releaseImmediately(string $sessionId, string $studentId): bool { return false; }
    public function getForStudent(string $sessionId, string $studentId): ?array { return null; }
}, new AdaptiveResultScorer());
$progress = new AdaptiveSessionProgressService($repository, $next, $finalization, static fn (): int => 1);
$controller = new AdaptiveSessionController($progress, new AdaptiveResponseService($repository, new ExactAnswerScorer(), $estimator));
$delivery = $controller->nextItem(['id' => 'session-1'], ['id' => 'student-1', 'role' => 'student']);
if (($delivery['data']['item']['id'] ?? '') !== 'q-1'
    || array_key_exists('answerKey', $delivery['data']['item'])
    || array_key_exists('difficulty', $delivery['data']['item'])) {
    fwrite(STDERR, "Student current-item response was missing its question or exposed private calibration data.\n");
    exit(1);
}
$receipt = $controller->submitResponse(
    new Request('POST', '/adaptive-sessions/session-1/responses', ['idempotency-key' => 'attempt-1'], ['itemId' => 'q-1', 'response' => 'correct']),
    ['id' => 'session-1'],
    ['id' => 'student-1', 'role' => 'student'],
);
if (($receipt['data']['status'] ?? '') !== 'accepted'
    || array_key_exists('correct', $receipt['data']) || array_key_exists('ability', $receipt['data'])
    || array_key_exists('variance', $receipt['data'])) {
    fwrite(STDERR, "Adaptive response receipt exposed scoring or ability state.\n");
    exit(1);
}
try {
    $controller->nextItem(['id' => 'session-1'], ['id' => 'student-2', 'role' => 'student']);
    fwrite(STDERR, "A different student was able to recover this adaptive session.\n");
    exit(1);
} catch (ApiException $exception) {
    if ($exception->status !== 404) { throw $exception; }
}

fwrite(STDOUT, "Adaptive session student controller tests passed.\n");
