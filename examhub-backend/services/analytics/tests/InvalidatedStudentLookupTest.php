<?php

declare(strict_types=1);

require_once __DIR__ . '/../bootstrap/autoload.php';

use ExamHub\Analytics\Modules\Psychometrics\Infrastructure\HttpInvalidatedStudentLookup;
use ExamHub\SharedKernel\Config\Env;
use ExamHub\SharedKernel\Config\ServiceConfig;
use ExamHub\SharedKernel\Http\HttpTransport;
use ExamHub\SharedKernel\Support\ApiException;

$envPath = sys_get_temp_dir() . '/examhub_integrity_lookup_' . uniqid('', true) . '.env';
file_put_contents($envPath, implode("\n", [
    'DB_HOST=127.0.0.1', 'DB_NAME=examhub', 'DB_USER=root',
    'APP_JWT_SECRET=lookup-test-secret', 'APP_ENCRYPTION_KEY=0123456789abcdef0123456789abcdef',
    'INTEGRITY_SERVICE_URL=http://integrity.local', 'INTERNAL_SERVICE_TOKEN=lookup-internal-token',
]));
$config = ServiceConfig::fromEnv(new Env($envPath), 'lookup-test');
@unlink($envPath);

$calls = [];
$transport = new class($calls) implements HttpTransport {
    public function __construct(private array &$calls) {}
    public function request(string $method, string $url, array $headers = [], ?array $jsonBody = null, int $connectTimeoutMs = 500, int $timeoutMs = 2000): array
    {
        $this->calls[] = compact('method', 'url', 'headers', 'jsonBody', 'connectTimeoutMs', 'timeoutMs');
        return ['status' => 200, 'body' => ['data' => ['studentIds' => [' student-1 ', '', 'student-1', 42]]]];
    }
};
$client = new HttpInvalidatedStudentLookup($config, $transport);
$ids = $client->findForExam(['id' => 'teacher-1', 'role' => 'teacher'], 'exam-1', 'request-123');
if ($ids !== ['student-1'] || ($calls[0]['method'] ?? '') !== 'POST'
    || !str_ends_with((string) ($calls[0]['url'] ?? ''), '/internal/psychometrics/exams/exam-1/invalidated-students')
    || ($calls[0]['headers']['X-Internal-Service-Token'] ?? '') !== 'lookup-internal-token'
    || ($calls[0]['headers']['X-Correlation-Id'] ?? '') !== 'request-123'
    || ($calls[0]['jsonBody']['userId'] ?? '') !== 'teacher-1') {
    fwrite(STDERR, "Integrity lookup did not normalize ids or send the authenticated owner context.\n");
    exit(1);
}

$unavailable = new class implements HttpTransport {
    public function request(string $method, string $url, array $headers = [], ?array $jsonBody = null, int $connectTimeoutMs = 500, int $timeoutMs = 2000): array
    {
        return ['status' => 503, 'body' => []];
    }
};
try {
    (new HttpInvalidatedStudentLookup($config, $unavailable))->findForExam(
        ['id' => 'teacher-1', 'role' => 'teacher'], 'exam-1', 'request-124',
    );
    fwrite(STDERR, "Analytics accepted an unavailable Integrity invalidation lookup.\n");
    exit(1);
} catch (ApiException $exception) {
    if ($exception->status !== 503) { throw $exception; }
}

fwrite(STDOUT, "Integrity invalidation lookup client tests passed.\n");
