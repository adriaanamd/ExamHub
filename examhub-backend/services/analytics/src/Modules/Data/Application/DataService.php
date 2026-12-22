<?php

declare(strict_types=1);

namespace ExamHub\Analytics\Modules\Data\Application;

use ExamHub\Analytics\Modules\Data\Domain\DataReadRepository;

final class DataService
{
    public function __construct(private DataReadRepository $repository)
    {
    }

    /**
     * @param array<string, mixed> $authUser
     * @return array<string, mixed>
     */
    public function getAllData(array $authUser): array
    {
        return $this->repository->getScopedAllData(
            (string) ($authUser['role'] ?? ''),
            (string) ($authUser['id'] ?? ''),
        );
    }

    /**
     * @param array<string, mixed> $authUser
     * @return array<string, mixed>
     */
    public function getSummary(array $authUser): array
    {
        $row = $this->repository->getScopedSummary(
            (string) ($authUser['role'] ?? ''),
            (string) ($authUser['id'] ?? ''),
        );

        return [
            'role' => (string) ($row['role'] ?? ($authUser['role'] ?? '')),
            'users' => [
                'total' => (int) ($row['totalUsers'] ?? 0),
                'students' => (int) ($row['studentUsers'] ?? 0),
                'teachers' => (int) ($row['teacherUsers'] ?? 0),
                'admins' => (int) ($row['adminUsers'] ?? 0),
            ],
            'exams' => [
                'total' => (int) ($row['totalExams'] ?? 0),
                'draft' => (int) ($row['draftExams'] ?? 0),
                'published' => (int) ($row['publishedExams'] ?? 0),
                'completed' => (int) ($row['completedExams'] ?? 0),
            ],
            'classes' => [
                'total' => (int) ($row['totalClasses'] ?? 0),
                'populated' => (int) ($row['populatedClasses'] ?? 0),
                'empty' => (int) ($row['emptyClasses'] ?? 0),
            ],
            'submissions' => [
                'total' => (int) ($row['totalSubmissions'] ?? 0),
                'pending' => (int) ($row['pendingSubmissions'] ?? 0),
                'graded' => (int) ($row['gradedSubmissions'] ?? 0),
                'averageScore' => (float) ($row['averageScore'] ?? 0),
                'passRate' => (float) ($row['passRate'] ?? 0),
            ],
        ];
    }
}
