<?php

declare(strict_types=1);

require_once __DIR__ . '/../bootstrap/autoload.php';

use ExamHub\Analytics\Modules\Psychometrics\Domain\ThreeParameterLogisticItem;

$item = new ThreeParameterLogisticItem();
if (abs($item->probability(0.0, 0.0, 1.0, 0.2) - 0.6) > 1.0e-14
    || abs($item->probability(100.0, 0.0, 1.0, 0.2) - 1.0) > 1.0e-14
    || abs($item->probability(-100.0, 0.0, 1.0, 0.2) - 0.2) > 1.0e-14) {
    fwrite(STDERR, "3PL probability limits mismatch.\n");
    exit(1);
}
try {
    $item->probability(0.0, 0.0, 1.0, 0.9);
    fwrite(STDERR, "3PL accepted impossible guessing parameter.\n");
    exit(1);
} catch (InvalidArgumentException) {
}
fwrite(STDOUT, "3PL model tests passed.\n");
