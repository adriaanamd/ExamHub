<?php

declare(strict_types=1);

require_once __DIR__ . '/../bootstrap/autoload.php';

use ExamHub\Integrity\Modules\AdaptiveAudit\Application\AdaptiveExamAuditService;
use ExamHub\Integrity\Modules\AdaptiveAudit\Domain\AdaptiveExamAuditRepository;

$repository = new class implements AdaptiveExamAuditRepository {
    public array $events = [];
    public function record(array $event): array
    {
        if (isset($this->events[$event['eventId']])) {
            return ['status' => 'duplicate'];
        }
        $this->events[$event['eventId']] = $event;
        return ['status' => 'recorded'];
    }
    public function findBySession(string $sessionId): array
    {
        return array_values(array_filter($this->events, static fn (array $event): bool => $event['sessionId'] === $sessionId));
    }
};
$service = new AdaptiveExamAuditService($repository);
$event = [
    'eventId' => '10000000-0000-4000-8000-000000000001',
    'sessionId' => '20000000-0000-4000-8000-000000000001',
    'examId' => '30000000-0000-4000-8000-000000000001',
    'studentId' => '40000000-0000-4000-8000-000000000001',
    'eventType' => 'item_selected', 'itemId' => 'q1',
    'itemRevisionSha256' => str_repeat('a', 64),
    'details' => ['algorithm' => 'max_information', 'selectionScore' => 0.42, 'candidateCount' => 12],
];
if ($service->record($event)['status'] !== 'recorded' || $service->record($event)['status'] !== 'duplicate') {
    fwrite(STDERR, "Adaptive audit event persistence was not idempotent.\n");
    exit(1);
}
if (count($service->listBySession($event['sessionId'])) !== 1) {
    fwrite(STDERR, "Adaptive session audit trail did not return its recorded event.\n");
    exit(1);
}
try {
    $service->record(array_replace($event, ['eventId' => '10000000-0000-4000-8000-000000000002', 'details' => ['nested' => ['correctAnswer' => 'a']]]));
    fwrite(STDERR, "Adaptive audit event accepted an answer key in details.\n");
    exit(1);
} catch (InvalidArgumentException) {
}
try {
    $service->record(array_replace($event, ['eventId' => '10000000-0000-4000-8000-000000000003', 'itemRevisionSha256' => 'bad']));
    fwrite(STDERR, "Adaptive audit event accepted an invalid revision digest.\n");
    exit(1);
} catch (InvalidArgumentException) {
}
try {
    $service->record(array_replace($event, ['eventId' => 'invalid']));
    fwrite(STDERR, "Adaptive audit event accepted a non-UUID event id.\n");
    exit(1);
} catch (InvalidArgumentException) {
}

fwrite(STDOUT, "Adaptive exam audit service tests passed.\n");
