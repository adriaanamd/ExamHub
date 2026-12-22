<?php

declare(strict_types=1);

namespace ExamHub\Analytics\Domain;

interface AnalyticsRepository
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
     * @return array{users: array<int, array<string, mixed>>, exams: array<int, array<string, mixed>>, classes: array<int, array<string, mixed>>, submissions: array<int, array<string, mixed>>}
     */
    public function getScopedAllData(string $role, string $userId): array;

    /**
     * @return array<string, mixed>
     */
    public function getScopedSummary(string $role, string $userId): array;

    /**
     * @return array<int, array<string, mixed>>
     */
    public function getScopedQuestionMetrics(string $role, string $userId): array;
}
