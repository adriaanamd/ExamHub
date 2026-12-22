<?php

declare(strict_types=1);

namespace ExamHub\SharedKernel\Http;

use ExamHub\SharedKernel\Security\AesGcmCrypto;
use ExamHub\SharedKernel\Support\ApiException;
use ExamHub\SharedKernel\Support\Helpers;
use JsonException;

final class Request
{
    /**
     * @param array<string, string> $headers
     * @param array<string, mixed> $body
     * @param array<string, string> $query
     */
    public function __construct(
        public string $method,
        public string $path,
        public array $headers,
        public array $body,
        public array $query = [],
    ) {
    }

    public static function fromGlobals(string $basePath = '/api', ?AesGcmCrypto $transportCrypto = null): self
    {
        $method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
        $uri = (string) ($_SERVER['REQUEST_URI'] ?? '/');
        $path = parse_url($uri, PHP_URL_PATH) ?: '/';
        $queryString = parse_url($uri, PHP_URL_QUERY);
        $query = [];
        if (is_string($queryString) && $queryString !== '') {
            parse_str($queryString, $parsedQuery);
            foreach ($parsedQuery as $key => $value) {
                if (is_string($key) && is_scalar($value)) {
                    $query[$key] = (string) $value;
                }
            }
        }

        if ($basePath !== '' && str_starts_with($path, $basePath)) {
            $path = substr($path, strlen($basePath));
        }

        if (str_starts_with($path, '/index.php')) {
            $path = substr($path, strlen('/index.php'));
        }

        if ($path === '') {
            $path = '/';
        }

        $headers = self::readHeaders();
        $rawBody = self::readRawBody();
        $body = [];

        if (trim($rawBody) !== '') {
            if ($transportCrypto !== null) {
                AesGcmPayloadEnvelope::requireHeaderValue($headers[AesGcmPayloadEnvelope::HEADER_NAME_LOWER] ?? null);
                $envelope = self::decodeJsonBody(
                    $rawBody,
                    'Invalid JSON request body.',
                    'JSON request body must decode to an object.',
                );
                $body = AesGcmPayloadEnvelope::decryptRequestBody($envelope, $transportCrypto);
            } else {
                $body = self::decodeJsonBody(
                    $rawBody,
                    'Invalid JSON request body.',
                    'JSON request body must decode to an object.',
                );
            }
        }

        return new self(
            method: $method,
            path: $path,
            headers: $headers,
            body: $body,
            query: $query,
        );
    }

    public function header(string $name): ?string
    {
        $value = $this->headers[strtolower($name)] ?? null;
        return is_string($value) ? $value : null;
    }

    public function bearerToken(): ?string
    {
        $auth = $this->header('authorization');
        if ($auth === null || !str_starts_with($auth, 'Bearer ')) {
            return null;
        }

        $token = trim(substr($auth, 7));
        return $token === '' ? null : $token;
    }

    public function correlationId(): string
    {
        $correlationId = $this->header('x-correlation-id') ?? $this->header('x-request-id');
        if ($correlationId !== null && trim($correlationId) !== '') {
            return substr(trim($correlationId), 0, 128);
        }

        return Helpers::uuidV4();
    }

    private static function readRawBody(): string
    {
        $rawBody = file_get_contents('php://input');
        if (!is_string($rawBody)) {
            $rawBody = '';
        }

        if ($rawBody === '' && PHP_SAPI === 'cli') {
            $stdin = file_get_contents('php://stdin');
            if (is_string($stdin)) {
                return $stdin;
            }
        }

        return $rawBody;
    }

    /**
     * @return array<string, string>
     */
    private static function readHeaders(): array
    {
        $headers = [];
        $rawHeaders = [];

        if (function_exists('getallheaders')) {
            $serverHeaders = getallheaders();
            if (is_array($serverHeaders)) {
                $rawHeaders = $serverHeaders;
            }
        }

        foreach ($_SERVER as $key => $value) {
            if (!str_starts_with($key, 'HTTP_')) {
                continue;
            }

            $headerName = str_replace('_', '-', strtolower(substr($key, 5)));
            $rawHeaders[$headerName] ??= (string) $value;
        }

        foreach (['HTTP_AUTHORIZATION', 'REDIRECT_HTTP_AUTHORIZATION'] as $key) {
            $value = $_SERVER[$key] ?? null;
            if (is_string($value) && trim($value) !== '') {
                $rawHeaders['authorization'] = $value;
                break;
            }
        }

        foreach ($rawHeaders as $key => $value) {
            $headers[strtolower((string) $key)] = (string) $value;
        }

        return $headers;
    }

    /**
     * @return array<string, mixed>
     */
    private static function decodeJsonBody(string $rawBody, string $invalidJsonMessage, string $mustBeObjectMessage): array
    {
        try {
            $decoded = json_decode($rawBody, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw new ApiException(400, $invalidJsonMessage);
        }

        if (!is_array($decoded)) {
            throw new ApiException(400, $mustBeObjectMessage);
        }

        return $decoded;
    }
}
