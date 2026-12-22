<?php

declare(strict_types=1);

namespace ExamHub\Contracts\Telemetry;

use ExamHub\SharedKernel\Config\ServiceConfig;
use ExamHub\SharedKernel\Http\HttpTransport;
use ExamHub\SharedKernel\Http\InternalServiceAuth;
use Throwable;

final class FailOpenHttpTelemetryPublisher implements TelemetryPublisher
{
    public function __construct(
        private ServiceConfig $config,
        private HttpTransport $httpTransport,
    ) {
    }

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
        $this->postFailOpen('/internal/logs/request', $requestId, [
            'requestId' => $requestId,
            'method' => strtoupper($method),
            'path' => $path,
            'statusCode' => $statusCode,
            'durationMs' => $durationMs,
            'userId' => $userId,
            'role' => $role,
            'ipAddress' => $ipAddress,
            'userAgent' => $userAgent,
            'errorSummary' => $errorSummary,
        ]);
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
        $this->postFailOpen('/internal/logs/audit', $requestId, [
            'requestId' => $requestId,
            'method' => strtoupper($method),
            'path' => $path,
            'routePattern' => $routePattern,
            'pathParams' => $pathParams,
            'statusCode' => $statusCode,
            'durationMs' => $durationMs,
            'actorUserId' => $actorUserId,
            'actorRole' => $actorRole,
        ]);
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function postFailOpen(string $endpoint, string $correlationId, array $payload): void
    {
        if ($this->config->integrityServiceUrl === '') {
            return;
        }

        try {
            $headers = ['X-Correlation-Id' => $correlationId];
            if ($this->config->internalServiceToken !== '') {
                $headers[InternalServiceAuth::TOKEN_HEADER] = $this->config->internalServiceToken;
            }

            $this->httpTransport->request(
                'POST',
                $this->config->integrityServiceUrl . $endpoint,
                $headers,
                $payload,
                min($this->config->httpClientConnectTimeoutMs, $this->config->telemetryTimeoutMs),
                $this->config->telemetryTimeoutMs,
            );
        } catch (Throwable) {
            // Noncritical HTTP telemetry is strictly fail-open.
        }
    }
}
