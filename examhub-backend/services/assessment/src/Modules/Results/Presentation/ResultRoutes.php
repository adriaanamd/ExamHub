<?php

declare(strict_types=1);

namespace ExamHub\Assessment\Modules\Results\Presentation;

use ExamHub\SharedKernel\Http\Request;
use ExamHub\SharedKernel\Http\Router;

final class ResultRoutes
{
    public static function register(Router $router, ResultsController $controller): void
    {
        $router->add('POST', '/results/start', static fn (Request $request, array $params, ?array $authUser): array => $controller->startAttempt($request, $authUser ?? []), true, ['student']);
        $router->add('POST', '/results/submit', static fn (Request $request, array $params, ?array $authUser): array => $controller->submitResult($request, $authUser ?? []), true, ['student']);
        $router->add('GET', '/results/student/:id', static fn (Request $request, array $params, ?array $authUser): array => $controller->getResultsByStudent($params, $authUser ?? []), true);
        $router->add('PUT', '/results/:id/grade', static fn (Request $request, array $params, ?array $authUser): array => $controller->gradeResult($request, $params, $authUser ?? []), true, ['admin', 'teacher']);
    }
}
