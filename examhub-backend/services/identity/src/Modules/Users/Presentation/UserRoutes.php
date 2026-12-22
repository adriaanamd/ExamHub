<?php

declare(strict_types=1);

namespace ExamHub\Identity\Modules\Users\Presentation;

use ExamHub\SharedKernel\Http\Request;
use ExamHub\SharedKernel\Http\Router;

final class UserRoutes
{
    public static function register(
        Router $router,
        ProfileController $profileController,
        UsersController $usersController,
        InternalUsersController $internalUsersController,
    ): void {
        $router->add('GET', '/users/profile', static fn (Request $request, array $params, ?array $authUser): array => $profileController->getProfile($authUser ?? []), true);
        $router->add('PUT', '/users/profile', static fn (Request $request, array $params, ?array $authUser): array => $profileController->updateProfile($request, $authUser ?? []), true);

        $router->add('GET', '/users', static fn (): array => $usersController->getUsers(), true, ['admin']);
        $router->add('POST', '/users', static fn (Request $request): array => $usersController->createUser($request), true, ['admin']);
        $router->add('PUT', '/users/:id', static fn (Request $request, array $params): array => $usersController->updateUser($request, $params), true, ['admin']);
        $router->add('DELETE', '/users/:id', static fn (Request $request, array $params): array => $usersController->deleteUser($params), true, ['admin']);

        $router->add('GET', '/internal/users/:id', static fn (Request $request, array $params): array => $internalUsersController->findUser($params), false, [], true);
    }
}
