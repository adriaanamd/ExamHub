<?php

declare(strict_types=1);

require_once __DIR__ . '/../bootstrap/autoload.php';

use ExamHub\Analytics\Modules\Psychometrics\Domain\DistractorAndCorrelationStatistics;

$result = (new DistractorAndCorrelationStatistics())->calculate([
    ['option' => 'A', 'correct' => true, 'totalScore' => 4],
    ['option' => 'B', 'correct' => false, 'totalScore' => 3],
    ['option' => 'B', 'correct' => false, 'totalScore' => 2],
    ['option' => null, 'correct' => false, 'totalScore' => 1],
], ['A', 'B', 'C']);
if ($result['validN'] !== 4 || $result['omittedN'] !== 1 || $result['options'][1]['count'] !== 2) {
    fwrite(STDERR, "Distractor counts or omission counts mismatch.\n");
    exit(1);
}
if ($result['correctedPointBiserial'] === null || abs($result['correctedPointBiserial'] - 0.5222329678670935) > 1.0e-12) {
    fwrite(STDERR, "Corrected point-biserial reference mismatch.\n");
    exit(1);
}
$withMissingResponse = (new DistractorAndCorrelationStatistics())->calculate([
    ['option' => 'A', 'correct' => true, 'totalScore' => 4],
    ['option' => 'B', 'correct' => false, 'totalScore' => 3],
    ['option' => 'B', 'correct' => false, 'totalScore' => 2],
    ['option' => null, 'correct' => false, 'totalScore' => 1],
    ['option' => null, 'correct' => null, 'totalScore' => 0],
], ['A', 'B', 'C']);
if ($withMissingResponse['validN'] !== 5 || $withMissingResponse['omittedN'] !== 2
    || abs((float) $withMissingResponse['correctedPointBiserial'] - 0.5222329678670935) > 1.0e-12) {
    fwrite(STDERR, "Missing item responses must count as omissions without entering the item-total correlation.\n");
    exit(1);
}
$degenerate = (new DistractorAndCorrelationStatistics())->calculate(
    array_fill(0, 3, ['option' => 'A', 'correct' => true, 'totalScore' => 5]), ['A', 'B'],
);
if ($degenerate['correctedPointBiserial'] !== null) {
    fwrite(STDERR, "Zero-variance correlation must be undefined.\n");
    exit(1);
}
fwrite(STDOUT, "Distractor and corrected item-total tests passed.\n");
