<?php

declare(strict_types=1);

namespace ExamHub\Integrity\Modules\Violations\Infrastructure;

use ExamHub\Integrity\Modules\Violations\Domain\ViolationRepository;
use ExamHub\Integrity\Modules\Violations\Domain\ViolationType;
use ExamHub\SharedKernel\Database\RoutineGateway;
use ExamHub\SharedKernel\Support\ApiException;
use Throwable;

final class RoutineViolationRepository implements ViolationRepository
{
    public function __construct(private ?RoutineGateway $gateway)
    {
    }

    public function record(string $examId, string $studentId, ViolationType $type, ?string $details): array
    {
        if (!$this->gateway instanceof RoutineGateway) {
            throw new ApiException(503, 'Violation logging is unavailable.');
        }

        try {
            $rows = $this->gateway->call('sp_violation_create', [
                $examId,
                $studentId,
                $type->value,
                $details,
            ]);
        } catch (Throwable $e) {
            throw new ApiException(500, 'Failed to record violation: ' . $e->getMessage());
        }

        return $rows[0] ?? [];
    }

    public function listByExam(string $examId): array
    {
        if (!$this->gateway instanceof RoutineGateway) {
            throw new ApiException(503, 'Violation logging is unavailable.');
        }

        try {
            return $this->gateway->call('sp_violation_list_by_exam', [$examId]);
        } catch (Throwable $e) {
            throw new ApiException(500, 'Failed to fetch violations: ' . $e->getMessage());
        }
    }
}
