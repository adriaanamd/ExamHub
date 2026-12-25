<?php

declare(strict_types=1);

namespace ExamHub\Analytics\Modules\Psychometrics\Presentation;

use ExamHub\SharedKernel\Http\Request;
use ExamHub\SharedKernel\Http\Router;

final class PsychometricRoutes
{
    public static function register(Router $router, PsychometricController $controller): void
    {
        $router->add('GET', '/psychometrics/constructs', static fn (Request $request, array $params, ?array $user): array => $controller->listConstructs($user ?? []), true, ['admin', 'teacher']);
        $router->add('POST', '/psychometrics/constructs', static fn (Request $request, array $params, ?array $user): array => $controller->createConstruct($request, $user ?? []), true, ['admin', 'teacher']);
        $router->add('GET', '/psychometrics/constructs/:id/items', static fn (Request $request, array $params, ?array $user): array => $controller->listItems($params, $user ?? []), true, ['admin', 'teacher']);
        $router->add('GET', '/psychometrics/exams/:id/classical', static fn (Request $request, array $params, ?array $user): array => $controller->classicalReport($request, $params, $user ?? []), true, ['admin', 'teacher']);
        $router->add('GET', '/psychometrics/exams/:id/adaptive-results', static fn (Request $request, array $params, ?array $user): array => $controller->adaptiveResultsReport($request, $params, $user ?? []), true, ['admin', 'teacher']);
        $router->add('POST', '/psychometrics/constructs/:id/calibrations', static fn (Request $request, array $params, ?array $user): array => $controller->enqueueCalibration($request, $params, $user ?? []), true, ['admin', 'teacher']);
        $router->add('GET', '/psychometrics/calibrations/:id', static fn (Request $request, array $params, ?array $user): array => $controller->getCalibration($params, $user ?? []), true, ['admin', 'teacher']);
        $router->add('PATCH', '/psychometrics/calibrations/:id/items/:itemId/lifecycle', static fn (Request $request, array $params, ?array $user): array => $controller->reviewCalibrationItem($request, $params, $user ?? []), true, ['admin', 'teacher']);
        $router->add('POST', '/psychometrics/calibrations/:id/activate', static fn (Request $request, array $params, ?array $user): array => $controller->activateCalibration($request, $params, $user ?? []), true, ['admin', 'teacher']);
        $router->add('POST', '/psychometrics/constructs/:id/calibrations/rollback', static fn (Request $request, array $params, ?array $user): array => $controller->rollbackCalibration($request, $params, $user ?? []), true, ['admin', 'teacher']);
    }
}
