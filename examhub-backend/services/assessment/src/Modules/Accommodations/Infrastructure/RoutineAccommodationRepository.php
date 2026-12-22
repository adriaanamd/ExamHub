<?php

declare(strict_types=1);

namespace ExamHub\Assessment\Modules\Accommodations\Infrastructure;

use ExamHub\Assessment\Modules\Accommodations\Domain\AccommodationRepository;
use ExamHub\SharedKernel\Database\RoutineGateway;

final class RoutineAccommodationRepository implements AccommodationRepository
{
    public function __construct(private RoutineGateway $gateway)
    {
    }

    public function findByExam(string $examId): array
    {
        return $this->gateway->call('sp_student_exam_accommodations_get_by_exam', [$examId]);
    }

    public function findByExamAndStudent(string $examId, string $studentId): ?array
    {
        $row = $this->gateway->call('sp_student_exam_accommodations_get_by_exam_student', [$examId, $studentId])[0] ?? null;
        return is_array($row) ? $row : null;
    }

    public function findByStudent(string $studentId): array
    {
        return $this->gateway->call('sp_student_exam_accommodations_get_by_student', [$studentId]);
    }

    public function findAttemptCountsForStudent(string $studentId): array
    {
        return $this->gateway->call('sp_results_get_attempt_counts_for_student', [$studentId]);
    }

    public function upsert(array $parameters): ?array
    {
        $row = $this->gateway->call('sp_student_exam_accommodations_upsert', $parameters)[0] ?? null;
        return is_array($row) ? $row : null;
    }

    public function delete(string $examId, string $studentId): void
    {
        $this->gateway->call('sp_student_exam_accommodations_delete', [$examId, $studentId]);
    }
}
