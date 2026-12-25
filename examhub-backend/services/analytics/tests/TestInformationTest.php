<?php

declare(strict_types=1);

require_once __DIR__ . '/../bootstrap/autoload.php';

use ExamHub\Analytics\Modules\Psychometrics\Domain\TestInformation;

$service = new TestInformation();
$curve = $service->curve([['difficulty' => 0.0]], [-20.0, 0.0, 20.0]);
if ($curve[0]['status'] !== 'zero_or_near_zero_information' || $curve[0]['standardError'] !== null
    || abs($curve[1]['information'] - 0.25) > 1.0e-14
    || abs($curve[1]['standardError'] - 2.0) > 1.0e-14) {
    fwrite(STDERR, "Test information or conditional SE mismatch.\n");
    exit(1);
}
$transformed = $service->transform(0.5, 0.2, 10.0, 50.0);
if (abs($transformed['score'] - 55.0) > 1.0e-14 || abs($transformed['standardError'] - 2.0) > 1.0e-14) {
    fwrite(STDERR, "Scale transform uncertainty mismatch.\n");
    exit(1);
}
fwrite(STDOUT, "Test information and scale transformation tests passed.\n");
