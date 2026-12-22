<?php

declare(strict_types=1);

use ExamHub\Integrity\Infrastructure\IntegrityApplicationFactory;
use ExamHub\SharedKernel\Config\Env;
use ExamHub\SharedKernel\Config\ServiceConfig;
use ExamHub\SharedKernel\Http\Request;
use ExamHub\SharedKernel\Http\ServiceHttpKernel;

require_once __DIR__ . '/../bootstrap/autoload.php';

$env = new Env(__DIR__ . '/../.env');
$config = ServiceConfig::fromEnv($env, 'integrity-service');
$app = IntegrityApplicationFactory::create($config);

$requestLogService = $app['requestLogService'];
$auditLogService = $app['auditLogService'];
$tokenVerifier = $app['tokenVerifier'];

ServiceHttpKernel::handle(
    config: $config,
    router: $app['router'],
    authResolver: static fn (Request $incoming): ?array => $tokenVerifier->verify(
        (string) ($incoming->bearerToken() ?? ''),
        $incoming->correlationId(),
    ),
    telemetryCallback: static function (string $requestId, Request $incoming, array $result, int $durationMs) use ($requestLogService, $auditLogService): void {
        $meta = is_array($result['meta'] ?? null) ? $result['meta'] : [];
        $authUser = is_array($meta['authUser'] ?? null) ? $meta['authUser'] : null;
        $pathParams = [];
        foreach ((is_array($meta['params'] ?? null) ? $meta['params'] : []) as $k => $v) {
            if (is_string($k)) {
                $pathParams[$k] = is_string($v) ? $v : '';
            }
        }
        $statusCode = (int) ($result['status'] ?? 500);
        $errorSummary = null;
        if ($statusCode >= 400 && is_array($result['data'] ?? null) && is_string($result['data']['error'] ?? null)) {
            $errorSummary = substr(trim((string) $result['data']['error']), 0, 255);
        }
        $forwardedFor = trim((string) ($_SERVER['HTTP_X_FORWARDED_FOR'] ?? ''));
        $ip = $forwardedFor !== '' ? trim((string) explode(',', $forwardedFor)[0]) : trim((string) ($_SERVER['REMOTE_ADDR'] ?? ''));
        $userId = is_array($authUser) && isset($authUser['id']) ? (string) $authUser['id'] : null;
        $role = is_array($authUser) && isset($authUser['role']) ? (string) $authUser['role'] : null;

        $requestLogService->write(
            $requestId,
            $incoming->method,
            $incoming->path,
            $statusCode,
            $durationMs,
            $userId,
            $role,
            $ip === '' ? null : $ip,
            $incoming->header('user-agent'),
            $errorSummary,
        );
        $auditLogService->writeHttpEvent(
            $requestId,
            $incoming->method,
            $incoming->path,
            is_string($meta['pattern'] ?? null) ? $meta['pattern'] : null,
            $pathParams,
            $statusCode,
            $durationMs,
            $userId,
            $role,
        );
    },
);
