<?php

declare(strict_types=1);

namespace ExamHub\Contracts\Auth;

use ExamHub\SharedKernel\Config\ServiceConfig;
use ExamHub\SharedKernel\Database\RoutineGateway;
use ExamHub\SharedKernel\Http\HttpTransport;
use ExamHub\SharedKernel\Http\InternalServiceAuth;
use ExamHub\SharedKernel\Security\EncryptedFieldDecoder;
use ExamHub\SharedKernel\Security\JwtService;
use Throwable;

final class HybridTokenSessionVerifier implements TokenSessionVerifier
{
    public function __construct(
        private ServiceConfig $config,
        private JwtService $jwtService,
        private ?HttpTransport $httpTransport = null,
        private ?RoutineGateway $dbGateway = null,
        private ?EncryptedFieldDecoder $decoder = null,
    ) {
    }

    /**
     * @return array<string, mixed>|null
     */
    public function verify(string $token, string $correlationId = ''): ?array
    {
        if (trim($token) === '') {
            return null;
        }

        $jwtPayload = $this->jwtService->verify($token);
        if (!is_array($jwtPayload) || !isset($jwtPayload['sub'])) {
            return null;
        }

        $mode = $this->config->authSessionMode;
        $hasIdentityUrl = $this->config->identityServiceUrl !== '' && $this->httpTransport !== null;

        if ($mode === 'rest' || ($mode === 'auto' && $hasIdentityUrl)) {
            $restUser = $this->verifyViaIdentityService($token, $correlationId, (string) $jwtPayload['sub']);
            if ($restUser !== null) {
                return $restUser;
            }

            // Do not bypass revoked/rejected tokens; only allow DB fallback when explicitly in auto+local-DB mode and transport failed.
            if ($mode === 'rest') {
                return null;
            }
        }

        if ($this->dbGateway !== null && $this->decoder !== null && $mode !== 'rest') {
            return $this->verifyViaDatabase($token, (string) $jwtPayload['sub']);
        }

        return null;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function verifyViaIdentityService(string $token, string $correlationId, string $expectedSubject): ?array
    {
        if ($this->httpTransport === null || $this->config->identityServiceUrl === '') {
            return null;
        }

        try {
            $headers = [];
            if ($this->config->internalServiceToken !== '') {
                $headers[InternalServiceAuth::TOKEN_HEADER] = $this->config->internalServiceToken;
            }
            if ($correlationId !== '') {
                $headers['X-Correlation-Id'] = $correlationId;
            }

            $response = $this->httpTransport->request(
                'POST',
                $this->config->identityServiceUrl . '/internal/auth/introspect',
                $headers,
                ['token' => $token],
                $this->config->httpClientConnectTimeoutMs,
                $this->config->httpClientTimeoutMs,
            );

            if (($response['status'] ?? 0) !== 200) {
                return null;
            }

            $body = $response['body'];
            if (($body['active'] ?? false) !== true || !is_array($body['user'] ?? null)) {
                return null;
            }

            $user = $body['user'];
            return ($user['id'] ?? null) === $expectedSubject ? $user : null;
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * @return array<string, mixed>|null
     */
    private function verifyViaDatabase(string $token, string $expectedSubject): ?array
    {
        if ($this->dbGateway === null || $this->decoder === null) {
            return null;
        }

        $tokenHash = hash('sha256', $token);
        $rows = $this->dbGateway->call('sp_auth_get_user_by_session', [$tokenHash]);
        $row = $rows[0] ?? null;
        if (!is_array($row)) {
            return null;
        }

        $userId = (string) ($row['id'] ?? '');
        if ($userId === '' || $userId !== $expectedSubject) {
            return null;
        }

        return [
            'id' => $userId,
            'name' => (string) ($row['name'] ?? ''),
            'email' => (string) ($row['email'] ?? ''),
            'role' => (string) ($row['role'] ?? 'student'),
            'joinedAt' => (string) ($row['joinedAt'] ?? date('Y-m-d')),
            'department' => $this->decoder->decryptField($row, 'departmentCiphertext', 'departmentIv', 'departmentTag', 'departmentEnc'),
            'phone' => $this->decoder->decryptField($row, 'phoneCiphertext', 'phoneIv', 'phoneTag', 'phoneEnc'),
            'bio' => $this->decoder->decryptField($row, 'bioCiphertext', 'bioIv', 'bioTag', 'bioEnc'),
        ];
    }
}
