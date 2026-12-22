<?php

declare(strict_types=1);

namespace ExamHub\Identity\Application;

interface UserPayloadMapper
{
    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    public function mapUserRow(array $row): array;
}
