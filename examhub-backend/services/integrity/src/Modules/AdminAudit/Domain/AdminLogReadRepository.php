<?php

declare(strict_types=1);

namespace ExamHub\Integrity\Modules\AdminAudit\Domain;

interface AdminLogReadRepository
{
    /**
     * @return array<int, array<int, array<string, mixed>>>
     */
    public function readLogActivity(int $limit): array;

    /**
     * @return array<int, array<int, array<string, mixed>>>
     */
    public function readViolationDashboard(int $limit): array;
}
