<?php

declare(strict_types=1);

namespace ExamHub\Integrity\Modules\AdaptiveAudit\Presentation;

use ExamHub\SharedKernel\Http\Request;
use ExamHub\SharedKernel\Http\Router;

final class AdaptiveExamAuditRoutes
{
    public static function register(Router $router, AdaptiveExamAuditController $controller): void
    {
        $router->add(
            'POST',
            '/internal/adaptive-audit/events',
            static fn (Request $request): array => $controller->record($request),
            false,
            [],
            true,
        );
        $router->add(
            'GET',
            '/internal/adaptive-audit/sessions/:id',
            static fn (Request $request, array $params): array => $controller->listSession($params),
            false,
            [],
            true,
        );
    }
}
