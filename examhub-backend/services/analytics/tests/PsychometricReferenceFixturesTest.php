<?php

declare(strict_types=1);

require_once __DIR__ . '/../bootstrap/autoload.php';

use ExamHub\Analytics\Modules\Psychometrics\Domain\ClassicalItemStatistics;
use ExamHub\Analytics\Modules\Psychometrics\Domain\LogisticPrimitives;
use ExamHub\Analytics\Modules\Psychometrics\Domain\RaschItem;

$fixture = json_decode(
    file_get_contents(__DIR__ . '/fixtures/psychometric-numerical-reference.json'),
    true,
    flags: JSON_THROW_ON_ERROR,
);
$tolerance = (float) $fixture['tolerance'];
foreach ($fixture['logistic'] as $row) {
    if (abs(LogisticPrimitives::sigmoid((float) $row['x']) - (float) $row['probability']) > $tolerance) {
        throw new RuntimeException('Logistic independent fixture mismatch.');
    }
}
$rasch = $fixture['rasch'];
if (abs((new RaschItem())->probability((float) $rasch['theta'], (float) $rasch['b']) - (float) $rasch['probability']) > $tolerance) {
    throw new RuntimeException('Rasch independent fixture mismatch.');
}
$ctt = (new ClassicalItemStatistics())->calculate($fixture['ctt']['responses']);
if (abs((float) $ctt['difficulty'] - (float) $fixture['ctt']['difficulty']) > $tolerance
    || $ctt['groupSize'] !== $fixture['ctt']['groupSize']
    || abs((float) $ctt['discrimination'] - (float) $fixture['ctt']['discrimination']) > $tolerance) {
    throw new RuntimeException('CTT independent fixture mismatch.');
}
fwrite(STDOUT, "Independent psychometric numerical fixtures passed.\n");
