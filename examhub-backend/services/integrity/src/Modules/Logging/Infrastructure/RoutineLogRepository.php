<?php

declare(strict_types=1);

namespace ExamHub\Integrity\Modules\Logging\Infrastructure;

use ExamHub\Integrity\Modules\Logging\Domain\LogRepository;
use ExamHub\SharedKernel\Database\RoutineGateway;

final class RoutineLogRepository implements LogRepository
{
    public function __construct(private ?RoutineGateway $gateway)
    {
    }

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
    ): void {
        if (!$this->gateway instanceof RoutineGateway) {
            return;
        }

        $this->gateway->call('sp_log_request_create', [
            $requestId,
            $method,
            $path,
            $statusCode,
            $durationMs,
            $userId,
            $role,
            $ipAddress,
            $userAgent,
            $errorSummary,
        ]);
    }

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
    ): void {
        if (!$this->gateway instanceof RoutineGateway) {
            return;
        }

        $this->gateway->call('sp_log_audit_create', [
            $requestId,
            $method,
            $path,
            $routePattern,
            $targetId,
            $outcome,
            $statusCode,
            $durationMs,
            $actorUserId,
            $actorRole,
        ]);
    }

    public function purgeOlderThanDays(int $retentionDays): void
    {
        if (!$this->gateway instanceof RoutineGateway) {
            return;
        }

        $this->gateway->call('sp_log_retention_purge', [$retentionDays]);
    }
}
