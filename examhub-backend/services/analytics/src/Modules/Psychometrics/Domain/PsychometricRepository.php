<?php

declare(strict_types=1);

namespace ExamHub\Analytics\Modules\Psychometrics\Domain;

interface PsychometricRepository
{
    /** @return array<int, array<string, mixed>> */
    public function listConstructs(string $role, string $userId): array;

    /** @param array<string, mixed> $construct @return array<string, mixed>|null */
    public function createConstruct(array $construct): ?array;

    /** @return array<string, mixed>|null */
    public function findConstruct(string $constructId, string $role, string $userId): ?array;

    /** @return array{exam: array<string, mixed>|null, attempts: array<int, array<string, mixed>>} */
    public function getHistoricalExam(string $examId, string $role, string $userId): array;

    /** @param array<string, mixed> $run @return array<string, mixed>|null */
    public function enqueueCalibration(array $run): ?array;

    /** @return array{run: array<string, mixed>|null, items: array<int, array<string, mixed>>} */
    public function getCalibration(string $runId, string $role, string $userId): array;

    /** @return array<int, array<string, mixed>> */
    public function listItems(string $constructId, string $role, string $userId): array;

    /** @param array<string, mixed> $review @return array<string, mixed>|null */
    public function reviewCalibrationItem(array $review): ?array;

    /** @return array<string, mixed>|null */
    public function activateCalibration(string $runId, string $reviewNotes, string $role, string $userId): ?array;

    /** @return array<string, mixed>|null */
    public function rollbackCalibration(string $constructId, string $reviewNotes, string $role, string $userId): ?array;
}
