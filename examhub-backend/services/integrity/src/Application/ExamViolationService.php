<?php

declare(strict_types=1);

namespace ExamHub\Integrity\Application;

use ExamHub\Integrity\Domain\Events\ViolationRecorded;
use ExamHub\Integrity\Domain\ViolationRepository;
use ExamHub\Integrity\Domain\ViolationType;
use ExamHub\SharedKernel\Events\DomainEventDispatcher;
use ExamHub\SharedKernel\Support\ApiException;

final class ExamViolationService
{
    public function __construct(
        private ViolationRepository $repository,
        private ?DomainEventDispatcher $events = null,
    ) {
    }

    /**
     * Integrity-critical operation: fails closed if persistence fails.
     *
     * @return array<string, mixed>
     */
    public function record(string $examId, string $studentId, string $rawType, ?string $details): array
    {
        if (trim($examId) === '') {
            throw new ApiException(422, 'Exam id is required.');
        }
        if (trim($studentId) === '') {
            throw new ApiException(401, 'Authenticated student id is missing.');
        }

        $type = ViolationType::normalize($rawType);
        $row = $this->repository->record($examId, $studentId, $type, $details);

        if ($this->events !== null) {
            $this->events->dispatch(new ViolationRecorded(
                examId: $examId,
                studentId: $studentId,
                type: $type->value,
                occurredAt: gmdate('c'),
            ));
        }

        return $row;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function listByExam(string $examId): array
    {
        if (trim($examId) === '') {
            throw new ApiException(422, 'Exam id is required.');
        }

        return $this->repository->listByExam($examId);
    }
}
