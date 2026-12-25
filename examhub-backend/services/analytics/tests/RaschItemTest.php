<?php

declare(strict_types=1);

require_once __DIR__ . '/../bootstrap/autoload.php';

use ExamHub\Analytics\Modules\Psychometrics\Domain\RaschItem;

$item = new RaschItem();
if (abs($item->probability(0.0, 0.0) - 0.5) > 1.0e-15
    || abs($item->probability(1.0, 0.0) - 0.7310585786300049) > 1.0e-14
    || $item->discrimination() !== 1.0) {
    fwrite(STDERR, "Rasch probability or fixed discrimination mismatch.\n");
    exit(1);
}
if (!($item->probability(2.0, 1.0) > $item->probability(0.0, 1.0))) {
    fwrite(STDERR, "Rasch probability must increase with ability.\n");
    exit(1);
}
fwrite(STDOUT, "Rasch model tests passed.\n");
