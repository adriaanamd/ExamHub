<?php

declare(strict_types=1);

namespace ExamHub\Analytics\Modules\Data\Infrastructure;

use ExamHub\Analytics\Modules\Data\Domain\DataReadRepository;
use ExamHub\Analytics\Shared\AnalyticsRowMapper;
use ExamHub\SharedKernel\Database\RoutineGateway;

final class RoutineDataReadRepository implements DataReadRepository
{
    public function __construct(
        private RoutineGateway $gateway,
        private AnalyticsRowMapper $mapper,
    ) {
    }

    public function getScopedAllData(string $role, string $userId): array
    {
        $rowsets = $this->gateway->callMultiMapped(
            'sp_data_for_user',
            [$role, $userId],
            [
                fn (array $row): array => $this->mapper->mapUserRow($row),
                fn (array $row): array => $this->mapper->mapExamRow($row),
                fn (array $row): array => $this->mapper->mapClassRow($row),
                fn (array $row): array => $this->mapper->mapSubmissionRow($row),
            ],
        );

        return [
            'users' => $rowsets[0] ?? [],
            'exams' => $rowsets[1] ?? [],
            'classes' => $rowsets[2] ?? [],
            'submissions' => $rowsets[3] ?? [],
        ];
    }

    public function getScopedSummary(string $role, string $userId): array
    {
        return $this->gateway->call('sp_data_summary_for_user', [$role, $userId])[0] ?? [];
    }
}
