<?php

declare(strict_types=1);

namespace ExamHub\Contracts\Users;

use ExamHub\SharedKernel\Config\ServiceConfig;
use ExamHub\SharedKernel\Database\RoutineGateway;
use ExamHub\SharedKernel\Http\HttpTransport;
use ExamHub\SharedKernel\Http\InternalServiceAuth;
use ExamHub\SharedKernel\Support\ApiException;
use Throwable;

final class HybridStudentDirectoryClient implements StudentDirectoryPort
{
    public function __construct(
        private ServiceConfig $config,
        private ?HttpTransport $httpTransport = null,
        private ?RoutineGateway $fallbackGateway = null,
    ) {
    }

    /**
     * @return array{id: string, name: string, email: string, role: string}|null
     */
    public function findUserById(string $userId, string $correlationId = ''): ?array
    {
        $trimmedId = trim($userId);
        if ($trimmedId === '') {
            return null;
        }

        if ($this->config->identityServiceUrl !== '' && $this->httpTransport !== null) {
            try {
                $headers = [];
                if ($this->config->internalServiceToken !== '') {
                    $headers[InternalServiceAuth::TOKEN_HEADER] = $this->config->internalServiceToken;
                }
                if ($correlationId !== '') {
                    $headers['X-Correlation-Id'] = $correlationId;
                }

                $response = $this->httpTransport->request(
                    'GET',
                    $this->config->identityServiceUrl . '/internal/users/' . rawurlencode($trimmedId),
                    $headers,
                    null,
                    $this->config->httpClientConnectTimeoutMs,
                    $this->config->httpClientTimeoutMs,
                );

                $status = (int) ($response['status'] ?? 0);
                if ($status === 404) {
                    return null;
                }

                if ($status === 200 && is_array($response['body']['user'] ?? null)) {
                    $user = $response['body']['user'];
                    return [
                        'id' => (string) ($user['id'] ?? ''),
                        'name' => (string) ($user['name'] ?? ''),
                        'email' => (string) ($user['email'] ?? ''),
                        'role' => (string) ($user['role'] ?? ''),
                    ];
                }
            } catch (Throwable $throwable) {
                if ($this->fallbackGateway === null) {
                    throw new ApiException(503, 'Identity service is unavailable.');
                }
            }
        }

        if ($this->fallbackGateway !== null) {
            $row = $this->fallbackGateway->call('sp_auth_get_user_by_id', [$trimmedId])[0] ?? null;
            if (!is_array($row)) {
                return null;
            }

            return [
                'id' => (string) ($row['id'] ?? ''),
                'name' => (string) ($row['name'] ?? ''),
                'email' => (string) ($row['email'] ?? ''),
                'role' => (string) ($row['role'] ?? ''),
            ];
        }

        return null;
    }
}
