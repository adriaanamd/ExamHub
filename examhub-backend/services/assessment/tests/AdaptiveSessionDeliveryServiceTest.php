<?php

declare(strict_types=1);

require_once __DIR__ . '/../bootstrap/autoload.php';

use ExamHub\Assessment\Modules\Adaptive\Application\AdaptiveSessionDeliveryService;
use ExamHub\Assessment\Modules\Adaptive\Domain\AdaptiveSessionRepository;

$repository = new class implements AdaptiveSessionRepository {
    public array $session = [
        'sessionId' => 'session-1', 'studentId' => 'student-1', 'state' => 'active', 'version' => 4,
        'activeItemId' => null, 'activeItem' => null,
    ];
    public int $claims = 0;

    public function findForStudent(string $sessionId, string $studentId): ?array
    {
        return $sessionId === 'session-1' && $studentId === 'student-1' ? $this->session : null;
    }
    public function findResponseByIdempotencyKey(string $sessionId, string $idempotencyHash): ?array { return null; }
    public function recordResponse(array $response): array { return ['status' => 'conflict']; }
    public function claimNextItem(string $sessionId, string $studentId, int $expectedVersion, string $itemId, string $revision, string $window, int $maxExposure): array
    {
        $this->claims++;
        if ($this->session['activeItemId'] !== null) {
            return ['status' => 'resumed', 'activeItemId' => $this->session['activeItemId']];
        }
        $this->session['activeItemId'] = $itemId;
        $this->session['version']++;
        $this->session['activeItem'] = [
            'itemId' => $itemId, 'revisionSha256' => $revision, 'text' => 'Choose the correct answer.',
            'type' => 'mcq', 'options' => ['a', 'b'], 'topic' => 'Algebra',
            'answerKey' => 'a', 'difficulty' => 0.2, 'discrimination' => 1.1,
        ];
        return ['status' => 'claimed', 'activeItemId' => $itemId];
    }
};
$service = new AdaptiveSessionDeliveryService($repository);
$first = $service->deliver('student-1', 'session-1', 'q-2', str_repeat('a', 64), 'week-1', 10);
$recovered = $service->deliver('student-1', 'session-1', 'q-9', str_repeat('b', 64), 'week-1', 10);
if ($first['item']['id'] !== 'q-2' || $recovered['item']['id'] !== 'q-2' || $repository->claims !== 1) {
    fwrite(STDERR, "Session recovery generated a conflicting active item after retry.\n");
    exit(1);
}
if (array_key_exists('answerKey', $first['item']) || array_key_exists('difficulty', $first['item'])
    || array_key_exists('discrimination', $first['item'])) {
    fwrite(STDERR, "Student item payload exposed an answer key or calibration parameter.\n");
    exit(1);
}

fwrite(STDOUT, "Adaptive session delivery and recovery tests passed.\n");
