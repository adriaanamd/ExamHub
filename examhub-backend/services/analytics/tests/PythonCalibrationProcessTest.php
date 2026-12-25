<?php

declare(strict_types=1);

require_once __DIR__ . '/../bootstrap/autoload.php';

use ExamHub\Analytics\Modules\Psychometrics\Infrastructure\PythonCalibrationProcess;

$scriptPath = tempnam(sys_get_temp_dir(), 'examhub-calibration-process-');
if (!is_string($scriptPath)) {
    throw new RuntimeException('Could not allocate a temporary calibration process fixture.');
}
try {
    file_put_contents($scriptPath, <<<'PHP'
<?php
$payload = json_decode(stream_get_contents(STDIN), true, 512, JSON_THROW_ON_ERROR);
echo json_encode(['model' => $payload['model'], 'itemCount' => count($payload['itemIds'])]);
PHP);
    $process = new PythonCalibrationProcess([PHP_BINARY], $scriptPath);
    $heartbeatCalls = 0;
    $result = $process->fit(
        ['model' => 'rasch', 'itemIds' => ['q-a', 'q-b']],
        static function () use (&$heartbeatCalls): bool { $heartbeatCalls++; return true; },
    );
    if (($result['model'] ?? null) !== 'rasch' || ($result['itemCount'] ?? null) !== 2 || $heartbeatCalls < 1) {
        throw new RuntimeException('Calibration process did not send and receive bounded JSON over stdio.');
    }
    try {
        $process->fit(['model' => 'rasch', 'large' => str_repeat('x', 16 * 1024 * 1024)]);
        throw new RuntimeException('Calibration process accepted an oversized payload.');
    } catch (RuntimeException $exception) {
        if ($exception->getMessage() !== 'calibration_payload_exceeds_process_limit') {
            throw $exception;
        }
    }
} finally {
    @unlink($scriptPath);
}

fwrite(STDOUT, "Python calibration process transport tests passed.\n");
