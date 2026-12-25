<?php

declare(strict_types=1);

require_once __DIR__ . '/../bootstrap/autoload.php';

use ExamHub\Assessment\Modules\Adaptive\Application\AbilityEstimatorPort;
use ExamHub\Assessment\Modules\Adaptive\Application\AdaptiveResponseService;
use ExamHub\Assessment\Modules\Adaptive\Application\ExactAnswerScorer;
use ExamHub\Assessment\Modules\Adaptive\Domain\AdaptiveSessionRepository;

$repository = new class implements AdaptiveSessionRepository {
    public array $session = [
        'sessionId' => 'session-1', 'studentId' => 'student-1', 'state' => 'active', 'version' => 3,
        'activeItemId' => 'item-4',
        'activeItem' => ['itemId' => 'item-4', 'revisionSha256' => 'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa', 'answerKey' => ['b'], 'questionType' => 'multi'],
        'estimator' => 'eap', 'prior' => ['mean' => 0.0, 'standardDeviation' => 1.0],
        'history' => [['itemId' => 'item-1', 'correct' => true]], 'calibratedItems' => [],
    ];
    public array $responses = [];
    public array $recorded = [];

    public function findForStudent(string $sessionId, string $studentId): ?array
    {
        return $sessionId === $this->session['sessionId'] && $studentId === $this->session['studentId'] ? $this->session : null;
    }
    public function findResponseByIdempotencyKey(string $sessionId, string $idempotencyHash): ?array
    {
        return $this->responses[$idempotencyHash] ?? null;
    }
    public function recordResponse(array $response): array
    {
        $this->recorded[] = $response;
        $this->responses[$response['idempotencyHash']] = ['status' => 'recorded', 'itemId' => $response['itemId']];
        return ['status' => 'recorded'];
    }
    public function claimNextItem(string $sessionId, string $studentId, int $expectedVersion, string $itemId, string $revisionSha256, string $exposureWindow, int $maximumExposure): array
    {
        return ['status' => 'conflict', 'activeItemId' => null];
    }
};
$estimator = new class implements AbilityEstimatorPort {
    public int $calls = 0;
    public function estimate(array $responses, array $items, string $method, array $prior): array
    {
        $this->calls++;
        if ($method !== 'eap' || count($responses) !== 2) {
            throw new RuntimeException('Estimator inputs were not assembled from the current response history.');
        }
        return ['ability' => 0.4, 'variance' => 0.55];
    }
};
$service = new AdaptiveResponseService($repository, new ExactAnswerScorer(), $estimator);
$recorded = $service->submit('student-1', 'session-1', 'item-4', ['b'], 'request-1');
if ($recorded['status'] !== 'recorded' || $repository->recorded[0]['correct'] !== true
    || $repository->recorded[0]['ability'] !== 0.4 || $repository->recorded[0]['variance'] !== 0.55) {
    fwrite(STDERR, "Adaptive response scoring and ability update did not persist the expected result.\n");
    exit(1);
}
$repository->responses[hash('sha256', 'request-1')] = ['status' => 'recorded', 'itemId' => 'item-4'];
$duplicate = $service->submit('student-1', 'session-1', 'item-4', ['b'], 'request-1');
if ($duplicate['status'] !== 'duplicate' || $estimator->calls !== 1 || count($repository->recorded) !== 1) {
    fwrite(STDERR, "Idempotent response replay recalculated or duplicated a response.\n");
    exit(1);
}
try {
    $service->submit('student-2', 'session-1', 'item-4', ['b'], 'request-2');
    fwrite(STDERR, "A different student accessed an adaptive session.\n");
    exit(1);
} catch (RuntimeException) {
}
try {
    $service->submit('student-1', 'session-1', 'item-3', ['b'], 'request-3');
    fwrite(STDERR, "An out-of-order response for a non-active item was accepted.\n");
    exit(1);
} catch (RuntimeException) {
}

fwrite(STDOUT, "Adaptive response service tests passed.\n");
