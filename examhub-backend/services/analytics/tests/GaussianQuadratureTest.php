<?php

declare(strict_types=1);

require_once __DIR__ . '/../bootstrap/autoload.php';

use ExamHub\Analytics\Modules\Psychometrics\Domain\GaussianQuadrature;

$nodes = (new GaussianQuadrature())->normalPrior();
$sumWeights = array_sum(array_column($nodes, 'weight'));
$mean = array_sum(array_map(static fn (array $node): float => $node['ability'] * $node['weight'], $nodes));
$secondMoment = array_sum(array_map(static fn (array $node): float => $node['ability'] ** 2 * $node['weight'], $nodes));
if (abs($sumWeights - 1.0) > 1.0e-12 || abs($mean) > 1.0e-12 || abs($secondMoment - 1.0) > 1.0e-10) {
    fwrite(STDERR, "Standard-normal quadrature moments mismatch.\n");
    exit(1);
}
$shifted = (new GaussianQuadrature())->normalPrior(2.0, 3.0);
if (abs($shifted[2]['ability'] - 2.0) > 1.0e-12) {
    fwrite(STDERR, "Configurable latent prior mean mismatch.\n");
    exit(1);
}
fwrite(STDOUT, "Gaussian quadrature tests passed.\n");
