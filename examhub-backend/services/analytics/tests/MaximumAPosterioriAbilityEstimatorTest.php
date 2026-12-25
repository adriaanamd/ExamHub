<?php

declare(strict_types=1);

require_once __DIR__ . '/../bootstrap/autoload.php';

use ExamHub\Analytics\Modules\Psychometrics\Domain\MaximumAPosterioriAbilityEstimator;

$estimator = new MaximumAPosterioriAbilityEstimator();
$balanced = $estimator->estimate([
    ['response' => 1, 'difficulty' => -1.0], ['response' => 0, 'difficulty' => 1.0],
]);
if (abs($balanced['ability']) > 1.0e-6 || $balanced['posteriorStandardDeviation'] <= 0.0) {
    fwrite(STDERR, "Balanced MAP reference mismatch.\n");
    exit(1);
}
$extreme = $estimator->estimate(array_fill(0, 20, ['response' => 1, 'difficulty' => 0.0]));
if (!is_finite($extreme['ability']) || $extreme['status'] !== 'estimated' || $extreme['ability'] <= 0.0) {
    fwrite(STDERR, "Prior should keep an extreme MAP estimate finite.\n");
    exit(1);
}
fwrite(STDOUT, "Maximum a posteriori ability tests passed.\n");
