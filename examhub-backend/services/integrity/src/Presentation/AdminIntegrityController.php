<?php

declare(strict_types=1);

namespace ExamHub\Integrity\Presentation;

use ExamHub\Integrity\Application\AdminLogReadService;

final class AdminIntegrityController
{
    public function __construct(private AdminLogReadService $adminLogReadService)
    {
    }

    /**
     * @return array{status: int, data: array<string, mixed>}
     */
    public function getAdminLogs(): array
    {
        return ['status' => 200, 'data' => $this->adminLogReadService->getLogs()];
    }

    /**
     * @return array{status: int, data: array<string, mixed>}
     */
    public function getAdminViolations(): array
    {
        return ['status' => 200, 'data' => $this->adminLogReadService->getViolationDashboard()];
    }
}
