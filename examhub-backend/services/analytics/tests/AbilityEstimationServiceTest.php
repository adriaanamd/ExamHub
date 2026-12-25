<?php

declare(strict_types=1);

require_once __DIR__ . '/../bootstrap/autoload.php';

use ExamHub\Analytics\Modules\Psychometrics\Application\AbilityEstimationService;
use ExamHub\Analytics\Modules\Psychometrics\Domain\ExpectedAPosterioriAbilityEstimator;
use ExamHub\Analytics\Modules\Psychometrics\Domain\MaximumAPosterioriAbilityEstimator;
use ExamHub\Analytics\Modules\Psychometrics\Domain\MaximumLikelihoodAbilityEstimator;

$service = new AbilityEstimationService(
    new MaximumLikelihoodAbilityEstimator(),
    new MaximumAPosterioriAbilityEstimator(),
    new ExpectedAPosterioriAbilityEstimator(),
);
$input = [
    'method' => 'eap',
    'prior' => ['mean' => 0.0, 'standardDeviation' => 1.0],
    'responses' => [['itemId' => 'q-1', 'correct' => true], ['itemId' => 'q-2', 'correct' => true]],
    'items' => [
        'q-1' => ['model' => 'rasch', 'difficulty' => 0.0, 'discrimination' => 1.0, 'guessing' => 0.0],
        'q-2' => ['model' => 'rasch', 'difficulty' => 0.5, 'discrimination' => 1.0, 'guessing' => 0.0],
    ],
];
$eap = $service->estimate($input);
if (($eap['method'] ?? '') !== 'eap' || ($eap['ability'] ?? NAN) <= 0.0
    || !is_finite((float) ($eap['variance'] ?? NAN)) || ($eap['variance'] ?? 0.0) <= 0.0) {
    fwrite(STDERR, "EAP service did not return a finite ability estimate and posterior variance.\n");
    exit(1);
}
$input['method'] = 'map';
if (!is_finite((float) ($service->estimate($input)['ability'] ?? NAN))) {
    fwrite(STDERR, "MAP service dispatch did not return a finite ability estimate.\n");
    exit(1);
}
$input['method'] = 'mle';
if (!is_finite((float) ($service->estimate($input)['ability'] ?? NAN))) {
    fwrite(STDERR, "MLE service dispatch did not return a finite ability estimate.\n");
    exit(1);
}
$input['responses'][1]['itemId'] = 'not-calibrated';
try {
    $service->estimate($input);
    fwrite(STDERR, "Ability service accepted a response without calibrated item parameters.\n");
    exit(1);
} catch (InvalidArgumentException) {
}

fwrite(STDOUT, "Ability estimation service tests passed.\n");
