<?php

declare(strict_types=1);

namespace ExamHub\Assessment\Modules\Adaptive\Infrastructure;

use ExamHub\Assessment\Modules\Adaptive\Domain\AdaptiveSessionRepository;
use ExamHub\SharedKernel\Database\RoutineGateway;

final class RoutineAdaptiveSessionRepository implements AdaptiveSessionRepository
{
    public function __construct(private RoutineGateway $gateway)
    {
    }

    public function findForStudent(string $sessionId, string $studentId): ?array
    {
        $sets = $this->gateway->callMulti('sp_adaptive_session_get_for_student', [$sessionId, $studentId]);
        $row = $sets[0][0] ?? null;
        if (!is_array($row)) {
            return null;
        }
        $configuration = $this->decodeObject($row['configuration_json'] ?? null);
        $questions = $this->decodeList($row['item_bank_snapshot_json'] ?? $row['questions_json'] ?? null);
        $calibratedItems = [];
        foreach ($sets[2] ?? [] as $calibration) {
            $itemId = (string) ($calibration['item_id'] ?? '');
            if ($itemId !== '') {
                $calibratedItems[$itemId] = $this->mapCalibration($calibration);
            }
        }
        $bankItems = [];
        foreach ($questions as $question) {
            if (!is_array($question)) {
                continue;
            }
            $itemId = trim((string) ($question['id'] ?? ''));
            $calibration = $calibratedItems[$itemId] ?? null;
            if ($itemId === '' || !is_array($calibration)) {
                continue;
            }
            $revisionSource = $question['revision'] ?? $question['updatedAt'] ?? json_encode($question, JSON_THROW_ON_ERROR);
            $revisionSha256 = hash('sha256', (string) $revisionSource);
            if (!hash_equals((string) ($calibration['revisionSha256'] ?? ''), $revisionSha256)) {
                continue;
            }
            $bankItems[] = $question + $calibration + [
                'itemId' => $itemId,
                'topic' => $question['topic'] ?? null,
                'status' => ($calibration['eligibility'] ?? '') === 'provisional' ? 'provisional' : 'calibrated',
            ];
        }
        $activeItemId = $row['active_item_id'] === null ? null : (string) $row['active_item_id'];
        $activeItem = null;
        if ($activeItemId !== null && isset($calibratedItems[$activeItemId])) {
            foreach ($questions as $question) {
                if ((string) ($question['id'] ?? '') === $activeItemId) {
                    $activeItem = $question + $calibratedItems[$activeItemId];
                    $activeItem['itemId'] = $activeItemId;
                    $activeItem['answerKey'] = $question['correctAnswer'] ?? null;
                    $activeItem['questionType'] = $question['type'] ?? '';
                    break;
                }
            }
        }
        $history = [];
        foreach ($sets[1] ?? [] as $response) {
            $history[] = [
                'itemId' => (string) ($response['item_id'] ?? ''),
                'correct' => (int) ($response['scored_correct'] ?? 0) === 1,
                'response' => $this->decodeJsonValue($response['response_value'] ?? null),
            ];
        }
        return [
            'sessionId' => (string) $row['id'],
            'studentId' => (string) $row['student_id'],
            'state' => (string) $row['state'],
            'version' => (int) $row['version'],
            'activeItemId' => $activeItemId,
            'activeItem' => $activeItem,
            'estimator' => (string) $row['ability_estimator'],
            'exposureWindow' => (string) ($configuration['exposureWindow'] ?? 'default'),
            'prior' => [
                'mean' => (float) ($configuration['priorMean'] ?? 0.0),
                'standardDeviation' => (float) ($configuration['priorStandardDeviation'] ?? 1.0),
            ],
            'history' => $history,
            'calibratedItems' => $calibratedItems,
            'bankItems' => $bankItems,
            'configuration' => $configuration,
            'scaleSlope' => (float) ($configuration['scaleSlope'] ?? 1.0),
            'scaleIntercept' => (float) ($configuration['scaleIntercept'] ?? 0.0),
            'currentAbility' => (float) $row['current_ability'],
            'posteriorVariance' => (float) $row['posterior_variance'],
            'deadlineAt' => (string) ($row['deadline_ts'] ?? ''),
        ];
    }

    public function findResponseByIdempotencyKey(string $sessionId, string $idempotencyHash): ?array
    {
        $row = $this->gateway->call('sp_adaptive_response_find_by_idempotency', [$sessionId, $idempotencyHash])[0] ?? null;
        return is_array($row) ? [
            'itemId' => (string) $row['item_id'],
            'correct' => (int) $row['scored_correct'] === 1,
            'ability' => (float) $row['ability_after'],
            'variance' => (float) $row['posterior_variance_after'],
        ] : null;
    }

    public function recordResponse(array $response): array
    {
        $encoded = json_encode($response['response'], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $row = $this->gateway->call('sp_adaptive_response_record', [
            $response['sessionId'], $response['studentId'], $response['itemId'], $response['itemRevisionSha256'],
            $response['exposureWindow'], $encoded, $response['correct'] ? 1 : 0, $response['idempotencyHash'],
            $response['ability'], $response['variance'], $response['expectedVersion'],
        ])[0] ?? [];
        $status = (string) ($row['status'] ?? 'conflict');
        if ($status !== 'recorded' && $status !== 'duplicate') {
            return ['status' => 'conflict'];
        }
        return ['status' => $status, 'response' => [
            'itemId' => (string) ($row['item_id'] ?? $response['itemId']),
            'correct' => (int) ($row['scored_correct'] ?? ($response['correct'] ? 1 : 0)) === 1,
            'ability' => (float) ($row['ability_after'] ?? $response['ability']),
            'variance' => (float) ($row['posterior_variance_after'] ?? $response['variance']),
        ]];
    }

    public function claimNextItem(
        string $sessionId,
        string $studentId,
        int $expectedVersion,
        string $itemId,
        string $revisionSha256,
        string $exposureWindow,
        int $maximumExposure,
    ): array {
        $row = $this->gateway->call('sp_adaptive_session_claim_item', [
            $sessionId, $studentId, $expectedVersion, $itemId, $revisionSha256, $exposureWindow, $maximumExposure,
        ])[0] ?? [];
        return [
            'status' => (string) ($row['status'] ?? 'conflict'),
            'activeItemId' => isset($row['active_item_id']) ? (string) $row['active_item_id'] : null,
            'version' => isset($row['version']) ? (int) $row['version'] : null,
        ];
    }

    /** @return array<string, mixed> */
    private function mapCalibration(array $row): array
    {
        $model = (string) ($row['model'] ?? 'rasch');
        return [
            'itemId' => (string) $row['item_id'],
            'revisionSha256' => (string) $row['item_revision_sha256'],
            'model' => $model,
            'difficulty' => (float) ($row['difficulty_b'] ?? NAN),
            'discrimination' => (float) ($row['discrimination_a'] ?? 1.0),
            'guessing' => (float) ($row['guessing_c'] ?? 0.0),
            'eligibility' => (string) ($row['eligibility'] ?? 'eligible'),
        ];
    }

    /** @return array<string, mixed> */
    private function decodeObject(mixed $json): array
    {
        $decoded = is_string($json) ? json_decode($json, true) : $json;
        return is_array($decoded) ? $decoded : [];
    }

    /** @return array<int, array<string, mixed>> */
    private function decodeList(mixed $json): array
    {
        $decoded = $this->decodeObject($json);
        return array_is_list($decoded) ? $decoded : [];
    }

    private function decodeJsonValue(mixed $json): mixed
    {
        return is_string($json) ? json_decode($json, true, 512, JSON_THROW_ON_ERROR) : $json;
    }
}
