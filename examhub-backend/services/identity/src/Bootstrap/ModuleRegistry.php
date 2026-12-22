<?php

declare(strict_types=1);

namespace ExamHub\Identity\Bootstrap;

use ExamHub\Identity\Modules\Auth\Presentation\AuthController;
use ExamHub\Identity\Modules\Auth\Presentation\AuthRoutes;
use ExamHub\Identity\Modules\Auth\Presentation\InternalAuthController;
use ExamHub\Identity\Modules\Seed\Presentation\ReseedController;
use ExamHub\Identity\Modules\Seed\Presentation\SeedRoutes;
use ExamHub\Identity\Modules\Users\Presentation\InternalUsersController;
use ExamHub\Identity\Modules\Users\Presentation\ProfileController;
use ExamHub\Identity\Modules\Users\Presentation\UserRoutes;
use ExamHub\Identity\Modules\Users\Presentation\UsersController;
use ExamHub\SharedKernel\Http\Router;

final class ModuleRegistry
{
    public static function register(
        Router $router,
        HealthController $healthController,
        AuthController $authController,
        InternalAuthController $internalAuthController,
        ProfileController $profileController,
        UsersController $usersController,
        InternalUsersController $internalUsersController,
        ReseedController $reseedController,
    ): void {
        HealthRoutes::register($router, $healthController);
        AuthRoutes::register($router, $authController, $internalAuthController);
        UserRoutes::register($router, $profileController, $usersController, $internalUsersController);
        SeedRoutes::register($router, $reseedController);
    }
}
