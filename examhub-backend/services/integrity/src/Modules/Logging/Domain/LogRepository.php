<?php

declare(strict_types=1);

namespace ExamHub\Integrity\Modules\Logging\Domain;

interface LogRepository
{
    public function writeRequestLog(
        string $requestId,
        string $method,
        string $path,
        int $statusCode,
        int $durationMs,
        ?string $userId,
        ?string $role,
        ?string $ipAddress,
        ?string $userAgent,
        ?string $errorSummary,
    ): void;

    public function writeAuditLog(
        string $requestId,
        string $method,
        string $path,
        ?string $routePattern,
        ?string $targetId,
        string $outcome,
        int $statusCode,
        int $durationMs,
        ?string $actorUserId,
        ?string $actorRole,
    ): void;

    public function purgeOlderThanDays(int $retentionDays): void;
}
