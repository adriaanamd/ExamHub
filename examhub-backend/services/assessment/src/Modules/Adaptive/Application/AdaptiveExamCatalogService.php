<?php

declare(strict_types=1);

namespace ExamHub\Assessment\Modules\Adaptive\Application;

use ExamHub\Assessment\Modules\Adaptive\Domain\AdaptiveExamCatalogRepository;
use ExamHub\SharedKernel\Support\ApiException;

final class AdaptiveExamCatalogService
{
    public function __construct(private AdaptiveExamCatalogRepository $repository)
    {
    }

    /** @param array<string, mixed> $user @return array<int, array<string, mixed>> */
    public function listForStudent(array $user): array
    {
        $studentId = trim((string) ($user['id'] ?? ''));
        if (($user['role'] ?? '') !== 'student' || $studentId === '') {
            throw new ApiException(403, 'Adaptive exam discovery is restricted to authenticated students.');
        }

        return array_map(static fn (array $row): array => [
            'id' => (string) ($row['id'] ?? ''),
            'title' => (string) ($row['title'] ?? ''),
            'description' => (string) ($row['description'] ?? ''),
            'classId' => (string) ($row['classId'] ?? ''),
            'className' => (string) ($row['className'] ?? ''),
            'subject' => (string) ($row['subject'] ?? ''),
            'durationMinutes' => (int) ($row['durationMinutes'] ?? 0),
            'totalMarks' => (int) ($row['totalMarks'] ?? 0),
            'passingMarks' => (int) ($row['passingMarks'] ?? 0),
            'startDate' => $row['startDate'] ?? null,
            'endDate' => $row['endDate'] ?? null,
            'effectiveStartDate' => $row['effectiveStartDate'] ?? null,
            'effectiveEndDate' => $row['effectiveEndDate'] ?? null,
            'extraTimeMinutes' => (int) ($row['extraTimeMinutes'] ?? 0),
            'sessionId' => isset($row['sessionId']) ? (string) $row['sessionId'] : null,
            'sessionState' => isset($row['sessionState']) ? (string) $row['sessionState'] : null,
        ], array_values(array_filter(
            $this->repository->findPublishedForStudent($studentId),
            static fn (array $row): bool => (string) ($row['id'] ?? '') !== '',
        )));
    }
}
