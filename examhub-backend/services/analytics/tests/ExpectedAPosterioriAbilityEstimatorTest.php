<?php

declare(strict_types=1);

require_once __DIR__ . '/../bootstrap/autoload.php';

use ExamHub\Analytics\Modules\Psychometrics\Domain\ExpectedAPosterioriAbilityEstimator;

$estimator = new ExpectedAPosterioriAbilityEstimator();
$allCorrect = $estimator->estimate(array_fill(0, 5, ['response' => 1, 'difficulty' => 0.0]));
$allIncorrect = $estimator->estimate(array_fill(0, 5, ['response' => 0, 'difficulty' => 0.0]));
if (!is_finite($allCorrect['ability']) || $allCorrect['ability'] <= 0.0
    || $allCorrect['posteriorStandardDeviation'] <= 0.0
    || !is_finite($allIncorrect['ability']) || $allIncorrect['ability'] >= 0.0) {
    fwrite(STDERR, "EAP extreme response estimates must be finite and ordered.\n");
    exit(1);
}
if ($allCorrect['interval95']['lower'] >= $allCorrect['interval95']['upper']) {
    fwrite(STDERR, "EAP credible interval is invalid.\n");
    exit(1);
}
fwrite(STDOUT, "Expected a posteriori ability tests passed.\n");
