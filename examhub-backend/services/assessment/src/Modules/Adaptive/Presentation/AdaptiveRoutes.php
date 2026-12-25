<?php

declare(strict_types=1);

namespace ExamHub\Assessment\Modules\Adaptive\Presentation;

use ExamHub\SharedKernel\Http\Request;
use ExamHub\SharedKernel\Http\Router;

final class AdaptiveRoutes
{
    public static function register(Router $router, AdaptiveExamController $controller): void
    {
        $router->add('GET', '/exams/:id/adaptive-config', static fn (Request $request, array $params, ?array $user): array => $controller->getConfiguration($params, $user ?? []), true, ['admin', 'teacher']);
        $router->add('PUT', '/exams/:id/adaptive-config', static fn (Request $request, array $params, ?array $user): array => $controller->saveConfiguration($request, $params, $user ?? []), true, ['admin', 'teacher']);
        $router->add('POST', '/exams/:id/adaptive-config/publish', static fn (Request $request, array $params, ?array $user): array => $controller->publishConfiguration($params, $user ?? []), true, ['admin', 'teacher']);
        $router->add('POST', '/adaptive-sessions/start', static fn (Request $request, array $params, ?array $user): array => $controller->startSession($request, $user ?? []), true, ['student']);
    }
}
