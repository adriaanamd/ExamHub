<?php

declare(strict_types=1);

require_once __DIR__ . '/../bootstrap/autoload.php';

use ExamHub\Analytics\Modules\Psychometrics\Domain\LogisticPrimitives;

$fixtures = [
    [-2.0, 0.11920292202211755],
    [0.0, 0.5],
    [2.0, 0.8807970779778823],
];
foreach ($fixtures as [$input, $expected]) {
    if (abs(LogisticPrimitives::sigmoid($input) - $expected) > 1.0e-14) {
        fwrite(STDERR, "Sigmoid reference fixture mismatch.\n");
        exit(1);
    }
}
$observations = [
    ['response' => 1, 'linearPredictor' => 1000.0],
    ['response' => 0, 'linearPredictor' => -1000.0],
    ['response' => 0, 'linearPredictor' => 1000.0],
    ['response' => 1, 'linearPredictor' => -1000.0],
];
$logLikelihood = LogisticPrimitives::bernoulliLogLikelihood($observations);
if (!is_finite($logLikelihood) || abs($logLikelihood + 2000.0) > 1.0e-9) {
    fwrite(STDERR, "Extreme log-likelihood must stay finite.\n");
    exit(1);
}
try {
    LogisticPrimitives::sigmoid(INF);
    fwrite(STDERR, "Non-finite predictor was accepted.\n");
    exit(1);
} catch (InvalidArgumentException) {
}
fwrite(STDOUT, "Stable logistic primitive tests passed.\n");
