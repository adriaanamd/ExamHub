<?php

declare(strict_types=1);

namespace ExamHub\Analytics\Modules\Docs\Presentation;

use ExamHub\SharedKernel\Http\Router;

final class DocsRoutes
{
    public static function register(Router $router, DocsController $controller): void
    {
        $router->add('GET', '/docs/verify', static fn (): array => $controller->verify(), true, ['admin']);
    }
}
