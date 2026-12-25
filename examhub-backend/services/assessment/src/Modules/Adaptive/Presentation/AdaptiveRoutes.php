<?php

declare(strict_types=1);

namespace ExamHub\Assessment\Modules\Adaptive\Presentation;

use ExamHub\SharedKernel\Http\Request;
use ExamHub\SharedKernel\Http\Router;

final class AdaptiveRoutes
{
    public static function register(
        Router $router,
        AdaptiveExamController $controller,
        AdaptiveSessionController $sessionController,
        AdaptiveExamResultsSnapshotController $resultsSnapshotController,
    ): void
    {
        $router->add('GET', '/exams/:id/adaptive-config', static fn (Request $request, array $params, ?array $user): array => $controller->getConfiguration($params, $user ?? []), true, ['admin', 'teacher']);
        $router->add('PUT', '/exams/:id/adaptive-config', static fn (Request $request, array $params, ?array $user): array => $controller->saveConfiguration($request, $params, $user ?? []), true, ['admin', 'teacher']);
        $router->add('POST', '/exams/:id/adaptive-config/publish', static fn (Request $request, array $params, ?array $user): array => $controller->publishConfiguration($params, $user ?? []), true, ['admin', 'teacher']);
        $router->add('GET', '/adaptive-exams', static fn (Request $request, array $params, ?array $user): array => $controller->listForStudent($user ?? []), true, ['student']);
        $router->add('POST', '/adaptive-sessions/start', static fn (Request $request, array $params, ?array $user): array => $controller->startSession($request, $user ?? []), true, ['student']);
        $router->add('GET', '/adaptive-sessions/:id/next', static fn (Request $request, array $params, ?array $user): array => $sessionController->nextItem($params, $user ?? []), true, ['student']);
        $router->add('POST', '/adaptive-sessions/:id/responses', static fn (Request $request, array $params, ?array $user): array => $sessionController->submitResponse($request, $params, $user ?? []), true, ['student']);
        $router->add('POST', '/exams/:id/adaptive-results/release', static fn (Request $request, array $params, ?array $user): array => $resultsSnapshotController->releaseForOwner($params, $user ?? []), true, ['admin', 'teacher']);
        $router->add(
            'POST',
            '/internal/psychometrics/exams/:id/adaptive-results',
            static fn (Request $request, array $params): array => $resultsSnapshotController->getForOwner($request, $params),
            false,
            [],
            true,
        );
    }
}
