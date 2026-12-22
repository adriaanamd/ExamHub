<?php

declare(strict_types=1);

namespace ExamHub\Contracts\Users;

interface StudentDirectoryPort
{
    /**
     * Resolve a user summary by ID (used by Assessment to verify student existence/role).
     *
     * @return array{id: string, name: string, email: string, role: string}|null
     */
    public function findUserById(string $userId, string $correlationId = ''): ?array;
}
