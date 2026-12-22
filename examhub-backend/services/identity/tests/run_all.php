<?php

declare(strict_types=1);

$tests = [
    __DIR__ . '/IdentityDomainTest.php',
    __DIR__ . '/IdentityUseCasesTest.php',
    __DIR__ . '/IdentityIntrospectionContractTest.php',
];

foreach ($tests as $test) {
    $cmd = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($test);
    passthru($cmd, $code);
    if ($code !== 0) {
        exit($code);
    }
}

fwrite(STDOUT, "All Identity service tests passed.\n");
