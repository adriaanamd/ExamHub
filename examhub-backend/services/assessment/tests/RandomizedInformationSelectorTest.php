<?php

declare(strict_types=1);

require_once __DIR__ . '/../bootstrap/autoload.php';

use ExamHub\Assessment\Modules\Adaptive\Domain\RandomizedInformationSelector;

$selector = new RandomizedInformationSelector();
$items = [
    ['itemId' => 'easy', 'model' => 'rasch', 'difficulty' => -1.0, 'status' => 'calibrated'],
    ['itemId' => 'middle', 'model' => 'rasch', 'difficulty' => 0.0, 'status' => 'calibrated'],
    ['itemId' => 'hard', 'model' => 'rasch', 'difficulty' => 1.0, 'status' => 'calibrated'],
];
$first = $selector->selectRandomesque($items, 0.0, 2, simulationSeed: 123);
$second = $selector->selectRandomesque($items, 0.0, 2, simulationSeed: 123);
if ($first !== $second || $first['candidateCount'] !== 2) {
    fwrite(STDERR, "Seeded randomesque selection is not reproducible.\n");
    exit(1);
}
$posterior = $selector->selectPosteriorWeighted($items, [
    ['ability' => -1.0, 'weight' => 0.5], ['ability' => 1.0, 'weight' => 0.5],
]);
if (($posterior['itemId'] ?? null) !== 'middle') {
    fwrite(STDERR, "Posterior weighted selection failed deterministic tie-breaking.\n");
    exit(1);
}
fwrite(STDOUT, "Randomesque and posterior-weighted selection tests passed.\n");
