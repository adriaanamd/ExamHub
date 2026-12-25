<?php

declare(strict_types=1);

$tests = [
    __DIR__ . '/IntegrityDomainTest.php',
    __DIR__ . '/IntegrityUseCasesTest.php',
    __DIR__ . '/AdaptiveExamAuditServiceTest.php',
];

foreach ($tests as $test) {
    $cmd = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($test);
    passthru($cmd, $code);
    if ($code !== 0) {
        exit($code);
    }
}

fwrite(STDOUT, "All Integrity service tests passed.\n");
