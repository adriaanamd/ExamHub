<?php

declare(strict_types=1);

namespace ExamHub\Integrity\Modules\AdaptiveAudit\Application;

use ExamHub\Integrity\Modules\AdaptiveAudit\Domain\AdaptiveExamAuditRepository;

final class AdaptiveExamAuditService
{
    private const EVENT_TYPES = [
        'session_started', 'item_selected', 'response_scored', 'ability_updated',
        'stopping_decision', 'session_completed', 'session_invalidated', 'integrity_flag',
        'item_reservation_rejected',
    ];
    private const ITEM_EVENTS = ['item_selected', 'response_scored', 'ability_updated', 'item_reservation_rejected'];
    private const SENSITIVE_KEYS = ['answer', 'answerkey', 'correctanswer', 'response', 'responsevalue', 'studentanswer'];

    public function __construct(private AdaptiveExamAuditRepository $repository)
    {
    }

    /** @param array<string, mixed> $input @return array{status: string} */
    public function record(array $input): array
    {
        $eventId = trim((string) ($input['eventId'] ?? ''));
        $sessionId = trim((string) ($input['sessionId'] ?? ''));
        $examId = trim((string) ($input['examId'] ?? ''));
        $studentId = trim((string) ($input['studentId'] ?? ''));
        $eventType = trim((string) ($input['eventType'] ?? ''));
        $itemId = isset($input['itemId']) ? trim((string) $input['itemId']) : null;
        $revision = isset($input['itemRevisionSha256']) ? strtolower(trim((string) $input['itemRevisionSha256'])) : null;
        $details = is_array($input['details'] ?? null) ? $input['details'] : [];
        if (!$this->isUuid($eventId) || !$this->isUuid($sessionId)
            || !$this->isUuid($examId) || !$this->isUuid($studentId)
            || !in_array($eventType, self::EVENT_TYPES, true)) {
            throw new \InvalidArgumentException('Adaptive audit event identity or type is invalid.');
        }
        if (in_array($eventType, self::ITEM_EVENTS, true) && ($itemId === null || $itemId === '' || strlen($itemId) > 64)) {
            throw new \InvalidArgumentException('Adaptive item audit event requires a valid item id.');
        }
        if ($itemId !== null && $itemId !== '' && ($revision === null || preg_match('/^[a-f0-9]{64}$/', $revision) !== 1)) {
            throw new \InvalidArgumentException('Adaptive item audit revision must be a SHA-256 hex digest.');
        }
        if ($this->containsSensitiveKey($details)) {
            throw new \InvalidArgumentException('Adaptive audit details cannot contain submitted answers.');
        }
        $detailsJson = json_encode($details, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if (strlen($detailsJson) > 8192) {
            throw new \InvalidArgumentException('Adaptive audit details exceed the allowed size.');
        }
        return $this->repository->record([
            'eventId' => $eventId,
            'sessionId' => $sessionId,
            'examId' => $examId,
            'studentId' => $studentId,
            'eventType' => $eventType,
            'itemId' => $itemId === '' ? null : $itemId,
            'itemRevisionSha256' => $revision,
            'detailsJson' => $detailsJson,
        ]);
    }

    /** @return array<int, array<string, mixed>> */
    public function listBySession(string $sessionId): array
    {
        $sessionId = trim($sessionId);
        if (!$this->isUuid($sessionId)) {
            throw new \InvalidArgumentException('Adaptive session id is invalid.');
        }
        return $this->repository->findBySession($sessionId);
    }

    private function containsSensitiveKey(array $values): bool
    {
        foreach ($values as $key => $value) {
            $normalized = strtolower((string) preg_replace('/[^a-z0-9]/i', '', (string) $key));
            if (in_array($normalized, self::SENSITIVE_KEYS, true)) {
                return true;
            }
            if (is_array($value) && $this->containsSensitiveKey($value)) {
                return true;
            }
        }
        return false;
    }

    private function isUuid(string $value): bool
    {
        return preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-[1-8][a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/i', $value) === 1;
    }
}
