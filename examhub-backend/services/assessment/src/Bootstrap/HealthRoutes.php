<?php

declare(strict_types=1);

namespace ExamHub\Assessment\Bootstrap;

use ExamHub\SharedKernel\Http\Router;

final class HealthRoutes
{
    public static function register(Router $router, HealthController $controller): void
    {
        $router->add('GET', '/health', static fn (): array => $controller->health());
    }
}
