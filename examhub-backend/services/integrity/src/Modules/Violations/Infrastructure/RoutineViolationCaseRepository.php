<?php

declare(strict_types=1);

namespace ExamHub\Integrity\Modules\Violations\Infrastructure;

use ExamHub\Integrity\Modules\Violations\Domain\ViolationCase;
use ExamHub\Integrity\Modules\Violations\Domain\ViolationCaseRepository;
use ExamHub\SharedKernel\Database\RoutineGateway;
use ExamHub\SharedKernel\Support\ApiException;
use Throwable;

final class RoutineViolationCaseRepository implements ViolationCaseRepository
{
    public function __construct(private ?RoutineGateway $gateway)
    {
    }

    public function findByExam(string $examId): array
    {
        if (!$this->gateway instanceof RoutineGateway) {
            throw new ApiException(503, 'Violation case service is unavailable.');
        }

        try {
            return $this->gateway->call('sp_violation_case_get_by_exam', [$examId]);
        } catch (Throwable $e) {
            throw new ApiException(500, 'Failed to fetch violation cases: ' . $e->getMessage());
        }
    }

    public function findByExamAndStudent(string $examId, string $studentId): array
    {
        if (!$this->gateway instanceof RoutineGateway) {
            throw new ApiException(503, 'Violation case service is unavailable.');
        }

        try {
            $rows = $this->gateway->call('sp_violation_case_get_by_exam_student', [$examId, $studentId]);
            return $rows[0] ?? [];
        } catch (Throwable $e) {
            throw new ApiException(500, 'Failed to fetch violation case: ' . $e->getMessage());
        }
    }

    public function findInvalidatedStudentIdsForOwner(string $examId, string $userId, string $role): array
    {
        if (!$this->gateway instanceof RoutineGateway) {
            throw new ApiException(503, 'Violation case service is unavailable.');
        }
        try {
            $rows = $this->gateway->call('sp_violation_case_invalidated_students_for_owner', [$examId, $userId, $role]);
            return array_values(array_filter(array_map(
                static fn (array $row): string => trim((string) ($row['studentId'] ?? '')),
                $rows,
            ), static fn (string $studentId): bool => $studentId !== ''));
        } catch (Throwable $e) {
            throw new ApiException(500, 'Failed to fetch invalidated attempt ids: ' . $e->getMessage());
        }
    }

    public function upsert(ViolationCase $case): array
    {
        if (!$this->gateway instanceof RoutineGateway) {
            throw new ApiException(503, 'Violation case service is unavailable.');
        }

        try {
            $rows = $this->gateway->call('sp_violation_case_upsert', [
                $case->id,
                $case->examId,
                $case->studentId,
                $case->severity->value,
                $case->outcome->value,
                $case->notes,
                $case->reviewedBy,
            ]);
            return $rows[0] ?? [];
        } catch (Throwable $e) {
            throw new ApiException(500, 'Failed to save violation case: ' . $e->getMessage());
        }
    }
}
