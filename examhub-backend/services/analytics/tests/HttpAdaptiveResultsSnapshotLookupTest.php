<?php

declare(strict_types=1);

require_once __DIR__ . '/../bootstrap/autoload.php';

use ExamHub\Analytics\Modules\Psychometrics\Infrastructure\HttpAdaptiveResultsSnapshotLookup;
use ExamHub\SharedKernel\Config\Env;
use ExamHub\SharedKernel\Config\ServiceConfig;
use ExamHub\SharedKernel\Http\HttpTransport;
use ExamHub\SharedKernel\Support\ApiException;

$envPath = sys_get_temp_dir() . '/examhub_adaptive_results_' . uniqid('', true) . '.env';
file_put_contents($envPath, implode("\n", [
    'DB_HOST=127.0.0.1', 'DB_NAME=examhub', 'DB_USER=root',
    'APP_JWT_SECRET=lookup-test-secret', 'APP_ENCRYPTION_KEY=0123456789abcdef0123456789abcdef',
    'ASSESSMENT_SERVICE_URL=http://assessment.local', 'INTERNAL_SERVICE_TOKEN=adaptive-results-token',
]));
$config = ServiceConfig::fromEnv(new Env($envPath), 'adaptive-results-test');
@unlink($envPath);

$calls = [];
$transport = new class($calls) implements HttpTransport {
    public function __construct(private array &$calls) {}
    public function request(string $method, string $url, array $headers = [], ?array $jsonBody = null, int $connectTimeoutMs = 500, int $timeoutMs = 2000): array
    {
        $this->calls[] = compact('method', 'url', 'headers', 'jsonBody');
        return ['status' => 200, 'body' => ['data' => ['exam' => ['id' => 'exam-1'], 'sessions' => []]]];
    }
};
$lookup = new HttpAdaptiveResultsSnapshotLookup($config, $transport);
$snapshot = $lookup->getForOwner(['id' => 'teacher-1', 'role' => 'teacher'], 'exam-1', 'correlation-1');
if (($snapshot['exam']['id'] ?? '') !== 'exam-1' || ($calls[0]['method'] ?? '') !== 'POST'
    || !str_ends_with((string) ($calls[0]['url'] ?? ''), '/internal/psychometrics/exams/exam-1/adaptive-results')
    || ($calls[0]['headers']['X-Internal-Service-Token'] ?? '') !== 'adaptive-results-token'
    || ($calls[0]['headers']['X-Correlation-Id'] ?? '') !== 'correlation-1'
    || ($calls[0]['jsonBody']['userId'] ?? '') !== 'teacher-1') {
    fwrite(STDERR, "Adaptive results lookup did not call the owner-scoped internal endpoint.\n");
    exit(1);
}

$notFound = new class implements HttpTransport {
    public function request(string $method, string $url, array $headers = [], ?array $jsonBody = null, int $connectTimeoutMs = 500, int $timeoutMs = 2000): array
    {
        return ['status' => 404, 'body' => ['data' => ['error' => 'Not found']]];
    }
};
try {
    (new HttpAdaptiveResultsSnapshotLookup($config, $notFound))->getForOwner(
        ['id' => 'teacher-2', 'role' => 'teacher'], 'exam-1', 'correlation-2',
    );
    fwrite(STDERR, "Adaptive results lookup did not preserve the owner-scoped 404.\n");
    exit(1);
} catch (ApiException $exception) {
    if ($exception->status !== 404) { throw $exception; }
}

fwrite(STDOUT, "Adaptive results HTTP lookup tests passed.\n");
