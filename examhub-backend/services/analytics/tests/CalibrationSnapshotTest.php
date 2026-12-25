<?php

declare(strict_types=1);

require_once __DIR__ . '/../bootstrap/autoload.php';

use ExamHub\Analytics\Modules\Psychometrics\Domain\CalibrationSnapshot;

$revision = hash('sha256', 'snapshot revision');
$snapshot = new CalibrationSnapshot(
    'q1', $revision, 'run1', 'rasch', 500,
    ['difficulty' => 0.4, 'discrimination' => 1.0], 0.2,
    ['diagnosticsPass' => true], 'calibrated',
);
if (!$snapshot->eligibleForProduction(200, 0.5) || !$snapshot->eligibleForPilot()) {
    fwrite(STDERR, "Eligible calibrated item was rejected.\n");
    exit(1);
}
$provisional = new CalibrationSnapshot(
    'q2', $revision, 'run2', 'rasch', 50, ['difficulty' => -0.3], null, [], 'provisional',
);
if ($provisional->eligibleForProduction(1, 1.0) || !$provisional->eligibleForPilot()) {
    fwrite(STDERR, "Provisional item eligibility policy mismatch.\n");
    exit(1);
}
fwrite(STDOUT, "Calibration snapshot eligibility tests passed.\n");
