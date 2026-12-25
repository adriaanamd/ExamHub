<?php

declare(strict_types=1);

namespace ExamHub\Analytics\Modules\Psychometrics\Application;

use ExamHub\Analytics\Modules\Psychometrics\Domain\ExpectedAPosterioriAbilityEstimator;
use ExamHub\Analytics\Modules\Psychometrics\Domain\MaximumAPosterioriAbilityEstimator;
use ExamHub\Analytics\Modules\Psychometrics\Domain\MaximumLikelihoodAbilityEstimator;

final class AbilityEstimationService
{
    public function __construct(
        private MaximumLikelihoodAbilityEstimator $mle,
        private MaximumAPosterioriAbilityEstimator $map,
        private ExpectedAPosterioriAbilityEstimator $eap,
    ) {
    }

    /** @param array<string, mixed> $input @return array<string, mixed> */
    public function estimate(array $input): array
    {
        $method = strtolower(trim((string) ($input['method'] ?? 'eap')));
        $history = $input['responses'] ?? null;
        $rawItems = $input['items'] ?? null;
        $prior = is_array($input['prior'] ?? null) ? $input['prior'] : [];
        $priorMean = (float) ($prior['mean'] ?? 0.0);
        $priorStandardDeviation = (float) ($prior['standardDeviation'] ?? 1.0);
        if (!in_array($method, ['mle', 'map', 'eap'], true) || !is_array($history) || $history === []
            || !is_array($rawItems) || count($history) > 500 || count($rawItems) > 1000
            || !is_finite($priorMean) || !is_finite($priorStandardDeviation) || $priorStandardDeviation <= 0.0) {
            throw new \InvalidArgumentException('Ability estimation input is invalid or exceeds resource limits.');
        }
        $items = [];
        foreach ($rawItems as $key => $rawItem) {
            if (!is_array($rawItem)) {
                throw new \InvalidArgumentException('Ability item parameters must be objects.');
            }
            $itemId = trim((string) ($rawItem['itemId'] ?? (is_string($key) ? $key : '')));
            if ($itemId === '') {
                throw new \InvalidArgumentException('Ability item identifier is missing.');
            }
            $items[$itemId] = $rawItem;
        }
        $responses = [];
        $models = [];
        foreach ($history as $response) {
            if (!is_array($response)) {
                throw new \InvalidArgumentException('Ability response history must contain objects.');
            }
            $itemId = trim((string) ($response['itemId'] ?? ''));
            $item = $items[$itemId] ?? null;
            if ($itemId === '' || !is_array($item) || !is_bool($response['correct'] ?? null)) {
                throw new \InvalidArgumentException('Ability response does not match a calibrated item.');
            }
            $model = strtolower((string) ($item['model'] ?? ''));
            if (!in_array($model, ['rasch', '2pl', '3pl'], true)) {
                throw new \InvalidArgumentException('Ability item model is unsupported.');
            }
            $models[$model] = true;
            $responses[] = [
                'response' => $response['correct'] ? 1 : 0,
                'difficulty' => (float) ($item['difficulty'] ?? NAN),
                'discrimination' => (float) ($item['discrimination'] ?? NAN),
                'guessing' => (float) ($item['guessing'] ?? 0.0),
            ];
        }
        if (count($models) !== 1) {
            throw new \InvalidArgumentException('Ability responses must use a single calibrated model.');
        }
        $model = (string) array_key_first($models);
        if ($method === 'eap') {
            $result = $this->eap->estimate($responses, $model, $priorMean, $priorStandardDeviation);
            return [
                'method' => $method,
                'model' => $model,
                'ability' => $result['ability'],
                'variance' => $result['posteriorVariance'],
                'standardDeviation' => $result['posteriorStandardDeviation'],
                'interval95' => $result['interval95'],
                'status' => 'estimated',
            ];
        }
        if ($method === 'map') {
            $result = $this->map->estimate($responses, $model, $priorMean, $priorStandardDeviation);
            return [
                'method' => $method,
                'model' => $model,
                'ability' => $result['ability'],
                'variance' => $result['posteriorStandardDeviation'] ** 2,
                'standardDeviation' => $result['posteriorStandardDeviation'],
                'status' => $result['status'],
            ];
        }
        $result = $this->mle->estimate($responses, $model);
        if ($result['standardError'] === null) {
            throw new \RuntimeException('MLE did not produce finite information for this response pattern.');
        }
        return [
            'method' => $method,
            'model' => $model,
            'ability' => $result['ability'],
            'variance' => $result['standardError'] ** 2,
            'standardDeviation' => $result['standardError'],
            'status' => $result['status'],
        ];
    }
}
