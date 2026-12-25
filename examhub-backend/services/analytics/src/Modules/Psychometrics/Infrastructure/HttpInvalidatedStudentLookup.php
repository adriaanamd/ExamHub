<?php

declare(strict_types=1);

namespace ExamHub\Analytics\Modules\Psychometrics\Infrastructure;

use ExamHub\Analytics\Modules\Psychometrics\Application\InvalidatedStudentLookup;
use ExamHub\SharedKernel\Config\ServiceConfig;
use ExamHub\SharedKernel\Http\HttpTransport;
use ExamHub\SharedKernel\Support\ApiException;
use Throwable;

final class HttpInvalidatedStudentLookup implements InvalidatedStudentLookup
{
    public function __construct(private ServiceConfig $config, private HttpTransport $transport)
    {
    }

    public function findForExam(array $user, string $examId, string $correlationId): array
    {
        if ($this->config->integrityServiceUrl === '' || trim($this->config->internalServiceToken) === '') {
            throw new ApiException(503, 'Integrity invalidation lookup is not configured.');
        }
        try {
            $response = $this->transport->request(
                'POST',
                $this->config->integrityServiceUrl . '/internal/psychometrics/exams/' . rawurlencode($examId) . '/invalidated-students',
                [
                    'X-Internal-Service-Token' => $this->config->internalServiceToken,
                    'X-Correlation-Id' => $correlationId,
                ],
                ['userId' => (string) ($user['id'] ?? ''), 'role' => (string) ($user['role'] ?? '')],
                $this->config->httpClientConnectTimeoutMs,
                $this->config->httpClientTimeoutMs,
            );
        } catch (Throwable) {
            throw new ApiException(503, 'Integrity invalidation lookup is unavailable.');
        }
        $studentIds = $response['body']['data']['studentIds'] ?? null;
        if ($response['status'] !== 200 || !is_array($studentIds)) {
            throw new ApiException(503, 'Integrity invalidation lookup returned an invalid response.');
        }
        return array_values(array_unique(array_filter(array_map(
            static fn (mixed $studentId): string => is_string($studentId) ? trim($studentId) : '',
            $studentIds,
        ), static fn (string $studentId): bool => $studentId !== '')));
    }
}
