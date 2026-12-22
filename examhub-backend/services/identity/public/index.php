<?php

declare(strict_types=1);

use ExamHub\Contracts\Telemetry\HttpTelemetryHelper;
use ExamHub\Identity\Infrastructure\IdentityApplicationFactory;
use ExamHub\SharedKernel\Config\Env;
use ExamHub\SharedKernel\Config\ServiceConfig;
use ExamHub\SharedKernel\Database\DbConnection;
use ExamHub\SharedKernel\Database\RoutineGateway;
use ExamHub\SharedKernel\Http\Request;
use ExamHub\SharedKernel\Http\ServiceHttpKernel;

require_once __DIR__ . '/../bootstrap/autoload.php';

$env = new Env(__DIR__ . '/../.env');
$config = ServiceConfig::fromEnv($env, 'identity-service');
$gateway = new RoutineGateway((new DbConnection($config))->pdo());
$app = IdentityApplicationFactory::create($config, $gateway);

$authService = $app['authService'];
$telemetry = $app['telemetry'];

ServiceHttpKernel::handle(
    config: $config,
    router: $app['router'],
    authResolver: static fn (Request $incoming): ?array => $authService->authenticateFromToken($incoming->bearerToken()),
    telemetryCallback: static fn (string $requestId, Request $incoming, array $result, int $durationMs) =>
        HttpTelemetryHelper::emitFromResult($telemetry, $requestId, $incoming, $result, $durationMs),
);
