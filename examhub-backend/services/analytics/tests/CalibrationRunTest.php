<?php

declare(strict_types=1);

require_once __DIR__ . '/../bootstrap/autoload.php';

use ExamHub\Analytics\Modules\Psychometrics\Domain\CalibrationRun;

$run = new CalibrationRun(
    id: 'run-1', constructId: 'construct-1', requestedBy: 'teacher-1', model: 'rasch',
    datasetSha256: str_repeat('a', 64), configuration: ['prior' => ['mean' => 0, 'sd' => 1]],
);
$run->transition('running');
$run->transition('converged');
$run->transition('rolled_back');
if ($run->status() !== 'rolled_back' || $run->version() !== 3) {
    fwrite(STDERR, "Calibration run versioned lifecycle mismatch.\n");
    exit(1);
}
try {
    $run->transition('running');
    fwrite(STDERR, "Terminal calibration run accepted an invalid transition.\n");
    exit(1);
} catch (DomainException) {
}
fwrite(STDOUT, "Calibration lifecycle tests passed.\n");
