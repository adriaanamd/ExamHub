<?php

declare(strict_types=1);

namespace ExamHub\Integrity\Modules\Logging\Application;

use ExamHub\Integrity\Modules\Logging\Domain\LogRepository;
use Throwable;

final class AuditLogService
{
    public function __construct(private ?LogRepository $repository)
    {
    }

    /**
     * @param array<string, string> $pathParams
     */
    public function writeHttpEvent(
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
        if ($this->repository === null) {
            return;
        }

        $targetId = $pathParams['id'] ?? $pathParams['studentId'] ?? null;
        $outcome = $statusCode >= 400 ? 'failure' : 'success';

        try {
            $this->repository->writeAuditLog(
                $requestId,
                strtoupper($method),
                $path,
                $routePattern,
                $targetId,
                $outcome,
                $statusCode,
                $durationMs,
                $actorUserId,
                $actorRole,
            );
        } catch (Throwable) {
            // Noncritical HTTP audit logging fails open by design.
        }
    }
}
