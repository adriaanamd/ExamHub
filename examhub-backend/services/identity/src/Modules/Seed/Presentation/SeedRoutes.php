<?php

declare(strict_types=1);

namespace ExamHub\Identity\Modules\Seed\Presentation;

use ExamHub\SharedKernel\Http\Request;
use ExamHub\SharedKernel\Http\Router;

final class SeedRoutes
{
    public static function register(Router $router, ReseedController $controller): void
    {
        $router->add('POST', '/data/reseed', static fn (Request $request): array => $controller->reseedData($request), true, ['admin']);
    }
}
