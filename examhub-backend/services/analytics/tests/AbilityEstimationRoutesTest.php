<?php

declare(strict_types=1);

require_once __DIR__ . '/../bootstrap/autoload.php';

use ExamHub\Analytics\Modules\Psychometrics\Application\AbilityEstimationService;
use ExamHub\Analytics\Modules\Psychometrics\Domain\ExpectedAPosterioriAbilityEstimator;
use ExamHub\Analytics\Modules\Psychometrics\Domain\MaximumAPosterioriAbilityEstimator;
use ExamHub\Analytics\Modules\Psychometrics\Domain\MaximumLikelihoodAbilityEstimator;
use ExamHub\Analytics\Modules\Psychometrics\Presentation\AbilityEstimationController;
use ExamHub\Analytics\Modules\Psychometrics\Presentation\AbilityEstimationRoutes;
use ExamHub\SharedKernel\Http\Request;
use ExamHub\SharedKernel\Http\Router;

$router = new Router();
$controller = new AbilityEstimationController(new AbilityEstimationService(
    new MaximumLikelihoodAbilityEstimator(),
    new MaximumAPosterioriAbilityEstimator(),
    new ExpectedAPosterioriAbilityEstimator(),
));
AbilityEstimationRoutes::register($router, $controller);
$input = [
    'method' => 'eap',
    'responses' => [['itemId' => 'q-1', 'correct' => true]],
    'items' => ['q-1' => ['model' => 'rasch', 'difficulty' => 0.0, 'discrimination' => 1.0]],
    'prior' => ['mean' => 0.0, 'standardDeviation' => 1.0],
];
$denied = $router->dispatch(new Request('POST', '/internal/psychometrics/ability-estimate', [], $input), static fn (): ?array => null, static fn (): bool => false);
$allowed = $router->dispatch(
    new Request('POST', '/internal/psychometrics/ability-estimate', ['x-internal-service-token' => 'private-token'], $input),
    static fn (): ?array => null,
    static fn (Request $request): bool => $request->header('x-internal-service-token') === 'private-token',
);
if ($denied['status'] !== 403 || $allowed['status'] !== 200
    || !is_finite((float) ($allowed['data']['ability'] ?? NAN))) {
    fwrite(STDERR, "Internal ability route authorization or response failed.\n");
    exit(1);
}

fwrite(STDOUT, "Ability estimation internal route tests passed.\n");
