<?php

declare(strict_types=1);

require_once __DIR__ . '/../vendor/autoload.php';

use ExamHub\SharedKernel\Config\Env;
use ExamHub\SharedKernel\Config\ServiceConfig;
use ExamHub\SharedKernel\Events\DomainEvent;
use ExamHub\SharedKernel\Events\DomainEventDispatcher;
use ExamHub\SharedKernel\Http\InternalServiceAuth;
use ExamHub\SharedKernel\Http\Request;
use ExamHub\SharedKernel\Http\Router;
use ExamHub\SharedKernel\Security\AesGcmCrypto;
use ExamHub\SharedKernel\Security\EncryptedFieldDecoder;
use ExamHub\SharedKernel\Security\JwtService;
use ExamHub\SharedKernel\Support\ValueNormalizer;

$failures = [];

$crypto = new AesGcmCrypto('0123456789abcdef0123456789abcdef');
$decoder = new EncryptedFieldDecoder($crypto, new ValueNormalizer());
$enc = $crypto->encrypt('Computer Science');
if ($enc === null) {
    $failures[] = 'AesGcmCrypto failed to encrypt value.';
} else {
    $decrypted = $decoder->decryptField([
        'departmentCiphertext' => $enc['ciphertext'],
        'departmentIv' => $enc['iv'],
        'departmentTag' => $enc['tag'],
    ], 'departmentCiphertext', 'departmentIv', 'departmentTag', 'departmentEnc');
    if ($decrypted !== 'Computer Science') {
        $failures[] = 'EncryptedFieldDecoder failed to decrypt structured field.';
    }
}

$jwt = new JwtService('test-secret-123');
$token = $jwt->issue(['sub' => 'u-1', 'role' => 'teacher'], 120);
$claims = $jwt->verify($token);
if (!is_array($claims) || ($claims['sub'] ?? null) !== 'u-1') {
    $failures[] = 'JwtService failed to verify issued token.';
}

$router = new Router();
$router->add('POST', '/internal/ping', static fn (): array => ['status' => 200, 'data' => ['ok' => true]], false, [], true);
$unauthedInternal = $router->dispatch(
    new Request('POST', '/internal/ping', [], []),
    static fn (): ?array => null,
    static fn (Request $req): bool => $req->header('x-internal-service-token') === 'secret-token',
);
if ($unauthedInternal['status'] !== 403) {
    $failures[] = 'Router must reject internal-only routes without valid internal token.';
}

$authedInternal = $router->dispatch(
    new Request('POST', '/internal/ping', ['x-internal-service-token' => 'secret-token'], []),
    static fn (): ?array => null,
    static fn (Request $req): bool => $req->header('x-internal-service-token') === 'secret-token',
);
if ($authedInternal['status'] !== 200) {
    $failures[] = 'Router must allow internal-only routes with valid internal token.';
}

$dispatcher = new DomainEventDispatcher();
$received = 0;
$dispatcher->subscribe('sample.event', static function (DomainEvent $event) use (&$received): void {
    if ($event->eventName() === 'sample.event') {
        $received++;
    }
});
$dispatcher->dispatch(new class implements DomainEvent {
    public function eventName(): string { return 'sample.event'; }
    public function occurredAt(): string { return '2026-12-22T00:00:00Z'; }
    public function payload(): array { return ['id' => '1']; }
});
if ($received !== 1 || count($dispatcher->dispatchedEvents()) !== 1) {
    $failures[] = 'DomainEventDispatcher did not deliver domain event.';
}

$envPath = sys_get_temp_dir() . '/examhub_sk_test_' . uniqid('', true) . '.env';
file_put_contents($envPath, "DB_HOST=127.0.0.1\nDB_NAME=examhub\nDB_USER=root\nAPP_JWT_SECRET=abc\nAPP_ENCRYPTION_KEY=0123456789abcdef0123456789abcdef\nINTERNAL_SERVICE_TOKEN=secret-token\n");
$config = ServiceConfig::fromEnv(new Env($envPath), 'shared-test');
@unlink($envPath);

if (!InternalServiceAuth::verifyRequest(new Request('GET', '/internal/ping', ['x-internal-service-token' => 'secret-token'], []), $config)) {
    $failures[] = 'InternalServiceAuth failed to validate matching token.';
}
if (InternalServiceAuth::verifyRequest(new Request('GET', '/internal/ping', ['x-internal-service-token' => 'wrong'], []), $config)) {
    $failures[] = 'InternalServiceAuth accepted invalid token.';
}

if ($failures !== []) {
    fwrite(STDERR, implode("\n", $failures) . "\n");
    exit(1);
}

fwrite(STDOUT, "SharedKernel unit tests passed.\n");
