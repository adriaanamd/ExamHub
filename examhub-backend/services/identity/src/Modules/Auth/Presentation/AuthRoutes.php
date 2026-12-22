<?php

declare(strict_types=1);

namespace ExamHub\Identity\Modules\Auth\Presentation;

use ExamHub\SharedKernel\Http\Request;
use ExamHub\SharedKernel\Http\Router;

final class AuthRoutes
{
    public static function register(
        Router $router,
        AuthController $authController,
        InternalAuthController $internalAuthController,
    ): void {
        $router->add('POST', '/auth/register', static fn (Request $request): array => $authController->register($request));
        $router->add('POST', '/auth/login', static fn (Request $request): array => $authController->login($request));
        $router->add('DELETE', '/auth/logout', static fn (Request $request): array => $authController->logout($request), true);

        $router->add('POST', '/internal/auth/introspect', static fn (Request $request): array => $internalAuthController->introspect($request), false, [], true);
    }
}
