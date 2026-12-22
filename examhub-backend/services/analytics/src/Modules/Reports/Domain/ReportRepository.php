<?php

declare(strict_types=1);

namespace ExamHub\Analytics\Modules\Reports\Domain;

interface ReportRepository
{
    /**
     * @return array<int, array<string, mixed>>
     */
    public function getAdminExamsOverview(): array;

    /**
     * @return array<int, array<string, mixed>>
     */
    public function getAdminResultsOverview(): array;

    /**
     * @return array<int, array<string, mixed>>
     */
    public function getExamPerformance(string $role, string $userId): array;

    /**
     * @return array<int, array<int, array<string, mixed>>>
     */
    public function getPassFail(string $role, string $userId): array;

    /**
     * @return array<int, array<string, mixed>>
     */
    public function getScopedQuestionMetrics(string $role, string $userId): array;
}
