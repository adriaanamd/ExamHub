<?php

declare(strict_types=1);

namespace ExamHub\Assessment\Modules\Adaptive\Infrastructure;

use ExamHub\Assessment\Modules\Adaptive\Application\AbilityEstimatorPort;
use ExamHub\SharedKernel\Config\ServiceConfig;
use ExamHub\SharedKernel\Http\HttpTransport;
use ExamHub\SharedKernel\Support\ApiException;
use Throwable;

final class HttpAbilityEstimator implements AbilityEstimatorPort
{
    public function __construct(private ServiceConfig $config, private HttpTransport $transport)
    {
    }

    public function estimate(array $responses, array $items, string $method, array $prior): array
    {
        if ($this->config->analyticsServiceUrl === '' || trim($this->config->internalServiceToken) === '') {
            throw new ApiException(503, 'Adaptive ability estimation is not configured.');
        }
        $requestResponses = [];
        $requiredItems = [];
        foreach ($responses as $response) {
            if (!is_array($response)) {
                throw new ApiException(422, 'Adaptive response history is invalid.');
            }
            $itemId = trim((string) ($response['itemId'] ?? ''));
            $item = $items[$itemId] ?? null;
            if ($itemId === '' || !is_array($item) || !is_bool($response['correct'] ?? null)) {
                throw new ApiException(422, 'Adaptive response does not match its calibration snapshot.');
            }
            $requestResponses[] = ['itemId' => $itemId, 'correct' => $response['correct']];
            $requiredItems[$itemId] = [
                'itemId' => $itemId,
                'model' => (string) ($item['model'] ?? ''),
                'difficulty' => (float) ($item['difficulty'] ?? NAN),
                'discrimination' => (float) ($item['discrimination'] ?? NAN),
                'guessing' => (float) ($item['guessing'] ?? 0.0),
            ];
        }
        try {
            $response = $this->transport->request(
                'POST',
                $this->config->analyticsServiceUrl . '/internal/psychometrics/ability-estimate',
                ['X-Internal-Service-Token' => $this->config->internalServiceToken],
                [
                    'method' => $method,
                    'responses' => $requestResponses,
                    'items' => $requiredItems,
                    'prior' => [
                        'mean' => (float) ($prior['mean'] ?? 0.0),
                        'standardDeviation' => (float) ($prior['standardDeviation'] ?? 1.0),
                    ],
                ],
                $this->config->httpClientConnectTimeoutMs,
                $this->config->httpClientTimeoutMs,
            );
        } catch (Throwable) {
            throw new ApiException(503, 'Analytics ability estimation is unavailable.');
        }
        $estimate = $response['body']['data'] ?? null;
        $ability = is_array($estimate) ? (float) ($estimate['ability'] ?? NAN) : NAN;
        $variance = is_array($estimate) ? (float) ($estimate['variance'] ?? NAN) : NAN;
        if ($response['status'] !== 200 || !is_finite($ability) || !is_finite($variance) || $variance < 0.0) {
            throw new ApiException(503, 'Analytics returned an invalid adaptive ability estimate.');
        }
        return ['ability' => $ability, 'variance' => $variance];
    }
}
