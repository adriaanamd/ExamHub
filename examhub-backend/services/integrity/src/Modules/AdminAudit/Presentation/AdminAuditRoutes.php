<?php

declare(strict_types=1);

namespace ExamHub\Integrity\Modules\AdminAudit\Presentation;

use ExamHub\SharedKernel\Http\Router;

final class AdminAuditRoutes
{
    public static function register(Router $router, AdminIntegrityController $controller): void
    {
        $router->add(
            'GET',
            '/admin/logs',
            static fn (): array => $controller->getAdminLogs(),
            true,
            ['admin'],
        );
        $router->add(
            'GET',
            '/admin/violations',
            static fn (): array => $controller->getAdminViolations(),
            true,
            ['admin'],
        );
    }
}
