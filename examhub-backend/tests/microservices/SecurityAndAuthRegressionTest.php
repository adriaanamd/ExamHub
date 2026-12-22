<?php

declare(strict_types=1);

require_once __DIR__ . '/../../packages/shared-kernel/vendor/autoload.php';
require_once __DIR__ . '/../../packages/contracts/vendor/autoload.php';
require_once __DIR__ . '/../../services/assessment/bootstrap/autoload.php';
require_once __DIR__ . '/../../services/identity/bootstrap/autoload.php';

use ExamHub\Assessment\Infrastructure\AssessmentApplicationFactory;
use ExamHub\SharedKernel\Config\Env;
use ExamHub\SharedKernel\Config\ServiceConfig;
use ExamHub\SharedKernel\Database\RoutineGateway;
use ExamHub\SharedKernel\Http\Request;
use ExamHub\SharedKernel\Security\AesGcmCrypto;
use ExamHub\SharedKernel\Security\JwtService;

$failures = [];
$projectRoot = dirname(__DIR__, 3);

// 1. Verify frontend never embeds backend secrets or storage keys
$forbiddenFrontendRefs = [
    'VITE_TRANSPORT_ENCRYPTION_KEY',
    'APP_ENCRYPTION_KEY',
    'INTERNAL_SERVICE_TOKEN',
    'APP_JWT_SECRET',
    'encryptTransportPayload',
    'decryptTransportPayload',
];
$frontendFiles = [
    $projectRoot . '/examhub-frontend/.env.example',
    $projectRoot . '/examhub-frontend/src/shared/api/request.ts',
    $projectRoot . '/examhub-frontend/src/features/admin/api-reference/lib/api-reference.ts',
];
foreach ($frontendFiles as $file) {
    $contents = file_get_contents($file);
    if (!is_string($contents)) {
        $failures[] = "Unreadable frontend file: {$file}";
        continue;
    }
    foreach ($forbiddenFrontendRefs as $ref) {
        if (str_contains($contents, $ref)) {
            $failures[] = "Frontend file {$file} must not reference {$ref}.";
        }
    }
}

// 2. Verify services do not trust arbitrary client-supplied identity headers
$envPath = sys_get_temp_dir() . '/examhub_sec_' . uniqid('', true) . '.env';
file_put_contents($envPath, "DB_HOST=127.0.0.1\nDB_NAME=examhub\nDB_USER=root\nAPP_JWT_SECRET=sec-test-key\nAPP_ENCRYPTION_KEY=0123456789abcdef0123456789abcdef\nINTERNAL_SERVICE_TOKEN=internal-secret\n");
$config = ServiceConfig::fromEnv(new Env($envPath), 'assessment-service');
@unlink($envPath);

$app = AssessmentApplicationFactory::create($config, new RoutineGateway(new PDO('sqlite::memory:')));
$spoofedRes = $app['router']->dispatch(
    new Request('GET', '/exams', ['x-user-id' => 'admin-1', 'x-user-role' => 'admin'], []),
    static fn (Request $req): ?array => null, // No valid bearer token
);
if ($spoofedRes['status'] !== 401) {
    $failures[] = 'Service must reject spoofed X-User-Id/X-User-Role headers when bearer auth is absent.';
}

// 3. Verify RBAC rejection (403) when student attempts teacher/admin endpoint
$studentRes = $app['router']->dispatch(
    new Request('POST', '/exams', [], ['title' => 'Test']),
    static fn (Request $req): ?array => ['id' => 'stu-1', 'role' => 'student'],
);
if ($studentRes['status'] !== 403) {
    $failures[] = 'Student role must receive 403 on POST /exams.';
}

// 4. Verify AES-256-GCM split + legacy envelope compatibility
$crypto = new AesGcmCrypto('0123456789abcdef0123456789abcdef');
$legacy = $crypto->encryptLegacy('Student Bio');
if (!is_string($legacy) || $crypto->decryptValue(null, null, null, $legacy) !== 'Student Bio') {
    $failures[] = 'Legacy AES-256-GCM decrypt compatibility failed.';
}

// 5. Verify JWT tampering fails closed
$jwt = new JwtService('sec-test-key');
$tok = $jwt->issue(['sub' => 'u-1', 'role' => 'admin'], 60);
if ($jwt->verify($tok . 'tamper') !== null) {
    $failures[] = 'Tampered JWT must fail verification.';
}

if ($failures !== []) {
    fwrite(STDERR, implode("\n", $failures) . "\n");
    exit(1);
}

fwrite(STDOUT, "Security, RBAC, encryption, and secret boundary regression tests passed.\n");
