<?php

declare(strict_types=1);

namespace ExamHub\Analytics\Modules\Data\Domain;

interface DataReadRepository
{
    /**
     * @return array{users: array<int, array<string, mixed>>, exams: array<int, array<string, mixed>>, classes: array<int, array<string, mixed>>, submissions: array<int, array<string, mixed>>}
     */
    public function getScopedAllData(string $role, string $userId): array;

    /**
     * @return array<string, mixed>
     */
    public function getScopedSummary(string $role, string $userId): array;
}
