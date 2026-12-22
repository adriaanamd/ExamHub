<?php

declare(strict_types=1);

use ExamHub\SharedKernel\Config\Env;
use ExamHub\SharedKernel\Config\ServiceConfig;
use ExamHub\SharedKernel\Database\LogDbConnection;
use ExamHub\SharedKernel\Database\RoutineGateway;

require_once __DIR__ . '/../packages/shared-kernel/vendor/autoload.php';

try {
    $envFile = is_file(__DIR__ . '/../services/integrity/.env')
        ? __DIR__ . '/../services/integrity/.env'
        : __DIR__ . '/../.env';
    $config = ServiceConfig::fromEnv(new Env($envFile), 'retention-cli');
    $gateway = new RoutineGateway((new LogDbConnection($config))->pdo());
    $retentionDays = max(1, $config->logRetentionDays);

    $gateway->call('sp_log_retention_purge', [$retentionDays]);

    fwrite(
        STDOUT,
        sprintf("Log retention purge completed for records older than %d days.\n", $retentionDays),
    );
    exit(0);
} catch (Throwable $throwable) {
    fwrite(STDERR, 'FAIL: ' . $throwable->getMessage() . "\n");
    exit(1);
}
