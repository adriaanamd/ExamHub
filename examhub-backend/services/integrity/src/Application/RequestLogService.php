<?php

declare(strict_types=1);

namespace ExamHub\Integrity\Application;

use ExamHub\Integrity\Domain\LogRepository;
use Throwable;

final class RequestLogService
{
    public function __construct(private ?LogRepository $repository)
    {
    }

    public function write(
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
        if ($this->repository === null) {
            return;
        }

        try {
            $this->repository->writeRequestLog(
                $requestId,
                strtoupper($method),
                $path,
                $statusCode,
                $durationMs,
                $userId,
                $role,
                $ipAddress,
                $userAgent,
                $errorSummary,
            );
        } catch (Throwable) {
            // Noncritical HTTP request logging fails open by design.
        }
    }
}
