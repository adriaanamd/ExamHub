<?php

declare(strict_types=1);

require_once __DIR__ . '/../vendor/autoload.php';

use ExamHub\Contracts\Auth\HybridTokenSessionVerifier;
use ExamHub\Contracts\Routing\GatewayRouteCatalog;
use ExamHub\Contracts\Telemetry\FailOpenHttpTelemetryPublisher;
use ExamHub\Contracts\Users\HybridStudentDirectoryClient;
use ExamHub\SharedKernel\Config\Env;
use ExamHub\SharedKernel\Config\ServiceConfig;
use ExamHub\SharedKernel\Http\HttpTransport;
use ExamHub\SharedKernel\Security\JwtService;

$failures = [];

$routes = GatewayRouteCatalog::publicRoutes();
if (count($routes) !== 63) {
    $failures[] = sprintf('Expected 63 canonical public routes (62 service routes + gateway health), got %d.', count($routes));
}

$envPath = sys_get_temp_dir() . '/examhub_contracts_' . uniqid('', true) . '.env';
file_put_contents($envPath, implode("\n", [
    'DB_HOST=127.0.0.1',
    'DB_NAME=examhub',
    'DB_USER=root',
    'APP_JWT_SECRET=contract-secret',
    'APP_ENCRYPTION_KEY=0123456789abcdef0123456789abcdef',
    'IDENTITY_SERVICE_URL=http://identity.local',
    'INTEGRITY_SERVICE_URL=http://integrity.local',
    'INTERNAL_SERVICE_TOKEN=internal-secret',
    'AUTH_SESSION_MODE=rest',
]));
$config = ServiceConfig::fromEnv(new Env($envPath), 'contracts-test');
@unlink($envPath);

$jwt = new JwtService('contract-secret');
$validToken = $jwt->issue(['sub' => 'user-42', 'role' => 'student'], 120);

$recordedCalls = [];
$mockTransport = new class($recordedCalls) implements HttpTransport {
    /** @var array<int, array<string, mixed>> */
    public array $calls;

    public function __construct(array &$calls)
    {
        $this->calls = &$calls;
    }

    public function request(
        string $method,
        string $url,
        array $headers = [],
        ?array $jsonBody = null,
        int $connectTimeoutMs = 500,
        int $timeoutMs = 2000,
    ): array {
        $this->calls[] = ['method' => $method, 'url' => $url, 'headers' => $headers, 'body' => $jsonBody];

        if (str_ends_with($url, '/internal/auth/introspect')) {
            return [
                'status' => 200,
                'body' => [
                    'active' => true,
                    'user' => ['id' => 'user-42', 'role' => 'student', 'name' => 'Test Student', 'email' => 's@example.com'],
                ],
            ];
        }

        if (str_ends_with($url, '/internal/users/user-42')) {
            return [
                'status' => 200,
                'body' => [
                    'user' => ['id' => 'user-42', 'name' => 'Test Student', 'email' => 's@example.com', 'role' => 'student'],
                ],
            ];
        }

        throw new RuntimeException('Simulated telemetry outage');
    }
};

$verifier = new HybridTokenSessionVerifier($config, $jwt, $mockTransport);

// Invalid JWT should fail locally without network call
if ($verifier->verify('invalid.jwt.token', 'corr-1') !== null) {
    $failures[] = 'Invalid JWT should be rejected.';
}
if (count($recordedCalls) !== 0) {
    $failures[] = 'Invalid JWT must not trigger an HTTP call to Identity.';
}

$verifiedUser = $verifier->verify($validToken, 'corr-2');
if (!is_array($verifiedUser) || ($verifiedUser['id'] ?? null) !== 'user-42') {
    $failures[] = 'Valid token should verify via Identity introspection contract.';
}
if (($recordedCalls[0]['headers']['X-Correlation-Id'] ?? '') !== 'corr-2') {
    $failures[] = 'Correlation ID was not propagated to Identity.';
}

$studentClient = new HybridStudentDirectoryClient($config, $mockTransport);
$student = $studentClient->findUserById('user-42', 'corr-3');
if (!is_array($student) || ($student['role'] ?? '') !== 'student') {
    $failures[] = 'HybridStudentDirectoryClient failed to resolve user via REST.';
}

// Fail-open telemetry must never throw even if Integrity is down
$telemetry = new FailOpenHttpTelemetryPublisher($config, $mockTransport);
$telemetry->publishRequestLog('req-1', 'GET', '/api/exams', 200, 12, 'user-42', 'student', '127.0.0.1', 'PHPUnit', null);
$telemetry->publishAuditEvent('req-1', 'GET', '/api/exams', '/exams', [], 200, 12, 'user-42', 'student');

if ($failures !== []) {
    fwrite(STDERR, implode("\n", $failures) . "\n");
    exit(1);
}

fwrite(STDOUT, "Contracts package tests passed.\n");
