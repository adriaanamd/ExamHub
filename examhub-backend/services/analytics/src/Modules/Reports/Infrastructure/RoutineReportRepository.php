<?php

declare(strict_types=1);

namespace ExamHub\Analytics\Modules\Reports\Infrastructure;

use ExamHub\Analytics\Modules\Reports\Domain\ReportRepository;
use ExamHub\Analytics\Shared\AnalyticsRowMapper;
use ExamHub\SharedKernel\Database\RoutineGateway;

final class RoutineReportRepository implements ReportRepository
{
    public function __construct(
        private RoutineGateway $gateway,
        private AnalyticsRowMapper $mapper,
    ) {
    }

    public function getAdminExamsOverview(): array
    {
        $rows = $this->gateway->call('sp_admin_get_exams_overview');
        $result = [];

        foreach ($rows as $row) {
            $mapped = $this->mapper->mapExamRow($row);
            $mapped['submissionCount'] = (int) ($row['submissionCount'] ?? 0);
            $mapped['averageScore'] = (float) ($row['averageScore'] ?? 0);
            $result[] = $mapped;
        }

        return $result;
    }

    public function getAdminResultsOverview(): array
    {
        $rows = $this->gateway->call('sp_admin_get_results_overview');
        $result = [];

        foreach ($rows as $row) {
            $mapped = $this->mapper->mapSubmissionRow($row);
            $mapped['studentName'] = (string) ($row['studentName'] ?? 'Unknown');
            $mapped['examTitle'] = (string) ($row['examTitle'] ?? 'Unknown');
            $result[] = $mapped;
        }

        return $result;
    }

    public function getExamPerformance(string $role, string $userId): array
    {
        return $this->gateway->call('sp_reports_exam_performance', [$role, $userId]);
    }

    public function getPassFail(string $role, string $userId): array
    {
        return $this->gateway->callMulti('sp_reports_pass_fail', [$role, $userId]);
    }

    public function getScopedQuestionMetrics(string $role, string $userId): array
    {
        return $this->gateway->call('sp_submission_question_metrics_get_for_user', [$role, $userId]);
    }
}
