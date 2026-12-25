<?php

declare(strict_types=1);

namespace ExamHub\Assessment\Modules\Adaptive\Infrastructure;

use ExamHub\Assessment\Modules\Adaptive\Domain\AdaptiveExamConfigurationRepository;
use ExamHub\SharedKernel\Database\RoutineGateway;

final class RoutineAdaptiveExamConfigurationRepository implements AdaptiveExamConfigurationRepository
{
    public function __construct(private RoutineGateway $gateway)
    {
    }

    public function saveDraft(string $examId, string $role, string $userId, string $constructId, string $calibrationRunId, array $configuration): ?array
    {
        $row = $this->gateway->call('sp_adaptive_exam_config_save_for_teacher', [
            $examId, $role, $userId, $constructId, $calibrationRunId,
            json_encode($configuration, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        ])[0] ?? null;
        return is_array($row) ? $row : null;
    }

    public function findForUser(string $examId, string $role, string $userId): ?array
    {
        $row = $this->gateway->call('sp_adaptive_exam_config_get_for_user', [$examId, $role, $userId])[0] ?? null;
        return is_array($row) ? $row : null;
    }

    public function listCalibrationItems(string $examId, string $role, string $userId): array
    {
        return $this->gateway->call('sp_adaptive_exam_config_items_get_for_user', [$examId, $role, $userId]);
    }

    public function publish(string $examId, string $role, string $userId, string $itemBankRevisionSha256, array $feasibility): ?array
    {
        $row = $this->gateway->call('sp_adaptive_exam_config_publish_for_teacher', [
            $examId, $role, $userId, $itemBankRevisionSha256,
            json_encode($feasibility, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        ])[0] ?? null;
        return is_array($row) ? $row : null;
    }
}
