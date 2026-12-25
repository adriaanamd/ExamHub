<?php

declare(strict_types=1);

require_once __DIR__ . '/../bootstrap/autoload.php';

use ExamHub\Analytics\Modules\Psychometrics\Domain\IrtModelComparison;

$result = (new IrtModelComparison())->compare([
    ['model' => 'rasch', 'logLikelihood' => -120.0, 'parameterCount' => 20, 'sampleSize' => 100],
    ['model' => '2pl', 'logLikelihood' => -90.0, 'parameterCount' => 40, 'sampleSize' => 100],
]);
if ($result['models'][0]['model'] !== '2pl'
    || abs($result['models'][0]['aic'] - 260.0) > 1.0e-12
    || abs($result['models'][1]['deltaAic'] - 20.0) > 1.0e-12) {
    fwrite(STDERR, "IRT model comparison reference mismatch.\n");
    exit(1);
}
$incomparable = (new IrtModelComparison())->compare([
    ['model' => 'rasch', 'logLikelihood' => -8.0, 'parameterCount' => 3, 'sampleSize' => 50],
    ['model' => '2pl', 'logLikelihood' => -5.0, 'parameterCount' => 6, 'sampleSize' => 60],
]);
if ($incomparable['warning'] === null) {
    fwrite(STDERR, "Different sample sizes must be flagged.\n");
    exit(1);
}
fwrite(STDOUT, "IRT model comparison tests passed.\n");
