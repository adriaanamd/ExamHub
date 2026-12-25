<?php

declare(strict_types=1);

$tests = [
    __DIR__ . '/AnalyticsDomainTest.php',
    __DIR__ . '/PsychometricResponseMatrixTest.php',
    __DIR__ . '/ClassicalItemStatisticsTest.php',
    __DIR__ . '/DistractorAndCorrelationStatisticsTest.php',
    __DIR__ . '/ClassicalTestStatisticsTest.php',
    __DIR__ . '/LogisticPrimitivesTest.php',
    __DIR__ . '/RaschItemTest.php',
    __DIR__ . '/TwoParameterLogisticItemTest.php',
    __DIR__ . '/ThreeParameterLogisticItemTest.php',
    __DIR__ . '/GaussianQuadratureTest.php',
    __DIR__ . '/MarginalLikelihoodTest.php',
    __DIR__ . '/MaximumLikelihoodAbilityEstimatorTest.php',
    __DIR__ . '/MaximumAPosterioriAbilityEstimatorTest.php',
    __DIR__ . '/ExpectedAPosterioriAbilityEstimatorTest.php',
    __DIR__ . '/AbilityEstimationServiceTest.php',
    __DIR__ . '/AbilityEstimationRoutesTest.php',
    __DIR__ . '/ItemInformationTest.php',
    __DIR__ . '/TestInformationTest.php',
    __DIR__ . '/PsychometricReferenceFixturesTest.php',
    __DIR__ . '/IrtModelComparisonTest.php',
    __DIR__ . '/CalibrationRunTest.php',
    __DIR__ . '/CalibratedItemTest.php',
    __DIR__ . '/CalibrationSnapshotTest.php',
    __DIR__ . '/PsychometricServiceTest.php',
    __DIR__ . '/PythonCalibrationProcessTest.php',
    __DIR__ . '/InvalidatedStudentLookupTest.php',
    __DIR__ . '/AdaptiveResultsReportServiceTest.php',
    __DIR__ . '/HttpAdaptiveResultsSnapshotLookupTest.php',
    __DIR__ . '/AnalyticsUseCasesTest.php',
];

foreach ($tests as $test) {
    $cmd = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($test);
    passthru($cmd, $code);
    if ($code !== 0) {
        exit($code);
    }
}

fwrite(STDOUT, "All Analytics service tests passed.\n");



















