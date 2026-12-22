<?php

declare(strict_types=1);

namespace ExamHub\Identity\Bootstrap;

use ExamHub\Contracts\Telemetry\FailOpenHttpTelemetryPublisher;
use ExamHub\Contracts\Telemetry\TelemetryPublisher;
use ExamHub\Identity\Modules\Auth\Application\AuthService;
use ExamHub\Identity\Modules\Auth\Application\TokenSettings;
use ExamHub\Identity\Modules\Auth\Infrastructure\RoutineAuthRepository;
use ExamHub\Identity\Modules\Auth\Presentation\AuthController;
use ExamHub\Identity\Modules\Auth\Presentation\InternalAuthController;
use ExamHub\Identity\Modules\Seed\Application\SeedCredentials;
use ExamHub\Identity\Modules\Seed\Application\SeedService;
use ExamHub\Identity\Modules\Seed\Infrastructure\RoutineSeedRepository;
use ExamHub\Identity\Modules\Seed\Presentation\ReseedController;
use ExamHub\Identity\Modules\Users\Application\ProfileService;
use ExamHub\Identity\Modules\Users\Application\UserService;
use ExamHub\Identity\Modules\Users\Infrastructure\RoutineUserRepository;
use ExamHub\Identity\Modules\Users\Presentation\InternalUsersController;
use ExamHub\Identity\Modules\Users\Presentation\ProfileController;
use ExamHub\Identity\Modules\Users\Presentation\UsersController;
use ExamHub\Identity\Shared\IdentityRowMapper;
use ExamHub\SharedKernel\Config\ServiceConfig;
use ExamHub\SharedKernel\Database\RoutineGateway;
use ExamHub\SharedKernel\Events\DomainEventDispatcher;
use ExamHub\SharedKernel\Http\CurlHttpTransport;
use ExamHub\SharedKernel\Http\Router;
use ExamHub\SharedKernel\Security\AesGcmCrypto;
use ExamHub\SharedKernel\Security\EncryptedFieldDecoder;
use ExamHub\SharedKernel\Security\JwtService;
use ExamHub\SharedKernel\Security\PasswordHasher;
use ExamHub\SharedKernel\Support\ValueNormalizer;

final class IdentityApplicationFactory
{
    /**
     * @return array{
     *   router: Router,
     *   authService: AuthService,
     *   userService: UserService,
     *   profileService: ProfileService,
     *   seedService: SeedService,
     *   telemetry: TelemetryPublisher,
     *   events: DomainEventDispatcher
     * }
     */
    public static function create(ServiceConfig $config, RoutineGateway $gateway): array
    {
        $crypto = new AesGcmCrypto($config->encryptionKey);
        $passwordHasher = new PasswordHasher();
        $jwtService = new JwtService($config->jwtSecret);
        $normalizer = new ValueNormalizer();
        $decoder = new EncryptedFieldDecoder($crypto, $normalizer);
        $mapper = new IdentityRowMapper($decoder);
        $events = new DomainEventDispatcher();

        $authService = new AuthService(
            tokenSettings: new TokenSettings($config->tokenTtlSeconds, $config->sessionIdleTtlSeconds),
            repository: new RoutineAuthRepository($gateway),
            crypto: $crypto,
            passwordHasher: $passwordHasher,
            jwtService: $jwtService,
            mapper: $mapper,
            normalizer: $normalizer,
            events: $events,
        );

        $userRepository = new RoutineUserRepository($gateway);
        $userService = new UserService(
            repository: $userRepository,
            crypto: $crypto,
            passwordHasher: $passwordHasher,
            mapper: $mapper,
            normalizer: $normalizer,
        );
        $profileService = new ProfileService(
            repository: $userRepository,
            crypto: $crypto,
            mapper: $mapper,
            normalizer: $normalizer,
        );

        $seedService = new SeedService(
            credentials: new SeedCredentials(
                adminName: $config->seedAdminName,
                adminEmail: $config->seedAdminEmail,
                adminPassword: $config->seedAdminPassword,
                adminDepartment: $config->seedAdminDepartment,
                teacherName: $config->seedTeacherName,
                teacherEmail: $config->seedTeacherEmail,
                teacherPassword: $config->seedTeacherPassword,
                teacherDepartment: $config->seedTeacherDepartment,
                studentName: $config->seedStudentName,
                studentEmail: $config->seedStudentEmail,
                studentPassword: $config->seedStudentPassword,
                studentDepartment: $config->seedStudentDepartment,
            ),
            repository: new RoutineSeedRepository($gateway),
            crypto: $crypto,
            passwordHasher: $passwordHasher,
        );

        $router = new Router();
        ModuleRegistry::register(
            $router,
            new HealthController(),
            new AuthController($authService),
            new InternalAuthController($authService),
            new ProfileController($profileService),
            new UsersController($userService),
            new InternalUsersController($userService),
            new ReseedController($seedService),
        );

        $telemetry = new FailOpenHttpTelemetryPublisher($config, new CurlHttpTransport());

        return [
            'router' => $router,
            'authService' => $authService,
            'userService' => $userService,
            'profileService' => $profileService,
            'seedService' => $seedService,
            'telemetry' => $telemetry,
            'events' => $events,
        ];
    }
}
