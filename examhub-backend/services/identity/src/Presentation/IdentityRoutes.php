<?php

declare(strict_types=1);

namespace ExamHub\Identity\Presentation;

use ExamHub\SharedKernel\Http\Request;
use ExamHub\SharedKernel\Http\Router;

final class IdentityRoutes
{
    public static function register(
        Router $router,
        HealthController $healthController,
        AuthController $authController,
        ProfileController $profileController,
        UsersController $usersController,
        ReseedController $reseedController,
        InternalIdentityController $internalController,
    ): void {
        $router->add('GET', '/health', static fn (): array => $healthController->health());

        $router->add('POST', '/auth/register', static fn (Request $request): array => $authController->register($request));
        $router->add('POST', '/auth/login', static fn (Request $request): array => $authController->login($request));
        $router->add('DELETE', '/auth/logout', static fn (Request $request): array => $authController->logout($request), true);

        $router->add('GET', '/users/profile', static fn (Request $request, array $params, ?array $authUser): array => $profileController->getProfile($authUser ?? []), true);
        $router->add('PUT', '/users/profile', static fn (Request $request, array $params, ?array $authUser): array => $profileController->updateProfile($request, $authUser ?? []), true);

        $router->add('GET', '/users', static fn (): array => $usersController->getUsers(), true, ['admin']);
        $router->add('POST', '/users', static fn (Request $request): array => $usersController->createUser($request), true, ['admin']);
        $router->add('PUT', '/users/:id', static fn (Request $request, array $params): array => $usersController->updateUser($request, $params), true, ['admin']);
        $router->add('DELETE', '/users/:id', static fn (Request $request, array $params): array => $usersController->deleteUser($params), true, ['admin']);

        $router->add('POST', '/data/reseed', static fn (Request $request): array => $reseedController->reseedData($request), true, ['admin']);

        // Internal-only service endpoints
        $router->add('POST', '/internal/auth/introspect', static fn (Request $request): array => $internalController->introspect($request), false, [], true);
        $router->add('GET', '/internal/users/:id', static fn (Request $request, array $params): array => $internalController->findUser($params), false, [], true);
    }
}
