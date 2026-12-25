<?php

declare(strict_types=1);

namespace ExamHub\Analytics\Modules\Psychometrics\Infrastructure;

use ExamHub\Analytics\Modules\Psychometrics\Application\AdaptiveResultsSnapshotLookup;
use ExamHub\SharedKernel\Config\ServiceConfig;
use ExamHub\SharedKernel\Http\HttpTransport;
use ExamHub\SharedKernel\Support\ApiException;
use Throwable;

final class HttpAdaptiveResultsSnapshotLookup implements AdaptiveResultsSnapshotLookup
{
    public function __construct(private ServiceConfig $config, private HttpTransport $transport)
    {
    }

    public function getForOwner(array $user, string $examId, string $correlationId): array
    {
        if ($this->config->assessmentServiceUrl === '' || trim($this->config->internalServiceToken) === '') {
            throw new ApiException(503, 'Assessment result lookup is not configured.');
        }
        try {
            $response = $this->transport->request(
                'POST',
                $this->config->assessmentServiceUrl . '/internal/psychometrics/exams/' . rawurlencode($examId) . '/adaptive-results',
                [
                    'X-Internal-Service-Token' => $this->config->internalServiceToken,
                    'X-Correlation-Id' => $correlationId,
                ],
                ['userId' => (string) ($user['id'] ?? ''), 'role' => (string) ($user['role'] ?? '')],
                $this->config->httpClientConnectTimeoutMs,
                $this->config->httpClientTimeoutMs,
            );
        } catch (Throwable) {
            throw new ApiException(503, 'Assessment result lookup is unavailable.');
        }
        $snapshot = $response['body']['data'] ?? null;
        if ($response['status'] === 404) {
            throw new ApiException(404, 'Adaptive examination results were not found for this owner.');
        }
        if ($response['status'] !== 200 || !is_array($snapshot)
            || !is_array($snapshot['exam'] ?? null) || !is_array($snapshot['sessions'] ?? null)) {
            throw new ApiException(503, 'Assessment result lookup returned an invalid response.');
        }
        return $snapshot;
    }
}
