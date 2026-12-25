<?php

declare(strict_types=1);

require_once __DIR__ . '/../bootstrap/autoload.php';

use ExamHub\Assessment\Modules\Adaptive\Domain\ItemExposurePolicy;

$policy = new ItemExposurePolicy();
if (!$policy->canReserve(12, 2, 15) || $policy->canReserve(12, 3, 15)) {
    fwrite(STDERR, "Exposure reservations did not enforce the hard administration cap.\n");
    exit(1);
}
if (abs($policy->exposureRate(20, 5) - 0.25) > 1.0e-12) {
    fwrite(STDERR, "Exposure rate was not based on eligible sessions.\n");
    exit(1);
}
$lowerExposure = $policy->penalizedInformation(1.0, 0.1, 2.0);
$higherExposure = $policy->penalizedInformation(1.0, 0.8, 2.0);
if (!($lowerExposure > $higherExposure) || !is_finite($higherExposure)) {
    fwrite(STDERR, "Exposure-aware ranking did not reduce the score of frequently exposed items.\n");
    exit(1);
}
try {
    $policy->canReserve(0, 0, 0);
    fwrite(STDERR, "Invalid exposure cap was accepted.\n");
    exit(1);
} catch (InvalidArgumentException) {
}

fwrite(STDOUT, "Item exposure policy tests passed.\n");
