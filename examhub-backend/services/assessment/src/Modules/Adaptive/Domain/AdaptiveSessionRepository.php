<?php

declare(strict_types=1);

namespace ExamHub\Assessment\Modules\Adaptive\Domain;

interface AdaptiveSessionRepository
{
    /** @return array<string, mixed>|null Session data is scoped to the supplied student. */
    public function findForStudent(string $sessionId, string $studentId): ?array;

    /** @return array<string, mixed>|null */
    public function findResponseByIdempotencyKey(string $sessionId, string $idempotencyHash): ?array;

    /** @param array<string, mixed> $response @return array{status: string, response?: array<string, mixed>} */
    public function recordResponse(array $response): array;

    /** @return array{status: string, activeItemId: ?string, version?: int} */
    public function claimNextItem(
        string $sessionId,
        string $studentId,
        int $expectedVersion,
        string $itemId,
        string $revisionSha256,
        string $exposureWindow,
        int $maximumExposure,
    ): array;
}
