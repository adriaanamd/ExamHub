<?php

declare(strict_types=1);

require_once __DIR__ . '/../bootstrap/autoload.php';

use ExamHub\Assessment\Modules\Adaptive\Domain\MaximumInformationSelector;

$selector = new MaximumInformationSelector();
$items = [
    ['itemId' => 'q-b', 'model' => 'rasch', 'difficulty' => 0.0, 'status' => 'calibrated'],
    ['itemId' => 'q-a', 'model' => 'rasch', 'difficulty' => 0.0, 'status' => 'calibrated'],
    ['itemId' => 'q-provisional', 'model' => 'rasch', 'difficulty' => 0.0, 'status' => 'provisional'],
];
$selected = $selector->select($items, 0.0);
if (($selected['itemId'] ?? null) !== 'q-a' || abs($selected['information'] - 0.25) > 1.0e-14) {
    fwrite(STDERR, "Maximum information selection or deterministic tie mismatch.\n");
    exit(1);
}
$next = $selector->select($items, 0.0, ['q-a']);
if (($next['itemId'] ?? null) !== 'q-b') {
    fwrite(STDERR, "Administered item was selected again.\n");
    exit(1);
}
if ($selector->select($items, 0.0, ['q-a', 'q-b']) !== null) {
    fwrite(STDERR, "Uncalibrated items were eligible for production selection.\n");
    exit(1);
}
fwrite(STDOUT, "Maximum information selection tests passed.\n");
