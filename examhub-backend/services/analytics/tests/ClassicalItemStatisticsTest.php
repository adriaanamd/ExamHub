<?php

declare(strict_types=1);

require_once __DIR__ . '/../bootstrap/autoload.php';

use ExamHub\Analytics\Modules\Psychometrics\Domain\ClassicalItemStatistics;

$calculator = new ClassicalItemStatistics();
$result = $calculator->calculate([
    ['correct' => true, 'totalScore' => 90],
    ['correct' => true, 'totalScore' => 80],
    ['correct' => true, 'totalScore' => 70],
    ['correct' => false, 'totalScore' => 60],
    ['correct' => false, 'totalScore' => 50],
    ['correct' => false, 'totalScore' => 40],
    ['correct' => true, 'totalScore' => 30],
    ['correct' => false, 'totalScore' => 20],
]);
if ($result['difficulty'] !== 0.5 || $result['discrimination'] !== 0.5 || $result['groupSize'] !== 2) {
    fwrite(STDERR, "Classical item difficulty or discrimination mismatch.\n");
    exit(1);
}
$allCorrect = $calculator->calculate(array_fill(0, 8, ['correct' => true, 'totalScore' => 1]));
if (abs((float) $allCorrect['difficulty'] - 1.0) > 1.0e-12 || abs((float) $allCorrect['discrimination']) > 1.0e-12) {
    fwrite(STDERR, "All-correct item handling mismatch.\n");
    exit(1);
}
$small = $calculator->calculate([['correct' => true, 'totalScore' => 1]]);
if ($small['difficulty'] != 1.0 || $small['discrimination'] !== null || $small['warning'] === null) {
    fwrite(STDERR, "Insufficient-sample handling mismatch.\n");
    exit(1);
}
fwrite(STDOUT, "Classical item statistics tests passed.\n");



