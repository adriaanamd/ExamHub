<?php

declare(strict_types=1);

namespace ExamHub\Assessment\Modules\Adaptive\Infrastructure;

use ExamHub\Assessment\Modules\Adaptive\Domain\AdaptiveFinalizationRepository;
use ExamHub\SharedKernel\Database\RoutineGateway;

final class RoutineAdaptiveFinalizationRepository implements AdaptiveFinalizationRepository
{
    public function __construct(private RoutineGateway $gateway)
    {
    }

    public function finalize(string $sessionId, string $studentId, string $stoppingReason, array $result): array
    {
        $row = $this->gateway->call('sp_adaptive_session_finalize', [
            $sessionId,
            $studentId,
            $stoppingReason,
            $result['completionStatus'] === 'completed' ? 1 : 0,
            $result['administeredCount'],
            $result['correctCount'],
            $result['rawPercentage'],
            $result['ability'],
            $result['posteriorVariance'],
            $result['scaleSlope'],
            $result['scaleIntercept'],
            $result['scaledScore'],
            $result['scaledStandardError'],
            $result['precisionMet'] ? 1 : 0,
        ])[0] ?? [];
        $status = (string) ($row['status'] ?? 'conflict');
        if ($status !== 'finalized' && $status !== 'duplicate') {
            return ['status' => 'conflict'];
        }
        return ['status' => $status, 'result' => [
            'completionStatus' => (string) ($row['completion_status'] ?? ''),
            'stoppingReason' => (string) ($row['stopping_reason'] ?? ''),
            'administeredCount' => (int) ($row['administered_count'] ?? 0),
            'correctCount' => (int) ($row['correct_count'] ?? 0),
            'rawPercentage' => $row['raw_percentage'] === null ? null : (float) $row['raw_percentage'],
            'ability' => (float) ($row['ability_estimate'] ?? 0.0),
            'abilityStandardError' => (float) ($row['ability_standard_error'] ?? 0.0),
            'scaledScore' => (float) ($row['scaled_score'] ?? 0.0),
            'scaledStandardError' => (float) ($row['scaled_standard_error'] ?? 0.0),
            'precisionMet' => (int) ($row['precision_met'] ?? 0) === 1,
        ]];
    }

    public function releaseImmediately(string $sessionId, string $studentId): bool
    {
        $row = $this->gateway->call('sp_adaptive_result_release_immediately_for_student', [$sessionId, $studentId])[0] ?? [];
        return (int) ($row['resultReleased'] ?? 0) === 1;
    }

    public function getForStudent(string $sessionId, string $studentId): ?array
    {
        $row = $this->gateway->call('sp_adaptive_result_get_for_student', [$sessionId, $studentId])[0] ?? null;
        if (!is_array($row)) {
            return null;
        }
        return [
            'completionStatus' => (string) ($row['completionStatus'] ?? ''),
            'stoppingReason' => (string) ($row['stoppingReason'] ?? ''),
            'administeredCount' => (int) ($row['administeredCount'] ?? 0),
            'correctCount' => (int) ($row['correctCount'] ?? 0),
            'rawPercentage' => $row['rawPercentage'] === null ? null : (float) $row['rawPercentage'],
            'ability' => (float) ($row['ability'] ?? 0.0),
            'posteriorVariance' => (float) ($row['posteriorVariance'] ?? 0.0),
            'abilityStandardError' => (float) ($row['abilityStandardError'] ?? 0.0),
            'scaledScore' => (float) ($row['scaledScore'] ?? 0.0),
            'scaledStandardError' => (float) ($row['scaledStandardError'] ?? 0.0),
            'precisionMet' => (int) ($row['precisionMet'] ?? 0) === 1,
            'resultReleased' => (int) ($row['resultReleased'] ?? 0) === 1,
        ];
    }
}
