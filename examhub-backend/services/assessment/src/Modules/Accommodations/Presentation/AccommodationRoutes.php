<?php

declare(strict_types=1);

namespace ExamHub\Assessment\Modules\Accommodations\Presentation;

use ExamHub\SharedKernel\Http\Request;
use ExamHub\SharedKernel\Http\Router;

final class AccommodationRoutes
{
    public static function register(Router $router, AccommodationsController $controller): void
    {
        $router->add('GET', '/exams/:id/accommodations', static fn (Request $request, array $params, ?array $authUser): array => $controller->getExamAccommodations($params, $authUser ?? []), true, ['admin', 'teacher']);
        $router->add('GET', '/exams/:id/accommodations/:studentId', static fn (Request $request, array $params, ?array $authUser): array => $controller->getExamAccommodation($params, $authUser ?? []), true, ['admin', 'teacher']);
        $router->add('PUT', '/exams/:id/accommodations/:studentId', static fn (Request $request, array $params, ?array $authUser): array => $controller->upsertExamAccommodation($request, $params, $authUser ?? []), true, ['admin', 'teacher']);
        $router->add('DELETE', '/exams/:id/accommodations/:studentId', static fn (Request $request, array $params, ?array $authUser): array => $controller->deleteExamAccommodation($params, $authUser ?? []), true, ['admin', 'teacher']);
    }
}
