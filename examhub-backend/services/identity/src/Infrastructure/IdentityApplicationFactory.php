<?php

declare(strict_types=1);

namespace ExamHub\Identity\Infrastructure;

use ExamHub\Contracts\Telemetry\FailOpenHttpTelemetryPublisher;
use ExamHub\Contracts\Telemetry\TelemetryPublisher;
use ExamHub\Identity\Application\AuthService;
use ExamHub\Identity\Application\ProfileService;
use ExamHub\Identity\Application\SeedCredentials;
use ExamHub\Identity\Application\SeedService;
use ExamHub\Identity\Application\TokenSettings;
use ExamHub\Identity\Application\UserService;
use ExamHub\Identity\Presentation\AuthController;
use ExamHub\Identity\Presentation\HealthController;
use ExamHub\Identity\Presentation\IdentityRoutes;
use ExamHub\Identity\Presentation\InternalIdentityController;
use ExamHub\Identity\Presentation\ProfileController;
use ExamHub\Identity\Presentation\ReseedController;
use ExamHub\Identity\Presentation\UsersController;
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

        $userService = new UserService(
            repository: new RoutineUserRepository($gateway),
            crypto: $crypto,
            passwordHasher: $passwordHasher,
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
        IdentityRoutes::register(
            $router,
            new HealthController(),
            new AuthController($authService),
            new ProfileController(new ProfileService($authService)),
            new UsersController($userService),
            new ReseedController($seedService),
            new InternalIdentityController($authService, $userService),
        );

        $telemetry = new FailOpenHttpTelemetryPublisher($config, new CurlHttpTransport());

        return [
            'router' => $router,
            'authService' => $authService,
            'userService' => $userService,
            'seedService' => $seedService,
            'telemetry' => $telemetry,
            'events' => $events,
        ];
    }
}
