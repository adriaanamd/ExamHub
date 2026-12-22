<?php

declare(strict_types=1);

$backendRoot = dirname(__DIR__);

$suites = [
    $backendRoot . '/packages/shared-kernel/tests/SharedKernelTest.php',
    $backendRoot . '/packages/contracts/tests/ContractsTest.php',
    $backendRoot . '/services/integrity/tests/run_all.php',
    $backendRoot . '/services/analytics/tests/run_all.php',
    $backendRoot . '/services/identity/tests/run_all.php',
    $backendRoot . '/services/assessment/tests/run_all.php',
    $backendRoot . '/tests/architecture/MicroserviceDddBoundaryTest.php',
    $backendRoot . '/tests/GatewayAndInfraContractTest.php',
    $backendRoot . '/tests/microservices/MicroserviceRouteParityTest.php',
    $backendRoot . '/tests/microservices/SecurityAndAuthRegressionTest.php',
    $backendRoot . '/tests/microservices/FailureIsolationTest.php',
];

$withDb = in_array('--with-db', $argv ?? [], true) || getenv('TEST_WITH_DB') === '1';
if ($withDb) {
    $suites[] = $backendRoot . '/tests/microservices/DatabaseAndStoredProcCompatibilityTest.php';
    $suites[] = $backendRoot . '/tests/microservices/LiveGatewayIntegrationAndBenchmarkTest.php';
}

$failures = [];
foreach ($suites as $suite) {
    $label = str_replace($backendRoot . DIRECTORY_SEPARATOR, '', $suite);
    fwrite(STDOUT, "=== {$label} ===\n");
    $cmd = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($suite);
    passthru($cmd, $code);
    if ($code !== 0) {
        $failures[$label] = $code;
    }
}

if ($failures !== []) {
    fwrite(STDERR, "Failed microservices test suites:\n");
    foreach ($failures as $label => $code) {
        fwrite(STDERR, "- {$label} (exit {$code})\n");
    }
    exit(1);
}

fwrite(STDOUT, sprintf("All %d microservices test suites passed.\n", count($suites)));
