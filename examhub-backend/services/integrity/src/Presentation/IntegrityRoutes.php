<?php

declare(strict_types=1);

namespace ExamHub\Integrity\Presentation;

use ExamHub\SharedKernel\Http\Request;
use ExamHub\SharedKernel\Http\Router;

final class IntegrityRoutes
{
    public static function register(
        Router $router,
        HealthController $healthController,
        ExamViolationsController $violationsController,
        AdminIntegrityController $adminController,
        InternalTelemetryController $internalController,
    ): void {
        $router->add('GET', '/health', static fn (): array => $healthController->health());

        // Public Integrity & Audit endpoints (preserving exact monolith paths)
        $router->add(
            'POST',
            '/exams/:id/violations',
            static fn (Request $request, array $params, ?array $authUser): array => $violationsController->recordViolation($request, $params, $authUser ?? []),
            true,
            ['student'],
        );
        $router->add(
            'GET',
            '/exams/:id/violations',
            static fn (Request $request, array $params, ?array $authUser): array => $violationsController->listViolations($params),
            true,
            ['teacher', 'admin'],
        );
        $router->add(
            'GET',
            '/exams/:id/violation-cases',
            static fn (Request $request, array $params, ?array $authUser): array => $violationsController->listCases($params),
            true,
            ['teacher', 'admin'],
        );
        $router->add(
            'PUT',
            '/exams/:id/violation-cases/:studentId',
            static fn (Request $request, array $params, ?array $authUser): array => $violationsController->upsertCase($request, $params, $authUser ?? []),
            true,
            ['teacher', 'admin'],
        );
        $router->add(
            'GET',
            '/admin/logs',
            static fn (): array => $adminController->getAdminLogs(),
            true,
            ['admin'],
        );
        $router->add(
            'GET',
            '/admin/violations',
            static fn (): array => $adminController->getAdminViolations(),
            true,
            ['admin'],
        );

        // Internal-only telemetry ingestion & retention routes
        $router->add(
            'POST',
            '/internal/logs/request',
            static fn (Request $request): array => $internalController->ingestRequestLog($request),
            false,
            [],
            true,
        );
        $router->add(
            'POST',
            '/internal/logs/audit',
            static fn (Request $request): array => $internalController->ingestAuditEvent($request),
            false,
            [],
            true,
        );
        $router->add(
            'POST',
            '/internal/logs/retention/purge',
            static fn (): array => $internalController->purgeRetention(),
            false,
            [],
            true,
        );
    }
}
