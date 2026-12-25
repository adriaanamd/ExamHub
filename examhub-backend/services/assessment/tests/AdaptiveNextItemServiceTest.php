<?php

declare(strict_types=1);

require_once __DIR__ . '/../bootstrap/autoload.php';

use ExamHub\Assessment\Modules\Adaptive\Application\AdaptiveNextItemService;
use ExamHub\Assessment\Modules\Adaptive\Application\AdaptiveSessionDeliveryService;
use ExamHub\Assessment\Modules\Adaptive\Domain\AdaptiveSessionRepository;
use ExamHub\Assessment\Modules\Adaptive\Domain\ContentQuotaFeasibility;
use ExamHub\Assessment\Modules\Adaptive\Domain\MaximumInformationSelector;
use ExamHub\Assessment\Modules\Adaptive\Domain\RandomizedInformationSelector;

$revision = str_repeat('a', 64);
$bankItems = [];
foreach ([['q-a', 'Algebra', -1.0], ['q-b', 'Algebra', 0.0], ['q-c', 'Geometry', 0.0], ['q-d', 'Geometry', 1.0]] as [$id, $topic, $difficulty]) {
    $bankItems[] = [
        'itemId' => $id, 'revisionSha256' => $revision, 'model' => 'rasch', 'difficulty' => $difficulty,
        'discrimination' => 1.0, 'guessing' => 0.0, 'status' => 'calibrated', 'topic' => $topic,
        'text' => "Question {$id}", 'type' => 'mcq', 'options' => ['yes', 'no'], 'answerKey' => 'yes',
    ];
}
$repository = new class($bankItems) implements AdaptiveSessionRepository {
    public array $session;
    public function __construct(array $bankItems)
    {
        $this->session = [
            'sessionId' => 'session-1', 'studentId' => 'student-1', 'state' => 'active', 'version' => 1,
            'activeItemId' => null, 'activeItem' => null, 'history' => [], 'bankItems' => $bankItems,
            'calibratedItems' => array_column($bankItems, null, 'itemId'), 'currentAbility' => 0.0,
            'posteriorVariance' => 1.0, 'configuration' => [
                'selectionStrategy' => 'max_information', 'abilityEstimator' => 'eap',
                'minimumLength' => 2, 'maximumLength' => 4, 'precisionTarget' => 0.2,
                'topicQuotas' => ['Algebra' => ['minimum' => 1, 'maximum' => 2], 'Geometry' => ['minimum' => 1, 'maximum' => 2]],
                'mandatoryItemIds' => ['q-d'], 'excludedItemIds' => [], 'maximumExposure' => 10,
                'pilotMode' => false, 'durationSeconds' => 3600,
            ],
        ];
    }
    public function findForStudent(string $sessionId, string $studentId): ?array { return $sessionId === 'session-1' && $studentId === 'student-1' ? $this->session : null; }
    public function findResponseByIdempotencyKey(string $sessionId, string $idempotencyHash): ?array { return null; }
    public function recordResponse(array $response): array { return ['status' => 'conflict']; }
    public function claimNextItem(string $sessionId, string $studentId, int $expectedVersion, string $itemId, string $revisionSha256, string $exposureWindow, int $maximumExposure): array
    {
        foreach ($this->session['bankItems'] as $item) {
            if ($item['itemId'] === $itemId) {
                $this->session['activeItemId'] = $itemId;
                $this->session['activeItem'] = $item;
                $this->session['version']++;
                return ['status' => 'claimed', 'activeItemId' => $itemId];
            }
        }
        return ['status' => 'conflict', 'activeItemId' => null];
    }
};

$service = new AdaptiveNextItemService(
    $repository,
    new AdaptiveSessionDeliveryService($repository),
    new MaximumInformationSelector(),
    new RandomizedInformationSelector(),
    new ContentQuotaFeasibility(),
);
$delivery = $service->next('student-1', 'session-1');
if (($delivery['item']['id'] ?? null) !== 'q-d') {
    fwrite(STDERR, "A mandatory calibrated item was not selected before adaptive ranking.\n");
    exit(1);
}
if (array_key_exists('answerKey', $delivery['item']) || array_key_exists('difficulty', $delivery['item'])) {
    fwrite(STDERR, "Adaptive selection returned private item information to the student.\n");
    exit(1);
}

fwrite(STDOUT, "Adaptive next-item selection tests passed.\n");
