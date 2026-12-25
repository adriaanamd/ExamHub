<?php

declare(strict_types=1);

require_once __DIR__ . '/../bootstrap/autoload.php';

use ExamHub\Analytics\Modules\Psychometrics\Domain\ItemInformation;

$information = new ItemInformation();
$twoPl = $information->fisherInformation(['difficulty' => 0.0, 'discrimination' => 2.0], 0.0, '2pl');
if (abs($twoPl - 1.0) > 1.0e-14) {
    fwrite(STDERR, "2PL item information must equal a^2/4 at b.\n");
    exit(1);
}
$item = ['difficulty' => 0.2, 'discrimination' => 1.4, 'guessing' => 0.2];
$theta = 0.7;
$p = $information->probability($item, $theta, '3pl');
$d = $information->derivative($item, $theta, '3pl');
$expected = $d ** 2 / ($p * (1.0 - $p));
if (abs($information->fisherInformation($item, $theta, '3pl') - $expected) > 1.0e-14) {
    fwrite(STDERR, "3PL general Fisher information mismatch.\n");
    exit(1);
}
fwrite(STDOUT, "IRT item information tests passed.\n");
