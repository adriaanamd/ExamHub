<?php

declare(strict_types=1);

namespace ExamHub\Integrity\Modules\Logging\Presentation;

use ExamHub\Integrity\Modules\Logging\Application\AuditLogService;
use ExamHub\Integrity\Modules\Logging\Application\LogRetentionService;
use ExamHub\Integrity\Modules\Logging\Application\RequestLogService;
use ExamHub\SharedKernel\Http\Request;

final class InternalTelemetryController
{
    public function __construct(
        private RequestLogService $requestLogService,
        private AuditLogService $auditLogService,
        private LogRetentionService $retentionService,
    ) {
    }

    /**
     * @return array{status: int, data: array<string, mixed>}
     */
    public function ingestRequestLog(Request $request): array
    {
        $b = $request->body;
        $this->requestLogService->write(
            requestId: (string) ($b['requestId'] ?? $request->correlationId()),
            method: (string) ($b['method'] ?? 'GET'),
            path: (string) ($b['path'] ?? '/'),
            statusCode: (int) ($b['statusCode'] ?? 200),
            durationMs: (int) ($b['durationMs'] ?? 0),
            userId: isset($b['userId']) ? (string) $b['userId'] : null,
            role: isset($b['role']) ? (string) $b['role'] : null,
            ipAddress: isset($b['ipAddress']) ? (string) $b['ipAddress'] : null,
            userAgent: isset($b['userAgent']) ? (string) $b['userAgent'] : null,
            errorSummary: isset($b['errorSummary']) ? (string) $b['errorSummary'] : null,
        );

        return ['status' => 202, 'data' => ['accepted' => true]];
    }

    /**
     * @return array{status: int, data: array<string, mixed>}
     */
    public function ingestAuditEvent(Request $request): array
    {
        $b = $request->body;
        $rawParams = is_array($b['pathParams'] ?? null) ? $b['pathParams'] : [];
        $pathParams = [];
        foreach ($rawParams as $key => $val) {
            if (is_string($key)) {
                $pathParams[$key] = is_string($val) ? $val : '';
            }
        }

        $this->auditLogService->writeHttpEvent(
            requestId: (string) ($b['requestId'] ?? $request->correlationId()),
            method: (string) ($b['method'] ?? 'GET'),
            path: (string) ($b['path'] ?? '/'),
            routePattern: isset($b['routePattern']) ? (string) $b['routePattern'] : null,
            pathParams: $pathParams,
            statusCode: (int) ($b['statusCode'] ?? 200),
            durationMs: (int) ($b['durationMs'] ?? 0),
            actorUserId: isset($b['actorUserId']) ? (string) $b['actorUserId'] : null,
            actorRole: isset($b['actorRole']) ? (string) $b['actorRole'] : null,
        );

        return ['status' => 202, 'data' => ['accepted' => true]];
    }

    /**
     * @return array{status: int, data: array<string, mixed>}
     */
    public function purgeRetention(): array
    {
        $this->retentionService->purge();
        return ['status' => 200, 'data' => ['purged' => true]];
    }
}
