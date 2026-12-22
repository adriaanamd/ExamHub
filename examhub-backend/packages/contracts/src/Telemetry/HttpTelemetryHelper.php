<?php

declare(strict_types=1);

namespace ExamHub\Contracts\Telemetry;

use ExamHub\SharedKernel\Http\Request;

final class HttpTelemetryHelper
{
    /**
     * @param array<string, mixed> $result
     */
    public static function emitFromResult(
        TelemetryPublisher $publisher,
        string $requestId,
        Request $request,
        array $result,
        int $durationMs,
    ): void {
        $meta = is_array($result['meta'] ?? null) ? $result['meta'] : [];
        $authUser = is_array($meta['authUser'] ?? null) ? $meta['authUser'] : null;

        $pathParamsRaw = is_array($meta['params'] ?? null) ? $meta['params'] : [];
        $pathParams = [];
        foreach ($pathParamsRaw as $key => $value) {
            if (is_string($key)) {
                $pathParams[$key] = is_string($value) ? $value : '';
            }
        }

        $routePattern = is_string($meta['pattern'] ?? null) ? $meta['pattern'] : null;
        $statusCode = (int) ($result['status'] ?? 500);

        $errorSummary = null;
        if ($statusCode >= 400 && is_array($result['data'] ?? null)) {
            $error = $result['data']['error'] ?? null;
            if (is_string($error) && trim($error) !== '') {
                $errorSummary = substr(trim($error), 0, 255);
            }
        }

        $forwardedFor = trim((string) ($_SERVER['HTTP_X_FORWARDED_FOR'] ?? ''));
        $ipAddress = $forwardedFor !== ''
            ? trim((string) explode(',', $forwardedFor)[0])
            : trim((string) ($_SERVER['REMOTE_ADDR'] ?? ''));
        $ipAddress = $ipAddress === '' ? null : $ipAddress;

        $actorUserId = is_array($authUser) && isset($authUser['id']) ? (string) $authUser['id'] : null;
        $actorRole = is_array($authUser) && isset($authUser['role']) ? (string) $authUser['role'] : null;

        $publisher->publishRequestLog(
            requestId: $requestId,
            method: $request->method,
            path: $request->path,
            statusCode: $statusCode,
            durationMs: $durationMs,
            userId: $actorUserId,
            role: $actorRole,
            ipAddress: $ipAddress,
            userAgent: $request->header('user-agent'),
            errorSummary: $errorSummary,
        );

        $publisher->publishAuditEvent(
            requestId: $requestId,
            method: $request->method,
            path: $request->path,
            routePattern: $routePattern,
            pathParams: $pathParams,
            statusCode: $statusCode,
            durationMs: $durationMs,
            actorUserId: $actorUserId,
            actorRole: $actorRole,
        );
    }
}
