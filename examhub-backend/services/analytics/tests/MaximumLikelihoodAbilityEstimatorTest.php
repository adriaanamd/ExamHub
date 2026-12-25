<?php

declare(strict_types=1);

require_once __DIR__ . '/../bootstrap/autoload.php';

use ExamHub\Analytics\Modules\Psychometrics\Domain\MaximumLikelihoodAbilityEstimator;

$estimator = new MaximumLikelihoodAbilityEstimator();
$balanced = $estimator->estimate([
    ['response' => 1, 'difficulty' => -1.0],
    ['response' => 0, 'difficulty' => 1.0],
]);
if (abs($balanced['ability']) > 1.0e-6 || $balanced['status'] !== 'estimated'
    || $balanced['standardError'] === null) {
    fwrite(STDERR, "Balanced Rasch MLE reference mismatch.\n");
    exit(1);
}
$extreme = $estimator->estimate([
    ['response' => 1, 'difficulty' => 0.0], ['response' => 1, 'difficulty' => 0.0],
]);
if ($extreme['status'] !== 'boundary_estimate' || $extreme['ability'] < 3.99) {
    fwrite(STDERR, "Extreme MLE pattern should report a boundary estimate.\n");
    exit(1);
}
fwrite(STDOUT, "Maximum likelihood ability tests passed.\n");
