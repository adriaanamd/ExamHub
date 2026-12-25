<?php

declare(strict_types=1);

require_once __DIR__ . '/../bootstrap/autoload.php';

use ExamHub\Assessment\Modules\Adaptive\Infrastructure\HttpAbilityEstimator;
use ExamHub\SharedKernel\Config\Env;
use ExamHub\SharedKernel\Config\ServiceConfig;
use ExamHub\SharedKernel\Http\HttpTransport;
use ExamHub\SharedKernel\Support\ApiException;

$envPath = sys_get_temp_dir() . '/examhub_ability_client_' . uniqid('', true) . '.env';
file_put_contents($envPath, implode("\n", [
    'DB_HOST=127.0.0.1', 'DB_NAME=examhub', 'DB_USER=root',
    'APP_JWT_SECRET=ability-client-secret', 'APP_ENCRYPTION_KEY=0123456789abcdef0123456789abcdef',
    'ANALYTICS_SERVICE_URL=http://analytics.local', 'INTERNAL_SERVICE_TOKEN=ability-internal-token',
]));
$config = ServiceConfig::fromEnv(new Env($envPath), 'ability-client-test');
@unlink($envPath);

$calls = [];
$transport = new class($calls) implements HttpTransport {
    public function __construct(private array &$calls) {}
    public function request(string $method, string $url, array $headers = [], ?array $jsonBody = null, int $connectTimeoutMs = 500, int $timeoutMs = 2000): array
    {
        $this->calls[] = compact('method', 'url', 'headers', 'jsonBody');
        return ['status' => 200, 'body' => ['data' => ['ability' => 0.42, 'variance' => 0.38]]];
    }
};
$estimator = new HttpAbilityEstimator($config, $transport);
$result = $estimator->estimate(
    [['itemId' => 'q-1', 'correct' => true]],
    ['q-1' => ['model' => 'rasch', 'difficulty' => 0.2, 'discrimination' => 1.0, 'guessing' => 0.0]],
    'eap',
    ['mean' => 0.0, 'standardDeviation' => 1.0],
);
if ($result !== ['ability' => 0.42, 'variance' => 0.38]
    || ($calls[0]['method'] ?? '') !== 'POST'
    || !str_ends_with((string) ($calls[0]['url'] ?? ''), '/internal/psychometrics/ability-estimate')
    || ($calls[0]['headers']['X-Internal-Service-Token'] ?? '') !== 'ability-internal-token'
    || ($calls[0]['jsonBody']['method'] ?? '') !== 'eap') {
    fwrite(STDERR, "HTTP ability estimator did not make a private request or normalize its response.\n");
    exit(1);
}

$unavailable = new class implements HttpTransport {
    public function request(string $method, string $url, array $headers = [], ?array $jsonBody = null, int $connectTimeoutMs = 500, int $timeoutMs = 2000): array
    {
        return ['status' => 503, 'body' => []];
    }
};
try {
    (new HttpAbilityEstimator($config, $unavailable))->estimate(
        [['itemId' => 'q-1', 'correct' => true]],
        ['q-1' => ['model' => 'rasch', 'difficulty' => 0.0, 'discrimination' => 1.0]],
        'eap',
        [],
    );
    fwrite(STDERR, "HTTP ability estimator accepted an unavailable Analytics response.\n");
    exit(1);
} catch (ApiException $exception) {
    if ($exception->status !== 503) { throw $exception; }
}

fwrite(STDOUT, "HTTP ability estimator tests passed.\n");
