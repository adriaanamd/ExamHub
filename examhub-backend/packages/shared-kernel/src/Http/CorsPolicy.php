<?php

declare(strict_types=1);

namespace ExamHub\SharedKernel\Http;

use ExamHub\SharedKernel\Config\ServiceConfig;

final class CorsPolicy
{
    public static function apply(ServiceConfig $config): bool
    {
        header('Access-Control-Allow-Headers: Content-Type, Authorization, X-Correlation-Id, X-Request-Id');
        header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS');
        header('Access-Control-Max-Age: 86400');

        $origin = trim((string) ($_SERVER['HTTP_ORIGIN'] ?? ''));
        $allowedOrigin = self::resolveAllowedOrigin($config, $origin === '' ? null : $origin);

        if ($allowedOrigin === null) {
            return $origin === '';
        }

        header('Access-Control-Allow-Origin: ' . $allowedOrigin);
        if ($allowedOrigin !== '*') {
            header('Vary: Origin');
        }

        return true;
    }

    public static function resolveAllowedOrigin(ServiceConfig $config, ?string $origin): ?string
    {
        if ($config->allowCorsAll) {
            return '*';
        }

        $normalizedOrigin = trim((string) $origin);
        if ($normalizedOrigin === '') {
            return null;
        }

        if (in_array($normalizedOrigin, $config->corsAllowedOrigins, true)) {
            return $normalizedOrigin;
        }

        return null;
    }
}
