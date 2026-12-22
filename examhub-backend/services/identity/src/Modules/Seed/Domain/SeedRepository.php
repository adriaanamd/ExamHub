<?php

declare(strict_types=1);

namespace ExamHub\Identity\Modules\Seed\Domain;

interface SeedRepository
{
    public function hasAnyUsers(): bool;

    public function resetAllData(): void;

    /**
     * @param array<int, mixed> $parameters
     */
    public function seedCoreAccounts(array $parameters): void;
}
