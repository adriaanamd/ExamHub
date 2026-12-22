<?php

declare(strict_types=1);

namespace ExamHub\Analytics\Modules\Reports\Application;

use ExamHub\Analytics\Modules\Data\Application\DataService;
use ExamHub\Analytics\Modules\Reports\Domain\QuestionAnalyticsCalculator;
use ExamHub\Analytics\Modules\Reports\Domain\ReportRepository;

final class ReportService
{
    public function __construct(
        private ReportRepository $repository,
        private DataService $dataService,
        private QuestionAnalyticsCalculator $questionAnalyticsCalculator,
    ) {
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function getAdminExams(): array
    {
        return $this->repository->getAdminExamsOverview();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function getAdminResults(): array
    {
        return $this->repository->getAdminResultsOverview();
    }

    /**
     * @param array<string, mixed> $authUser
     * @return array<int, array<string, mixed>>
     */
    public function getExamPerformanceReport(array $authUser): array
    {
        $rows = $this->repository->getExamPerformance(
            (string) ($authUser['role'] ?? ''),
            (string) ($authUser['id'] ?? ''),
        );

        return array_map(static fn (array $row): array => [
            'examId' => (string) ($row['examId'] ?? ''),
            'examTitle' => (string) ($row['examTitle'] ?? ''),
            'classId' => (string) ($row['classId'] ?? ''),
            'className' => (string) ($row['className'] ?? ''),
            'totalSubmissions' => (int) ($row['totalSubmissions'] ?? 0),
            'averageScore' => (float) ($row['averageScore'] ?? 0),
            'highestScore' => (float) ($row['highestScore'] ?? 0),
            'lowestScore' => (float) ($row['lowestScore'] ?? 0),
            'passCount' => (int) ($row['passCount'] ?? 0),
            'failCount' => (int) ($row['failCount'] ?? 0),
        ], $rows);
    }

    /**
     * @param array<string, mixed> $authUser
     * @return array<string, mixed>
     */
    public function getPassFailReport(array $authUser): array
    {
        $rowsets = $this->repository->getPassFail(
            (string) ($authUser['role'] ?? ''),
            (string) ($authUser['id'] ?? ''),
        );

        $overallRow = $rowsets[0][0] ?? [
            'total' => 0,
            'passed' => 0,
            'failed' => 0,
            'passRate' => 0,
        ];

        $byExam = $rowsets[1] ?? [];
        $byClass = $rowsets[2] ?? [];

        return [
            'overall' => [
                'total' => (int) ($overallRow['total'] ?? 0),
                'passed' => (int) ($overallRow['passed'] ?? 0),
                'failed' => (int) ($overallRow['failed'] ?? 0),
                'passRate' => (float) ($overallRow['passRate'] ?? 0),
            ],
            'byExam' => array_map(static fn (array $row): array => [
                'examId' => (string) ($row['examId'] ?? ''),
                'examTitle' => (string) ($row['examTitle'] ?? ''),
                'passed' => (int) ($row['passed'] ?? 0),
                'failed' => (int) ($row['failed'] ?? 0),
                'passRate' => (float) ($row['passRate'] ?? 0),
            ], $byExam),
            'byClass' => array_map(static fn (array $row): array => [
                'classId' => (string) ($row['classId'] ?? ''),
                'className' => (string) ($row['className'] ?? ''),
                'passed' => (int) ($row['passed'] ?? 0),
                'failed' => (int) ($row['failed'] ?? 0),
                'passRate' => (float) ($row['passRate'] ?? 0),
            ], $byClass),
        ];
    }

    /**
     * @param array<string, mixed> $authUser
     * @return array<string, mixed>
     */
    public function getQuestionAnalyticsReport(array $authUser): array
    {
        $scopedData = $this->dataService->getAllData($authUser);
        $metricRows = $this->repository->getScopedQuestionMetrics(
            (string) ($authUser['role'] ?? ''),
            (string) ($authUser['id'] ?? ''),
        );

        return $this->questionAnalyticsCalculator->calculate(
            authUser: $authUser,
            exams: is_array($scopedData['exams'] ?? null) ? $scopedData['exams'] : [],
            classes: is_array($scopedData['classes'] ?? null) ? $scopedData['classes'] : [],
            submissions: is_array($scopedData['submissions'] ?? null) ? $scopedData['submissions'] : [],
            questionMetrics: $metricRows,
        );
    }
}
