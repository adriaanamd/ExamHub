<?php

declare(strict_types=1);

namespace ExamHub\SharedKernel\Http;

use RuntimeException;

final class CurlHttpTransport implements HttpTransport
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
    ): array {
        if (!function_exists('curl_init')) {
            throw new RuntimeException('cURL extension is required for internal HTTP transport.');
        }

        $handle = curl_init($url);
        if ($handle === false) {
            throw new RuntimeException('Unable to initialize HTTP request.');
        }

        $formattedHeaders = ['Accept: application/json'];
        if ($jsonBody !== null) {
            $formattedHeaders[] = 'Content-Type: application/json';
        }
        foreach ($headers as $name => $value) {
            $formattedHeaders[] = $name . ': ' . $value;
        }

        curl_setopt($handle, CURLOPT_CUSTOMREQUEST, strtoupper($method));
        curl_setopt($handle, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($handle, CURLOPT_HTTPHEADER, $formattedHeaders);
        curl_setopt($handle, CURLOPT_CONNECTTIMEOUT_MS, max(50, $connectTimeoutMs));
        curl_setopt($handle, CURLOPT_TIMEOUT_MS, max(100, $timeoutMs));

        if ($jsonBody !== null) {
            $encoded = json_encode($jsonBody, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            if (!is_string($encoded)) {
                throw new RuntimeException('Unable to encode JSON payload.');
            }
            curl_setopt($handle, CURLOPT_POSTFIELDS, $encoded);
        }

        $rawResponse = curl_exec($handle);
        if ($rawResponse === false) {
            $error = curl_error($handle);
            throw new RuntimeException('Internal HTTP request failed: ' . $error);
        }

        $status = (int) curl_getinfo($handle, CURLINFO_HTTP_CODE);

        $decoded = is_string($rawResponse) && trim($rawResponse) !== ''
            ? json_decode($rawResponse, true)
            : [];

        return [
            'status' => $status,
            'body' => is_array($decoded) ? $decoded : [],
        ];
    }
}
