<?php

declare(strict_types=1);

namespace ExamHub\Analytics\Modules\Psychometrics\Infrastructure;

use ExamHub\Analytics\Modules\Psychometrics\Domain\PsychometricRepository;
use ExamHub\SharedKernel\Database\RoutineGateway;

final class RoutinePsychometricRepository implements PsychometricRepository
{
    public function __construct(private RoutineGateway $gateway)
    {
    }

    public function listConstructs(string $role, string $userId): array
    {
        return $this->gateway->call('sp_psychometric_construct_list_for_user', [$role, $userId]);
    }

    public function createConstruct(array $construct): ?array
    {
        $row = $this->gateway->call('sp_psychometric_construct_create', [
            $construct['id'], $construct['ownerUserId'], $construct['constructKey'],
            $construct['displayName'], $construct['subject'], $construct['description'],
        ])[0] ?? null;
        return is_array($row) ? $row : null;
    }

    public function findConstruct(string $constructId, string $role, string $userId): ?array
    {
        $row = $this->gateway->call('sp_psychometric_construct_get_for_user', [$constructId, $role, $userId])[0] ?? null;
        return is_array($row) ? $row : null;
    }

    public function getHistoricalExam(string $examId, string $role, string $userId): array
    {
        $sets = $this->gateway->callMulti('sp_psychometric_exam_history_for_user', [$examId, $role, $userId]);
        return ['exam' => $sets[0][0] ?? null, 'attempts' => $sets[1] ?? []];
    }

    public function enqueueCalibration(array $run): ?array
    {
        $row = $this->gateway->call('sp_psychometric_calibration_enqueue_with_payload', [
            $run['id'], $run['constructId'], $run['requestedBy'], $run['role'], $run['model'],
            $run['datasetSha256'], $run['configurationJson'], $run['sampleSize'],
            $run['payloadCiphertext'], $run['payloadIv'], $run['payloadTag'],
        ])[0] ?? null;
        return is_array($row) ? $row : null;
    }

    public function getCalibration(string $runId, string $role, string $userId): array
    {
        $sets = $this->gateway->callMulti('sp_psychometric_calibration_get_for_user', [$runId, $role, $userId]);
        $run = $sets[0][0] ?? null;
        if (is_array($run)) {
            $run['configuration'] = self::decodeJsonObject($run['configuration'] ?? null);
            $run['diagnostics'] = self::decodeJsonObject($run['diagnostics'] ?? null);
        }
        $items = $sets[1] ?? [];
        foreach ($items as &$item) {
            $item['parameterUncertainty'] = self::decodeJsonObject($item['parameterUncertainty'] ?? null);
            $item['fitStatistics'] = self::decodeJsonObject($item['fitStatistics'] ?? null);
        }
        unset($item);
        return ['run' => $run, 'items' => $items];
    }

    public function listItems(string $constructId, string $role, string $userId): array
    {
        $items = $this->gateway->call('sp_psychometric_items_for_construct_user', [$constructId, $role, $userId]);
        foreach ($items as &$item) {
            $item['fitStatistics'] = self::decodeJsonObject($item['fitStatistics'] ?? null);
        }
        unset($item);
        return $items;
    }

    public function reviewCalibrationItem(array $review): ?array
    {
        return $this->gateway->call('sp_psychometric_calibration_item_review_for_user', [
            $review['runId'],
            $review['itemId'],
            $review['revisionSha256'],
            $review['status'],
            $review['reviewNotes'],
            $review['role'],
            $review['userId'],
        ])[0] ?? null;
    }

    public function activateCalibration(string $runId, string $reviewNotes, string $role, string $userId): ?array
    {
        return $this->gateway->call('sp_psychometric_calibration_activate_for_user', [
            $runId,
            $reviewNotes,
            $role,
            $userId,
        ])[0] ?? null;
    }

    public function rollbackCalibration(string $constructId, string $reviewNotes, string $role, string $userId): ?array
    {
        return $this->gateway->call('sp_psychometric_calibration_rollback_for_user', [
            $constructId,
            $reviewNotes,
            $role,
            $userId,
        ])[0] ?? null;
    }

    /** @return array<string, mixed>|null */
    private static function decodeJsonObject(mixed $value): ?array
    {
        if (is_array($value)) {
            return $value;
        }
        if (!is_string($value)) {
            return null;
        }
        $decoded = json_decode($value, true);
        return is_array($decoded) ? $decoded : null;
    }
}
