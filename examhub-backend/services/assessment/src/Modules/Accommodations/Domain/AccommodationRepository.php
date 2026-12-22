<?php

declare(strict_types=1);

namespace ExamHub\Assessment\Modules\Accommodations\Domain;

interface AccommodationRepository
{
    /**
     * @return array<int, array<string, mixed>>
     */
    public function findByExam(string $examId): array;

    /**
     * @return array<string, mixed>|null
     */
    public function findByExamAndStudent(string $examId, string $studentId): ?array;

    /**
     * @return array<int, array<string, mixed>>
     */
    public function findByStudent(string $studentId): array;

    /**
     * @return array<int, array<string, mixed>>
     */
    public function findAttemptCountsForStudent(string $studentId): array;

    /**
     * @param array<int, mixed> $parameters
     * @return array<string, mixed>|null
     */
    public function upsert(array $parameters): ?array;

    public function delete(string $examId, string $studentId): void;
}
