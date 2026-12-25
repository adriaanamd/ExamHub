<?php

declare(strict_types=1);

use ExamHub\Analytics\Modules\Psychometrics\Application\CalibrationJobProcessor;
use ExamHub\Analytics\Modules\Psychometrics\Infrastructure\PythonCalibrationProcess;
use ExamHub\SharedKernel\Config\Env;
use ExamHub\SharedKernel\Config\ServiceConfig;
use ExamHub\SharedKernel\Database\DbConnection;
use ExamHub\SharedKernel\Database\RoutineGateway;
use ExamHub\SharedKernel\Security\AesGcmCrypto;

require_once __DIR__ . '/../services/analytics/bootstrap/autoload.php';

try {
    $envFile = is_file(__DIR__ . '/../services/analytics/.env')
        ? __DIR__ . '/../services/analytics/.env'
        : __DIR__ . '/../.env';
    $config = ServiceConfig::fromEnv(new Env($envFile), 'psychometric-calibration-worker');
    $python = trim((string) getenv('PSYCHOMETRICS_PYTHON')) ?: 'python3';
    $process = new PythonCalibrationProcess(
        [$python],
        __DIR__ . '/../psychometrics-worker/calibrate.py',
    );
    $processor = new CalibrationJobProcessor(
        new RoutineGateway((new DbConnection($config))->pdo()),
        new AesGcmCrypto($config->encryptionKey),
        $process,
    );

    $maxArgument = isset($argv[1]) && !str_starts_with((string) $argv[1], '--') ? $argv[1] : '1';
    $maxJobs = filter_var($maxArgument, FILTER_VALIDATE_INT);
    if (!is_int($maxJobs) || $maxJobs < 1 || $maxJobs > 25) {
        throw new RuntimeException('Maximum calibration jobs must be an integer from 1 through 25.');
    }
    $continuous = in_array('--continuous', $argv, true);
    do {
        $processed = 0;
        for (; $processed < $maxJobs; $processed++) {
            $result = $processor->processNext();
            if (!$result['claimed']) {
                break;
            }
            fwrite(STDOUT, json_encode($result, JSON_THROW_ON_ERROR) . "\n");
        }
        if ($processed === 0 && !$continuous) {
            fwrite(STDOUT, "No calibration jobs were queued.\n");
        } elseif ($processed === 0 && $continuous) {
            sleep(10);
        }
    } while ($continuous);
    exit(0);
} catch (Throwable $throwable) {
    fwrite(STDERR, 'FAIL: ' . $throwable->getMessage() . "\n");
    exit(1);
}
