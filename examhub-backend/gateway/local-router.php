<?php

declare(strict_types=1);

/**
 * Lightweight local PHP API gateway / multi-service router for XAMPP or local CLI testing
 * without requiring Nginx or Docker to be installed on the host.
 *
 * Usage:
 *   IDENTITY_SERVICE_URL=http://127.0.0.1:8001 ... php -S 127.0.0.1:8081 router.php
 */

$method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
$uri = (string) ($_SERVER['REQUEST_URI'] ?? '/');
$path = parse_url($uri, PHP_URL_PATH) ?: '/';
$query = parse_url($uri, PHP_URL_QUERY);
$querySuffix = is_string($query) && $query !== '' ? '?' . $query : '';

header('Content-Type: application/json; charset=utf-8');

if (preg_match('#^(/api)?/internal(/|$)#', $path) === 1) {
    http_response_code(403);
    echo json_encode(['error' => 'Forbidden internal endpoint.']);
    exit;
}

if ($path === '/health' || $path === '/api/health') {
    http_response_code(200);
    echo json_encode(['status' => 'ok', 'service' => 'ExamHub API Gateway']);
    exit;
}

$upstreams = [
    'identity' => rtrim((string) (getenv('IDENTITY_SERVICE_URL') ?: 'http://127.0.0.1:8001'), '/'),
    'assessment' => rtrim((string) (getenv('ASSESSMENT_SERVICE_URL') ?: 'http://127.0.0.1:8002'), '/'),
    'analytics' => rtrim((string) (getenv('ANALYTICS_SERVICE_URL') ?: 'http://127.0.0.1:8003'), '/'),
    'integrity' => rtrim((string) (getenv('INTEGRITY_SERVICE_URL') ?: 'http://127.0.0.1:8004'), '/'),
];

$targetService = null;
if ($path === '/api/data/reseed' && $method === 'POST') {
    $targetService = 'identity';
} elseif ($path === '/api/admin/logs' || $path === '/api/admin/violations') {
    $targetService = 'integrity';
} elseif ($path === '/api/admin/exams' || $path === '/api/admin/results') {
    $targetService = 'analytics';
} elseif (str_starts_with($path, '/api/auth') || str_starts_with($path, '/api/users')) {
    $targetService = 'identity';
} elseif (str_starts_with($path, '/api/reports') || str_starts_with($path, '/api/data') || str_starts_with($path, '/api/docs')) {
    $targetService = 'analytics';
} elseif (str_starts_with($path, '/api/classes') || str_starts_with($path, '/api/results')) {
    $targetService = 'assessment';
} elseif (preg_match('#^/api/exams/[^/]+/(violations|violation-cases)(/|$)#', $path) === 1) {
    $targetService = 'integrity';
} elseif (str_starts_with($path, '/api/exams')) {
    $targetService = 'assessment';
}

if ($targetService === null) {
    http_response_code(404);
    echo json_encode(['error' => 'Not found']);
    exit;
}

$targetUrl = $upstreams[$targetService] . $path . $querySuffix;
$ch = curl_init($targetUrl);
$headers = [];
foreach ($_SERVER as $key => $value) {
    if (str_starts_with($key, 'HTTP_') && $key !== 'HTTP_HOST') {
        $name = str_replace(' ', '-', ucwords(strtolower(str_replace('_', ' ', substr($key, 5)))));
        $headers[] = $name . ': ' . $value;
    }
}
if (isset($_SERVER['CONTENT_TYPE'])) {
    $headers[] = 'Content-Type: ' . $_SERVER['CONTENT_TYPE'];
}
if (empty($_SERVER['HTTP_X_CORRELATION_ID'])) {
    $headers[] = 'X-Correlation-Id: ' . bin2hex(random_bytes(8));
}

$rawBody = file_get_contents('php://input');
curl_setopt($ch, CURLOPT_CUSTOMREQUEST, $method);
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_HEADER, true);
curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 5);
curl_setopt($ch, CURLOPT_TIMEOUT, 30);
if (is_string($rawBody) && $rawBody !== '') {
    curl_setopt($ch, CURLOPT_POSTFIELDS, $rawBody);
}

$raw = curl_exec($ch);
if ($raw === false) {
    http_response_code(502);
    echo json_encode(['error' => 'Upstream service unavailable.', 'service' => $targetService]);
    exit;
}

$headerSize = (int) curl_getinfo($ch, CURLINFO_HEADER_SIZE);
$statusCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
$respHeaders = substr($raw, 0, $headerSize);
$respBody = substr($raw, $headerSize);

foreach (explode("\r\n", $respHeaders) as $line) {
    if ($line === '' || str_starts_with($line, 'HTTP/') || stripos($line, 'Transfer-Encoding:') === 0) {
        continue;
    }
    header($line, false);
}

http_response_code($statusCode);
echo $respBody;
