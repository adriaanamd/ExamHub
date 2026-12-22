<?php

declare(strict_types=1);

namespace ExamHub\Contracts\Telemetry;

final class NullTelemetryPublisher implements TelemetryPublisher
{
    public function publishRequestLog(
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
    ): void {
    }

    public function publishAuditEvent(
        string $requestId,
        string $method,
        string $path,
        ?string $routePattern,
        array $pathParams,
        int $statusCode,
        int $durationMs,
        ?string $actorUserId,
        ?string $actorRole,
    ): void {
    }
}
