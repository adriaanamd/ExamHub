<?php

declare(strict_types=1);

namespace ExamHub\SharedKernel\Http;

use ExamHub\SharedKernel\Config\ServiceConfig;
use ExamHub\SharedKernel\Support\ApiException;
use Throwable;

final class ServiceHttpKernel
{
    /**
     * @param callable(Request): ?array<string, mixed> $authResolver
     * @param callable(string, Request, array<string, mixed>, int): void|null $telemetryCallback
     */
    public static function handle(
        ServiceConfig $config,
        Router $router,
        callable $authResolver,
        ?callable $telemetryCallback = null,
        string $basePath = '/api',
    ): void {
        $corsAllowed = CorsPolicy::apply($config);

        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'OPTIONS') {
            http_response_code($corsAllowed ? 200 : 403);
            return;
        }

        if (!$corsAllowed) {
            Response::json(['error' => 'Origin not allowed by CORS policy.'], 403);
            return;
        }

        try {
            $scriptName = str_replace('\\', '/', (string) ($_SERVER['SCRIPT_NAME'] ?? ''));
            $effectiveBase = $basePath;
            if (str_ends_with($scriptName, '/index.php')) {
                $detectedBase = rtrim(substr($scriptName, 0, -strlen('/index.php')), '/');
                if ($detectedBase !== '') {
                    $effectiveBase = $detectedBase;
                }
            }

            $request = Request::fromGlobals($effectiveBase);
            $requestId = $request->correlationId();
            header('X-Request-Id: ' . $requestId);
            header('X-Correlation-Id: ' . $requestId);
            header('X-Service-Name: ' . $config->serviceName);

            $startedAt = microtime(true);

            $result = $router->dispatch(
                $request,
                $authResolver,
                static fn (Request $incoming): bool => InternalServiceAuth::verifyRequest($incoming, $config),
            );

            $durationMs = (int) round((microtime(true) - $startedAt) * 1000);

            if ($telemetryCallback !== null && !str_starts_with($request->path, '/internal/')) {
                try {
                    $telemetryCallback($requestId, $request, $result, $durationMs);
                } catch (Throwable) {
                    // Fail-open for noncritical request/audit telemetry
                }
            }

            Response::json($result['data'], (int) ($result['status'] ?? 500));
        } catch (ApiException $apiException) {
            Response::json(['error' => $apiException->getMessage()], $apiException->status);
        } catch (Throwable) {
            Response::json(['error' => 'Service execution failed.'], 500);
        }
    }
}
