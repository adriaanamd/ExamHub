<?php

declare(strict_types=1);

require_once __DIR__ . '/../../packages/shared-kernel/vendor/autoload.php';
require_once __DIR__ . '/../../packages/contracts/vendor/autoload.php';
require_once __DIR__ . '/../../services/integrity/bootstrap/autoload.php';

use ExamHub\Contracts\Auth\HybridTokenSessionVerifier;
use ExamHub\Contracts\Telemetry\FailOpenHttpTelemetryPublisher;
use ExamHub\Integrity\Modules\Violations\Application\ExamViolationService;
use ExamHub\Integrity\Modules\Violations\Infrastructure\RoutineViolationRepository;
use ExamHub\SharedKernel\Config\Env;
use ExamHub\SharedKernel\Config\ServiceConfig;
use ExamHub\SharedKernel\Http\HttpTransport;
use ExamHub\SharedKernel\Security\JwtService;
use ExamHub\SharedKernel\Support\ApiException;

$failures = [];

$envPath = sys_get_temp_dir() . '/examhub_res_' . uniqid('', true) . '.env';
file_put_contents($envPath, implode("\n", [
    'DB_HOST=127.0.0.1',
    'DB_NAME=examhub',
    'DB_USER=root',
    'APP_JWT_SECRET=resilience-secret',
    'APP_ENCRYPTION_KEY=0123456789abcdef0123456789abcdef',
    'IDENTITY_SERVICE_URL=http://127.0.0.1:59991',
    'INTEGRITY_SERVICE_URL=http://127.0.0.1:59992',
    'AUTH_SESSION_MODE=rest',
]));
$config = ServiceConfig::fromEnv(new Env($envPath), 'resilience-test');
@unlink($envPath);

$downTransport = new class implements HttpTransport {
    public function request(string $method, string $url, array $headers = [], ?array $jsonBody = null, int $connectTimeoutMs = 500, int $timeoutMs = 2000): array
    {
        throw new RuntimeException('Connection refused');
    }
};

// 1. Noncritical HTTP telemetry fails open when Integrity is down
$telemetry = new FailOpenHttpTelemetryPublisher($config, $downTransport);
$telemetry->publishRequestLog('r1', 'GET', '/api/exams', 200, 5, 'u1', 'student', '127.0.0.1', 'Test', null);
$telemetry->publishAuditEvent('r1', 'GET', '/api/exams', '/exams', [], 200, 5, 'u1', 'student');

// 2. Identity outage in REST mode fails closed (returns null, never bypasses auth)
$jwt = new JwtService('resilience-secret');
$token = $jwt->issue(['sub' => 'u1', 'role' => 'student'], 60);
$verifier = new HybridTokenSessionVerifier($config, $jwt, $downTransport);
if ($verifier->verify($token, 'corr-outage') !== null) {
    $failures[] = 'Auth verifier must fail closed when Identity service is unreachable in rest mode.';
}

// 3. Integrity-critical violation write fails closed (throws 503) when logging DB is down
$violationService = new ExamViolationService(new RoutineViolationRepository(null));
try {
    $violationService->record('exam-1', 'stu-1', 'tab_switch', 'tab switch');
    $failures[] = 'Integrity-critical violation write must not succeed silently when DB is unavailable.';
} catch (ApiException $e) {
    if ($e->status !== 503) {
        $failures[] = 'Expected 503 when violation storage is unavailable.';
    }
}

if ($failures !== []) {
    fwrite(STDERR, implode("\n", $failures) . "\n");
    exit(1);
}

fwrite(STDOUT, "Failure isolation and degradation tests passed.\n");
