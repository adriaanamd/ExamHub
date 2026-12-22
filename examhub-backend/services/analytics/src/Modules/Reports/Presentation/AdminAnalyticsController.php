<?php

declare(strict_types=1);

namespace ExamHub\Analytics\Modules\Reports\Presentation;

use ExamHub\Analytics\Modules\Reports\Application\ReportService;

final class AdminAnalyticsController
{
    public function __construct(private ReportService $reportService)
    {
    }

    /**
     * @return array{status: int, data: array<int, array<string, mixed>>}
     */
    public function getAdminExams(): array
    {
        return ['status' => 200, 'data' => $this->reportService->getAdminExams()];
    }

    /**
     * @return array{status: int, data: array<int, array<string, mixed>>}
     */
    public function getAdminResults(): array
    {
        return ['status' => 200, 'data' => $this->reportService->getAdminResults()];
    }
}
