<?php

declare(strict_types=1);

namespace ExamHub\Assessment\Modules\Accommodations\Presentation;

use ExamHub\Assessment\Modules\Accommodations\Application\StudentExamAccommodationService;
use ExamHub\SharedKernel\Http\Request;
use ExamHub\SharedKernel\Support\ApiException;

final class AccommodationsController
{
    public function __construct(private StudentExamAccommodationService $accommodationService)
    {
    }

    /**
     * @param array<string, string> $params
     * @param array<string, mixed> $authUser
     * @return array{status: int, data: array<int, array<string, mixed>>}
     */
    public function getExamAccommodations(array $params, array $authUser): array
    {
        $id = (string) ($params['id'] ?? '');
        if ($id === '') {
            throw new ApiException(422, 'Exam id is required.');
        }

        return ['status' => 200, 'data' => $this->accommodationService->getExamAccommodations($authUser, $id)];
    }

    /**
     * @param array<string, string> $params
     * @param array<string, mixed> $authUser
     * @return array{status: int, data: array<string, mixed>}
     */
    public function getExamAccommodation(array $params, array $authUser): array
    {
        $id = (string) ($params['id'] ?? '');
        $studentId = (string) ($params['studentId'] ?? '');
        if ($id === '' || $studentId === '') {
            throw new ApiException(422, 'Exam id and studentId are required.');
        }

        return ['status' => 200, 'data' => $this->accommodationService->getExamAccommodation($authUser, $id, $studentId)];
    }

    /**
     * @param array<string, string> $params
     * @param array<string, mixed> $authUser
     * @return array{status: int, data: array<string, mixed>}
     */
    public function upsertExamAccommodation(Request $request, array $params, array $authUser): array
    {
        $id = (string) ($params['id'] ?? '');
        $studentId = (string) ($params['studentId'] ?? '');
        if ($id === '' || $studentId === '') {
            throw new ApiException(422, 'Exam id and studentId are required.');
        }

        return ['status' => 200, 'data' => $this->accommodationService->upsertExamAccommodation($authUser, $id, $studentId, $request->body)];
    }

    /**
     * @param array<string, string> $params
     * @param array<string, mixed> $authUser
     * @return array{status: int, data: array<string, mixed>}
     */
    public function deleteExamAccommodation(array $params, array $authUser): array
    {
        $id = (string) ($params['id'] ?? '');
        $studentId = (string) ($params['studentId'] ?? '');
        if ($id === '' || $studentId === '') {
            throw new ApiException(422, 'Exam id and studentId are required.');
        }

        $this->accommodationService->deleteExamAccommodation($authUser, $id, $studentId);
        return ['status' => 200, 'data' => ['success' => true]];
    }
}
