<?php

declare(strict_types=1);

namespace ExamHub\SharedKernel\Http;

use RuntimeException;

interface HttpTransport
{
    /**
     * @param array<string, string> $headers
     * @param array<string, mixed>|null $jsonBody
     * @return array{status: int, body: array<string, mixed>}
     */
    public function request(
        string $method,
        string $url,
        array $headers = [],
        ?array $jsonBody = null,
        int $connectTimeoutMs = 500,
        int $timeoutMs = 2000,
    ): array;
}
