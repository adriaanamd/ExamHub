<?php

declare(strict_types=1);

use ExamHub\Assessment\Infrastructure\AssessmentApplicationFactory;
use ExamHub\Contracts\Telemetry\HttpTelemetryHelper;
use ExamHub\SharedKernel\Config\Env;
use ExamHub\SharedKernel\Config\ServiceConfig;
use ExamHub\SharedKernel\Database\DbConnection;
use ExamHub\SharedKernel\Database\RoutineGateway;
use ExamHub\SharedKernel\Http\Request;
use ExamHub\SharedKernel\Http\ServiceHttpKernel;

require_once __DIR__ . '/../bootstrap/autoload.php';

$env = new Env(__DIR__ . '/../.env');
$config = ServiceConfig::fromEnv($env, 'assessment-service');
$gateway = new RoutineGateway((new DbConnection($config))->pdo());
$app = AssessmentApplicationFactory::create($config, $gateway);

$tokenVerifier = $app['tokenVerifier'];
$telemetry = $app['telemetry'];

ServiceHttpKernel::handle(
    config: $config,
    router: $app['router'],
    authResolver: static fn (Request $incoming): ?array => $tokenVerifier->verify(
        (string) ($incoming->bearerToken() ?? ''),
        $incoming->correlationId(),
    ),
    telemetryCallback: static fn (string $requestId, Request $incoming, array $result, int $durationMs) =>
        HttpTelemetryHelper::emitFromResult($telemetry, $requestId, $incoming, $result, $durationMs),
);
