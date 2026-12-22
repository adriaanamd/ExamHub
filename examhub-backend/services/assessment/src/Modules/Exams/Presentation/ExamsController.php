<?php

declare(strict_types=1);

namespace ExamHub\Assessment\Modules\Exams\Presentation;

use ExamHub\Assessment\Modules\Exams\Application\ExamService;
use ExamHub\SharedKernel\Http\Request;
use ExamHub\SharedKernel\Support\ApiException;

final class ExamsController
{
    public function __construct(private ExamService $examService)
    {
    }

    /**
     * @param array<string, mixed> $authUser
     * @return array{status: int, data: array<int, array<string, mixed>>}
     */
    public function getExams(array $authUser): array
    {
        return ['status' => 200, 'data' => $this->examService->getExams($authUser)];
    }

    /**
     * @param array<string, mixed> $authUser
     * @return array{status: int, data: array<string, mixed>}
     */
    public function createExam(Request $request, array $authUser): array
    {
        return ['status' => 201, 'data' => $this->examService->createExam($authUser, $request->body)];
    }

    /**
     * @param array<string, string> $params
     * @param array<string, mixed> $authUser
     * @return array{status: int, data: array<string, mixed>}
     */
    public function getExamById(array $params, array $authUser): array
    {
        $id = (string) ($params['id'] ?? '');
        if ($id === '') {
            throw new ApiException(422, 'Exam id is required.');
        }

        return ['status' => 200, 'data' => $this->examService->getExamById($authUser, $id)];
    }

    /**
     * @param array<string, string> $params
     * @param array<string, mixed> $authUser
     * @return array{status: int, data: array<string, mixed>}
     */
    public function updateExam(Request $request, array $params, array $authUser): array
    {
        $id = (string) ($params['id'] ?? '');
        if ($id === '') {
            throw new ApiException(422, 'Exam id is required.');
        }

        return ['status' => 200, 'data' => $this->examService->updateExam($authUser, $id, $request->body)];
    }

    /**
     * @param array<string, string> $params
     * @param array<string, mixed> $authUser
     * @return array{status: int, data: array<string, mixed>}
     */
    public function deleteExam(array $params, array $authUser): array
    {
        $id = (string) ($params['id'] ?? '');
        if ($id === '') {
            throw new ApiException(422, 'Exam id is required.');
        }

        $this->examService->deleteExam($authUser, $id);
        return ['status' => 200, 'data' => ['success' => true]];
    }
}
