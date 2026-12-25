<?php

declare(strict_types=1);

namespace ExamHub\Integrity\Modules\Violations\Domain;

interface ViolationCaseRepository
{
    /**
     * @return array<int, array<string, mixed>>
     */
    public function findByExam(string $examId): array;

    /**
     * @return array<string, mixed>
     */
    public function findByExamAndStudent(string $examId, string $studentId): array;

    /** @return array<int, string> */
    public function findInvalidatedStudentIdsForOwner(string $examId, string $userId, string $role): array;

    /**
     * @return array<string, mixed>
     */
    public function upsert(ViolationCase $case): array;
}
