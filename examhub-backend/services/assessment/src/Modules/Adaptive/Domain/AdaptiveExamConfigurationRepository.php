<?php

declare(strict_types=1);

namespace ExamHub\Assessment\Modules\Adaptive\Domain;

interface AdaptiveExamConfigurationRepository
{
    /** @param array<string, mixed> $configuration @return array<string, mixed>|null */
    public function saveDraft(string $examId, string $role, string $userId, string $constructId, string $calibrationRunId, array $configuration): ?array;

    /** @return array<string, mixed>|null */
    public function findForUser(string $examId, string $role, string $userId): ?array;

    /** @return array<int, array<string, mixed>> */
    public function listCalibrationItems(string $examId, string $role, string $userId): array;

    /** @param array<string, mixed> $feasibility @return array<string, mixed>|null */
    public function publish(string $examId, string $role, string $userId, string $itemBankRevisionSha256, array $feasibility): ?array;
}
