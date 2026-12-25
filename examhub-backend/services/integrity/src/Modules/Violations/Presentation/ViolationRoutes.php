<?php

declare(strict_types=1);

namespace ExamHub\Integrity\Modules\Violations\Presentation;

use ExamHub\SharedKernel\Http\Request;
use ExamHub\SharedKernel\Http\Router;

final class ViolationRoutes
{
    public static function register(Router $router, ExamViolationsController $controller): void
    {
        $router->add(
            'POST',
            '/exams/:id/violations',
            static fn (Request $request, array $params, ?array $authUser): array => $controller->recordViolation($request, $params, $authUser ?? []),
            true,
            ['student'],
        );
        $router->add(
            'GET',
            '/exams/:id/violations',
            static fn (Request $request, array $params): array => $controller->listViolations($params),
            true,
            ['teacher', 'admin'],
        );
        $router->add(
            'GET',
            '/exams/:id/violation-cases',
            static fn (Request $request, array $params): array => $controller->listCases($params),
            true,
            ['teacher', 'admin'],
        );
        $router->add(
            'PUT',
            '/exams/:id/violation-cases/:studentId',
            static fn (Request $request, array $params, ?array $authUser): array => $controller->upsertCase($request, $params, $authUser ?? []),
            true,
            ['teacher', 'admin'],
        );
        $router->add(
            'POST',
            '/internal/psychometrics/exams/:id/invalidated-students',
            static fn (Request $request, array $params): array => $controller->listInvalidatedStudents($request, $params),
            false,
            [],
            true,
        );
    }
}
