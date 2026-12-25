<?php

declare(strict_types=1);

$tests = [
    __DIR__ . '/AssessmentDomainTest.php',
    __DIR__ . '/AdaptiveExamConfigurationTest.php',
    __DIR__ . '/MaximumInformationSelectorTest.php',
    __DIR__ . '/RandomizedInformationSelectorTest.php',
    __DIR__ . '/ContentQuotaFeasibilityTest.php',
    __DIR__ . '/ItemExposurePolicyTest.php',
    __DIR__ . '/AdaptiveResponseServiceTest.php',
    __DIR__ . '/AdaptiveStoppingPolicyTest.php',
    __DIR__ . '/AdaptiveResultScorerTest.php',
    __DIR__ . '/AdaptiveFinalizationServiceTest.php',
    __DIR__ . '/AdaptiveSessionDeliveryServiceTest.php',
    __DIR__ . '/AdaptiveNextItemServiceTest.php',
    __DIR__ . '/HttpAbilityEstimatorTest.php',
    __DIR__ . '/AdaptiveSessionControllerTest.php',
    __DIR__ . '/AdaptiveSessionProgressServiceTest.php',
    __DIR__ . '/AdaptiveConfigurationServiceTest.php',
    __DIR__ . '/AdaptiveSessionStartServiceTest.php',
    __DIR__ . '/AdaptiveExamCatalogServiceTest.php',
    __DIR__ . '/AdaptiveExamResultsSnapshotServiceTest.php',
    __DIR__ . '/ExamValidationTest.php',
    __DIR__ . '/ResultAttemptIdempotencyTest.php',
];

foreach ($tests as $test) {
    $cmd = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($test);
    passthru($cmd, $code);
    if ($code !== 0) {
        exit($code);
    }
}

fwrite(STDOUT, "All Assessment service tests passed.\n");




