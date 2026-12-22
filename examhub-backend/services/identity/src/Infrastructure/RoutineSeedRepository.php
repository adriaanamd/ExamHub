<?php

declare(strict_types=1);

namespace ExamHub\Identity\Infrastructure;

use ExamHub\Identity\Domain\SeedRepository;
use ExamHub\SharedKernel\Database\RoutineGateway;

final class RoutineSeedRepository implements SeedRepository
{
    public function __construct(private RoutineGateway $gateway)
    {
    }

    public function hasAnyUsers(): bool
    {
        return $this->gateway->call('sp_users_get_all') !== [];
    }

    public function resetAllData(): void
    {
        $this->gateway->call('sp_data_reset');
    }

    public function seedCoreAccounts(array $parameters): void
    {
        $this->gateway->call('sp_seed_core_accounts', $parameters);
    }
}
