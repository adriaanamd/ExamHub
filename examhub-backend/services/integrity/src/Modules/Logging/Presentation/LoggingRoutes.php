<?php

declare(strict_types=1);

namespace ExamHub\Integrity\Modules\Logging\Presentation;

use ExamHub\SharedKernel\Http\Request;
use ExamHub\SharedKernel\Http\Router;

final class LoggingRoutes
{
    public static function register(Router $router, InternalTelemetryController $controller): void
    {
        $router->add(
            'POST',
            '/internal/logs/request',
            static fn (Request $request): array => $controller->ingestRequestLog($request),
            false,
            [],
            true,
        );
        $router->add(
            'POST',
            '/internal/logs/audit',
            static fn (Request $request): array => $controller->ingestAuditEvent($request),
            false,
            [],
            true,
        );
        $router->add(
            'POST',
            '/internal/logs/retention/purge',
            static fn (): array => $controller->purgeRetention(),
            false,
            [],
            true,
        );
    }
}
