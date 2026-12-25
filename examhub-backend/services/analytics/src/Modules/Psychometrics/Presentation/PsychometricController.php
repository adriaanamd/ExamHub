<?php

declare(strict_types=1);

namespace ExamHub\Analytics\Modules\Psychometrics\Presentation;

use ExamHub\Analytics\Modules\Psychometrics\Application\PsychometricService;
use ExamHub\Analytics\Modules\Psychometrics\Application\ClassicalTestReportService;
use ExamHub\Analytics\Modules\Psychometrics\Application\AdaptiveResultsReportService;
use ExamHub\Analytics\Modules\Psychometrics\Domain\InvalidatedStudentLookup;
use ExamHub\SharedKernel\Http\Request;

final class PsychometricController
{
    public function __construct(
        private PsychometricService $service,
        private ClassicalTestReportService $classicalTestReportService,
        private InvalidatedStudentLookup $invalidatedStudentLookup,
        private AdaptiveResultsReportService $adaptiveResultsReportService,
    )
    {
    }

    /** @param array<string, mixed> $user @return array{status: int, data: array<string, mixed>|array<int, array<string, mixed>>} */
    public function listConstructs(array $user): array
    {
        return ['status' => 200, 'data' => $this->service->listConstructs($user)];
    }

    /** @param array<string, mixed> $user @return array{status: int, data: array<string, mixed>} */
    public function createConstruct(Request $request, array $user): array
    {
        return ['status' => 201, 'data' => $this->service->createConstruct($user, $request->body)];
    }

    /** @param array<string, string> $params @param array<string, mixed> $user @return array{status: int, data: array<string, mixed>} */
    public function enqueueCalibration(Request $request, array $params, array $user): array
    {
        $examId = trim((string) ($request->body['examId'] ?? ''));
        $invalidatedStudentIds = $examId === ''
            ? []
            : $this->invalidatedStudentLookup->findForExam($user, $examId, $request->correlationId());
        return ['status' => 202, 'data' => $this->service->enqueueCalibration(
            $user,
            (string) ($params['id'] ?? ''),
            $request->body,
            $invalidatedStudentIds,
        )];
    }

    /** @param array<string, string> $params @param array<string, mixed> $user @return array{status: int, data: array<string, mixed>} */
    public function getCalibration(array $params, array $user): array
    {
        return ['status' => 200, 'data' => $this->service->getCalibration($user, (string) ($params['id'] ?? ''))];
    }

    /** @param array<string, string> $params @param array<string, mixed> $user @return array{status: int, data: array<string, mixed>} */
    public function reviewCalibrationItem(Request $request, array $params, array $user): array
    {
        return ['status' => 200, 'data' => $this->service->reviewCalibrationItem(
            $user,
            (string) ($params['id'] ?? ''),
            (string) ($params['itemId'] ?? ''),
            $request->body,
        )];
    }

    /** @param array<string, string> $params @param array<string, mixed> $user @return array{status: int, data: array<string, mixed>} */
    public function activateCalibration(Request $request, array $params, array $user): array
    {
        return ['status' => 200, 'data' => $this->service->activateCalibration(
            $user,
            (string) ($params['id'] ?? ''),
            $request->body,
        )];
    }

    /** @param array<string, string> $params @param array<string, mixed> $user @return array{status: int, data: array<string, mixed>} */
    public function rollbackCalibration(Request $request, array $params, array $user): array
    {
        return ['status' => 200, 'data' => $this->service->rollbackCalibration(
            $user,
            (string) ($params['id'] ?? ''),
            $request->body,
        )];
    }

    /** @param array<string, string> $params @param array<string, mixed> $user @return array{status: int, data: array<int, array<string, mixed>>} */
    public function listItems(array $params, array $user): array
    {
        return ['status' => 200, 'data' => $this->service->listItems($user, (string) ($params['id'] ?? ''))];
    }

    /** @param array<string, string> $params @param array<string, mixed> $user @return array{status: int, data: array<string, mixed>} */
    public function classicalReport(Request $request, array $params, array $user): array
    {
        $groupFraction = isset($request->query['groupFraction'])
            ? (float) $request->query['groupFraction']
            : 0.27;
        $examId = (string) ($params['id'] ?? '');
        $invalidatedStudentIds = $this->invalidatedStudentLookup->findForExam($user, $examId, $request->correlationId());
        return ['status' => 200, 'data' => $this->classicalTestReportService->getReport(
            $user,
            $examId,
            (string) ($request->query['missingPolicy'] ?? 'exclude_attempt'),
            $groupFraction,
            $invalidatedStudentIds,
        )];
    }

    /** @param array<string, string> $params @param array<string, mixed> $user @return array{status: int, data: array<string, mixed>} */
    public function adaptiveResultsReport(Request $request, array $params, array $user): array
    {
        return ['status' => 200, 'data' => $this->adaptiveResultsReportService->getReport(
            $user,
            (string) ($params['id'] ?? ''),
            $request->correlationId(),
        )];
    }
}
