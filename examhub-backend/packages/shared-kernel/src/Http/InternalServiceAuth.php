<?php

declare(strict_types=1);

namespace ExamHub\SharedKernel\Http;

use ExamHub\SharedKernel\Config\ServiceConfig;

final class InternalServiceAuth
{
    public const TOKEN_HEADER = 'X-Internal-Service-Token';
    public const TOKEN_HEADER_LOWER = 'x-internal-service-token';

    public static function verifyRequest(Request $request, ServiceConfig $config): bool
    {
        $expected = trim($config->internalServiceToken);
        if ($expected === '') {
            return false;
        }

        $provided = trim((string) ($request->header(self::TOKEN_HEADER_LOWER) ?? ''));
        if ($provided === '') {
            return false;
        }

        return hash_equals($expected, $provided);
    }
}
