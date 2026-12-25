<?php

declare(strict_types=1);

namespace ExamHub\Integrity\Modules\Violations\Application;

use ExamHub\Integrity\Modules\Violations\Domain\Events\ViolationCaseUpdated;
use ExamHub\Integrity\Modules\Violations\Domain\ViolationCase;
use ExamHub\Integrity\Modules\Violations\Domain\ViolationCaseRepository;
use ExamHub\Integrity\Modules\Violations\Domain\ViolationOutcome;
use ExamHub\Integrity\Modules\Violations\Domain\ViolationSeverity;
use ExamHub\SharedKernel\Events\DomainEventDispatcher;
use ExamHub\SharedKernel\Support\ApiException;
use ExamHub\SharedKernel\Support\Helpers;

final class ViolationCaseService
{
    public function __construct(
        private ViolationCaseRepository $repository,
        private ?DomainEventDispatcher $events = null,
    ) {
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function getByExam(string $examId): array
    {
        if (trim($examId) === '') {
            throw new ApiException(422, 'Exam id is required.');
        }

        return $this->repository->findByExam($examId);
    }

    /** @return array<int, string> */
    public function getInvalidatedStudentIdsForOwner(string $examId, string $userId, string $role): array
    {
        if (!in_array($role, ['admin', 'teacher'], true)
            || !$this->validUuid($examId) || !$this->validUuid($userId)) {
            throw new ApiException(422, 'Invalidated attempt lookup identity is invalid.');
        }
        return $this->repository->findInvalidatedStudentIdsForOwner($examId, $userId, $role);
    }

    private function validUuid(string $value): bool
    {
        return preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-[1-8][a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/i', $value) === 1;
    }

    /**
     * @return array<string, mixed>
     */
    public function getByExamAndStudent(string $examId, string $studentId): array
    {
        return $this->repository->findByExamAndStudent($examId, $studentId);
    }

    /**
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    public function upsert(string $examId, string $studentId, array $data, string $reviewedBy): array
    {
        if (trim($examId) === '') {
            throw new ApiException(422, 'Exam id is required.');
        }
        if (trim($studentId) === '') {
            throw new ApiException(422, 'Student id is required.');
        }
        if (trim($reviewedBy) === '') {
            throw new ApiException(401, 'Authenticated reviewer id is missing.');
        }

        $id = isset($data['id']) && is_string($data['id']) && $data['id'] !== ''
            ? $data['id']
            : Helpers::uuidV4();

        $severity = ViolationSeverity::fromString((string) ($data['severity'] ?? 'low'));
        $outcome = ViolationOutcome::fromString((string) ($data['outcome'] ?? 'pending'));
        $notes = isset($data['notes']) && $data['notes'] !== '' ? (string) $data['notes'] : null;

        $case = new ViolationCase(
            id: $id,
            examId: $examId,
            studentId: $studentId,
            severity: $severity,
            outcome: $outcome,
            notes: $notes,
            reviewedBy: $reviewedBy,
        );

        $saved = $this->repository->upsert($case);

        if ($this->events !== null) {
            $this->events->dispatch(new ViolationCaseUpdated(
                caseId: $id,
                examId: $examId,
                studentId: $studentId,
                severity: $severity->value,
                outcome: $outcome->value,
                reviewedBy: $reviewedBy,
                occurredAt: gmdate('c'),
            ));
        }

        return $saved;
    }
}
