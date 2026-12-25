<?php

declare(strict_types=1);

require_once __DIR__ . '/../bootstrap/autoload.php';

use ExamHub\Analytics\Modules\Psychometrics\Domain\TwoParameterLogisticItem;

$item = new TwoParameterLogisticItem();
if (abs($item->probability(1.0, 0.0, 2.0) - 0.8807970779778823) > 1.0e-14
    || abs($item->probability(1.0, 0.0, 1.0) - 0.7310585786300049) > 1.0e-14) {
    fwrite(STDERR, "2PL reference probability mismatch.\n");
    exit(1);
}
try {
    $item->probability(0.0, 0.0, 0.0);
    fwrite(STDERR, "2PL accepted nonpositive discrimination.\n");
    exit(1);
} catch (InvalidArgumentException) {
}
fwrite(STDOUT, "2PL model tests passed.\n");
