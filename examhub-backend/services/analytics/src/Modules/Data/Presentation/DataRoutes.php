<?php

declare(strict_types=1);

namespace ExamHub\Analytics\Modules\Data\Presentation;

use ExamHub\SharedKernel\Http\Request;
use ExamHub\SharedKernel\Http\Router;

final class DataRoutes
{
    public static function register(Router $router, DataController $controller): void
    {
        $router->add('GET', '/data/summary', static fn (Request $request, array $params, ?array $authUser): array => $controller->getSummary($authUser ?? []), true);
        $router->add('GET', '/data/all', static fn (Request $request, array $params, ?array $authUser): array => $controller->getAllData($authUser ?? []), true);
    }
}
