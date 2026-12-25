<?php

declare(strict_types=1);

namespace ExamHub\Assessment\Modules\Adaptive\Application;

use ExamHub\Assessment\Modules\Adaptive\Domain\AdaptiveExamResultsSnapshotRepository;
use ExamHub\SharedKernel\Support\ApiException;

final class AdaptiveExamResultsSnapshotService
{
    public function __construct(private AdaptiveExamResultsSnapshotRepository $repository)
    {
    }

    /** @param array<string, mixed> $user @return array{exam: array<string, string>, sessions: array<int, array<string, mixed>>} */
    public function getForOwner(array $user, string $examId): array
    {
        $role = (string) ($user['role'] ?? '');
        $userId = trim((string) ($user['id'] ?? ''));
        if (!in_array($role, ['teacher', 'admin'], true) || $userId === '' || trim($examId) === '') {
            throw new ApiException(403, 'Adaptive result snapshots require an authorized examination owner.');
        }

        $rows = $this->repository->findForOwner($examId, $userId, $role);
        if ($rows === []) {
            throw new ApiException(404, 'Adaptive examination results were not found for this owner.');
        }
        $first = $rows[0];
        $sessions = [];
        foreach ($rows as $row) {
            if (!isset($row['sessionState'])) continue;
            $sessions[] = [
                'state' => (string) $row['sessionState'],
                'sessionStoppingReason' => isset($row['sessionStoppingReason']) ? (string) $row['sessionStoppingReason'] : null,
                'currentAdministeredCount' => (int) ($row['currentAdministeredCount'] ?? 0),
                'completionStatus' => isset($row['completionStatus']) ? (string) $row['completionStatus'] : null,
                'stoppingReason' => isset($row['stoppingReason']) ? (string) $row['stoppingReason'] : null,
                'administeredCount' => isset($row['administeredCount']) ? (int) $row['administeredCount'] : null,
                'correctCount' => isset($row['correctCount']) ? (int) $row['correctCount'] : null,
                'rawPercentage' => isset($row['rawPercentage']) ? (float) $row['rawPercentage'] : null,
                'abilityEstimate' => isset($row['abilityEstimate']) ? (float) $row['abilityEstimate'] : null,
                'posteriorVariance' => isset($row['posteriorVariance']) ? (float) $row['posteriorVariance'] : null,
                'abilityStandardError' => isset($row['abilityStandardError']) ? (float) $row['abilityStandardError'] : null,
                'scaledScore' => isset($row['scaledScore']) ? (float) $row['scaledScore'] : null,
                'scaledStandardError' => isset($row['scaledStandardError']) ? (float) $row['scaledStandardError'] : null,
                'precisionMet' => isset($row['precisionMet']) && (int) $row['precisionMet'] === 1,
            ];
        }

        return [
            'exam' => [
                'id' => (string) ($first['examId'] ?? ''),
                'title' => (string) ($first['title'] ?? ''),
                'className' => (string) ($first['className'] ?? ''),
                'subject' => (string) ($first['subject'] ?? ''),
            ],
            'sessions' => $sessions,
        ];
    }

    /** @param array<string, mixed> $user @return array{releasedCount: int} */
    public function releaseForOwner(array $user, string $examId): array
    {
        $role = (string) ($user['role'] ?? '');
        $userId = trim((string) ($user['id'] ?? ''));
        if (!in_array($role, ['teacher', 'admin'], true) || $userId === '' || trim($examId) === '') {
            throw new ApiException(403, 'Adaptive result release requires an authorized examination owner.');
        }
        $result = $this->repository->releaseCompletedResultsForOwner($examId, $userId, $role);
        if ($result['outcome'] === 'not_found') {
            throw new ApiException(404, 'Adaptive examination results were not found for this owner.');
        }
        if ($result['outcome'] !== 'released') {
            throw new ApiException(422, 'Adaptive result release request is invalid.');
        }
        return ['releasedCount' => $result['releasedCount']];
    }
}
