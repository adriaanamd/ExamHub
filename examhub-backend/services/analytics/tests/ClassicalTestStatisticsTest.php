<?php

declare(strict_types=1);

require_once __DIR__ . '/../bootstrap/autoload.php';

use ExamHub\Analytics\Modules\Psychometrics\Domain\ClassicalTestStatistics;

$stats = (new ClassicalTestStatistics())->calculate([
    ['i1' => 1, 'i2' => 1],
    ['i1' => 1, 'i2' => 0],
    ['i1' => 0, 'i2' => 1],
    ['i1' => 0, 'i2' => 0],
]);
if (abs((float) $stats['mean'] - 1.0) > 1.0e-12 || abs((float) $stats['median'] - 1.0) > 1.0e-12 || abs((float) $stats['variance'] - 2.0 / 3.0) > 1.0e-12) {
    fwrite(STDERR, "Score distribution fixture mismatch.\n");
    exit(1);
}
if (abs((float) $stats['kr20']) > 1.0e-12 || abs((float) $stats['cronbachAlpha']) > 1.0e-12 || abs((float) $stats['sem'] - sqrt(2.0 / 3.0)) > 1.0e-12) {
    fwrite(STDERR, "Independent items should have zero reliability in this fixture.\n");
    exit(1);
}
$perfect = (new ClassicalTestStatistics())->calculate([
    ['i1' => 1, 'i2' => 1], ['i1' => 1, 'i2' => 1], ['i1' => 0, 'i2' => 0], ['i1' => 0, 'i2' => 0],
]);
if (abs((float) $perfect['kr20'] - 1.0) > 1.0e-12 || abs((float) $perfect['sem']) > 1.0e-12) {
    fwrite(STDERR, "Perfectly consistent reliability fixture mismatch.\n");
    exit(1);
}
$missing = (new ClassicalTestStatistics())->calculate([['i1' => 1, 'i2' => null], ['i1' => 0, 'i2' => 1]]);
if ($missing['attemptN'] !== 1 || $missing['missingPolicy'] !== 'exclude_attempt') {
    fwrite(STDERR, "Missing-response policy mismatch.\n");
    exit(1);
}
fwrite(STDOUT, "Classical reliability statistics tests passed.\n");
