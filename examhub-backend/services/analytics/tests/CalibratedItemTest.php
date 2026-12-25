<?php

declare(strict_types=1);

require_once __DIR__ . '/../bootstrap/autoload.php';

use ExamHub\Analytics\Modules\Psychometrics\Domain\CalibratedItem;

$revision = hash('sha256', 'item revision 1');
$item = new CalibratedItem('q1', $revision);
$item->applyCalibration('run1', $revision, true);
if ($item->status() !== 'calibrated' || $item->calibrationRunId() !== 'run1') {
    fwrite(STDERR, "Calibration lifecycle activation failed.\n");
    exit(1);
}
$item->reviseContent(hash('sha256', 'item revision 2'));
if ($item->status() !== 'retired' || $item->calibrationRunId() !== null) {
    fwrite(STDERR, "Substantive revision did not retire prior calibration.\n");
    exit(1);
}
try {
    $item->applyCalibration('old-run', $revision, true);
    fwrite(STDERR, "Retired item accepted stale calibration.\n");
    exit(1);
} catch (DomainException) {
}
fwrite(STDOUT, "Calibrated item lifecycle tests passed.\n");
