<?php

declare(strict_types=1);

namespace ExamHub\Analytics\Modules\Psychometrics\Presentation;

use ExamHub\SharedKernel\Http\Request;
use ExamHub\SharedKernel\Http\Router;

final class AbilityEstimationRoutes
{
    public static function register(Router $router, AbilityEstimationController $controller): void
    {
        $router->add(
            'POST',
            '/internal/psychometrics/ability-estimate',
            static fn (Request $request): array => $controller->estimate($request),
            false,
            [],
            true,
        );
    }
}
