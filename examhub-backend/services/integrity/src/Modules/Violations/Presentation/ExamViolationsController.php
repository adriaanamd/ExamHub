<?php

declare(strict_types=1);

namespace ExamHub\Integrity\Modules\Violations\Presentation;

use ExamHub\Integrity\Modules\Violations\Application\ExamViolationService;
use ExamHub\Integrity\Modules\Violations\Application\ViolationCaseService;
use ExamHub\SharedKernel\Http\Request;

final class ExamViolationsController
{
    public function __construct(
        private ExamViolationService $violationService,
        private ViolationCaseService $caseService,
    ) {
    }

    /**
     * @param array<string, string> $params
     * @param array<string, mixed> $authUser
     * @return array{status: int, data: array<string, mixed>}
     */
    public function recordViolation(Request $request, array $params, array $authUser): array
    {
        $examId = (string) ($params['id'] ?? '');
        $studentId = (string) ($authUser['id'] ?? '');
        $type = (string) ($request->body['type'] ?? 'tab_switch');
        $details = isset($request->body['details']) ? (string) $request->body['details'] : null;

        return [
            'status' => 201,
            'data' => $this->violationService->record($examId, $studentId, $type, $details),
        ];
    }

    /**
     * @param array<string, string> $params
     * @return array{status: int, data: array<int, array<string, mixed>>}
     */
    public function listViolations(array $params): array
    {
        return [
            'status' => 200,
            'data' => $this->violationService->listByExam((string) ($params['id'] ?? '')),
        ];
    }

    /**
     * @param array<string, string> $params
     * @return array{status: int, data: array<int, array<string, mixed>>}
     */
    public function listCases(array $params): array
    {
        return [
            'status' => 200,
            'data' => $this->caseService->getByExam((string) ($params['id'] ?? '')),
        ];
    }

    /** @param array<string, string> $params @return array{status: int, data: array{studentIds: array<int, string>}} */
    public function listInvalidatedStudents(Request $request, array $params): array
    {
        $userId = trim((string) ($request->body['userId'] ?? ''));
        $role = trim((string) ($request->body['role'] ?? ''));
        return [
            'status' => 200,
            'data' => ['studentIds' => $this->caseService->getInvalidatedStudentIdsForOwner(
                (string) ($params['id'] ?? ''),
                $userId,
                $role,
            )],
        ];
    }

    /**
     * @param array<string, string> $params
     * @param array<string, mixed> $authUser
     * @return array{status: int, data: array<string, mixed>}
     */
    public function upsertCase(Request $request, array $params, array $authUser): array
    {
        $examId = (string) ($params['id'] ?? '');
        $studentId = (string) ($params['studentId'] ?? '');
        $reviewerId = (string) ($authUser['id'] ?? '');

        return [
            'status' => 200,
            'data' => $this->caseService->upsert($examId, $studentId, $request->body, $reviewerId),
        ];
    }
}
