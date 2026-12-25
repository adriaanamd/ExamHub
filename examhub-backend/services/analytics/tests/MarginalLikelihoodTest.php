<?php

declare(strict_types=1);

require_once __DIR__ . '/../bootstrap/autoload.php';

use ExamHub\Analytics\Modules\Psychometrics\Domain\GaussianQuadrature;
use ExamHub\Analytics\Modules\Psychometrics\Domain\MarginalLikelihood;

$quadrature = (new GaussianQuadrature())->normalPrior();
$likelihood = (new MarginalLikelihood())->evaluate(
    patterns: [['i1' => 1], ['i1' => 0], ['i1' => null]],
    items: ['i1' => ['difficulty' => 0.0]],
    quadrature: $quadrature,
);
if (!is_finite($likelihood) || abs($likelihood - log(0.25)) > 0.03) {
    fwrite(STDERR, "Marginal likelihood reference mismatch.\n");
    exit(1);
}
$empty = (new MarginalLikelihood())->evaluate([], ['i1' => ['difficulty' => 0.0]], $quadrature);
if ($empty !== 0.0) {
    fwrite(STDERR, "Empty response matrix should have zero log likelihood.\n");
    exit(1);
}
fwrite(STDOUT, "Marginal likelihood tests passed.\n");
