<?php

declare(strict_types=1);

require_once __DIR__ . '/../bootstrap/autoload.php';

use ExamHub\Identity\Infrastructure\IdentityApplicationFactory;
use ExamHub\SharedKernel\Config\Env;
use ExamHub\SharedKernel\Config\ServiceConfig;
use ExamHub\SharedKernel\Database\RoutineGateway;
use ExamHub\SharedKernel\Http\Request;

$failures = [];

$envPath = sys_get_temp_dir() . '/examhub_id_contract_' . uniqid('', true) . '.env';
file_put_contents($envPath, "DB_HOST=127.0.0.1\nDB_NAME=examhub\nDB_USER=root\nAPP_JWT_SECRET=s\nAPP_ENCRYPTION_KEY=0123456789abcdef0123456789abcdef\nINTERNAL_SERVICE_TOKEN=int-tok\n");
$config = ServiceConfig::fromEnv(new Env($envPath), 'identity-service');
@unlink($envPath);

$app = IdentityApplicationFactory::create($config, new RoutineGateway(new PDO('sqlite::memory:')));

$health = $app['router']->dispatch(new Request('GET', '/health', [], []), static fn (): ?array => null);
if ($health['status'] !== 200 || ($health['data']['service'] ?? '') !== 'identity-service') {
    $failures[] = 'Identity /health check failed.';
}

$forbiddenIntrospect = $app['router']->dispatch(
    new Request('POST', '/internal/auth/introspect', [], ['token' => 'abc']),
    static fn (): ?array => null,
    static fn (Request $r): bool => $r->header('x-internal-service-token') === 'int-tok',
);
if ($forbiddenIntrospect['status'] !== 403) {
    $failures[] = 'Internal introspection must reject requests without valid internal token.';
}

$okIntrospect = $app['router']->dispatch(
    new Request('POST', '/internal/auth/introspect', ['x-internal-service-token' => 'int-tok'], ['token' => 'bad.jwt.token']),
    static fn (): ?array => null,
    static fn (Request $r): bool => $r->header('x-internal-service-token') === 'int-tok',
);
if ($okIntrospect['status'] !== 200 || ($okIntrospect['data']['active'] ?? true) !== false) {
    $failures[] = 'Internal introspection should return active=false for invalid JWT.';
}

if ($failures !== []) {
    fwrite(STDERR, implode("\n", $failures) . "\n");
    exit(1);
}

fwrite(STDOUT, "Identity introspection contract tests passed.\n");
