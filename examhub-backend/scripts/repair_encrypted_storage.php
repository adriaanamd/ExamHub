<?php

declare(strict_types=1);

use ExamHub\SharedKernel\Config\Env;
use ExamHub\SharedKernel\Config\ServiceConfig;
use ExamHub\SharedKernel\Database\DbConnection;
use ExamHub\SharedKernel\Database\RoutineGateway;
use ExamHub\SharedKernel\Security\AesGcmCrypto;
use ExamHub\SharedKernel\Security\EncryptionRepairService;
use ExamHub\SharedKernel\Security\LegacyEncryptedDataRepair;

require_once __DIR__ . '/../packages/shared-kernel/vendor/autoload.php';

try {
    $envFile = is_file(__DIR__ . '/../.env')
        ? __DIR__ . '/../.env'
        : __DIR__ . '/../services/identity/.env';
    $config = ServiceConfig::fromEnv(new Env($envFile), 'repair-cli');
    $gateway = new RoutineGateway((new DbConnection($config))->pdo());
    $crypto = new AesGcmCrypto($config->encryptionKey);
    $service = new EncryptionRepairService(
        $gateway,
        new LegacyEncryptedDataRepair($crypto),
    );

    $summary = $service->repairLegacyRecords();

    fwrite(STDOUT, "Legacy encrypted records repaired.\n");
    fwrite(STDOUT, sprintf("Users repaired: %d\n", $summary['usersRepaired'] ?? 0));
    fwrite(STDOUT, sprintf("Submissions repaired: %d\n", $summary['submissionsRepaired'] ?? 0));
    exit(0);
} catch (Throwable $throwable) {
    fwrite(STDERR, 'FAIL: ' . $throwable->getMessage() . "\n");
    exit(1);
}
