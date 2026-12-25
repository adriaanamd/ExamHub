<?php

declare(strict_types=1);

namespace ExamHub\Integrity\Modules\AdaptiveAudit\Infrastructure;

use ExamHub\Integrity\Modules\AdaptiveAudit\Domain\AdaptiveExamAuditRepository;
use ExamHub\SharedKernel\Database\RoutineGateway;
use ExamHub\SharedKernel\Support\ApiException;

final class RoutineAdaptiveExamAuditRepository implements AdaptiveExamAuditRepository
{
    public function __construct(private ?RoutineGateway $gateway)
    {
    }

    public function record(array $event): array
    {
        $gateway = $this->requireGateway();
        $row = $gateway->call('sp_integrity_adaptive_event_record', [
            $event['eventId'], $event['sessionId'], $event['examId'], $event['studentId'],
            $event['eventType'], $event['itemId'], $event['itemRevisionSha256'], $event['detailsJson'],
        ])[0] ?? [];
        return ['status' => (string) ($row['status'] ?? 'unavailable')];
    }

    public function findBySession(string $sessionId): array
    {
        return $this->requireGateway()->call('sp_integrity_adaptive_events_by_session', [$sessionId]);
    }

    private function requireGateway(): RoutineGateway
    {
        if (!$this->gateway instanceof RoutineGateway) {
            throw new ApiException(503, 'Adaptive audit storage is unavailable.');
        }
        return $this->gateway;
    }
}
