<?php

declare(strict_types=1);

namespace ExamHub\SharedKernel\Config;

final class ServiceConfig
{
    /**
     * @param array<int, string> $corsAllowedOrigins
     */
    public function __construct(
        public string $serviceName,
        public string $dbHost,
        public int $dbPort,
        public string $dbName,
        public string $dbUser,
        public string $dbPass,
        public string $logDbHost,
        public int $logDbPort,
        public string $logDbName,
        public string $logDbUser,
        public string $logDbPass,
        public int $logRetentionDays,
        public string $jwtSecret,
        public string $encryptionKey,
        public int $tokenTtlSeconds,
        public bool $allowCorsAll,
        public array $corsAllowedOrigins,
        public string $seedAdminName,
        public string $seedAdminEmail,
        public string $seedAdminPassword,
        public ?string $seedAdminDepartment,
        public string $seedTeacherName,
        public string $seedTeacherEmail,
        public string $seedTeacherPassword,
        public ?string $seedTeacherDepartment,
        public string $seedStudentName,
        public string $seedStudentEmail,
        public string $seedStudentPassword,
        public ?string $seedStudentDepartment,
        public int $sessionIdleTtlSeconds = 1200,
        public string $dbSslMode = '',
        public ?string $dbSslCa = null,
        public string $logDbSslMode = '',
        public ?string $logDbSslCa = null,
        public string $identityServiceUrl = '',
        public string $assessmentServiceUrl = '',
        public string $analyticsServiceUrl = '',
        public string $integrityServiceUrl = '',
        public string $internalServiceToken = '',
        public string $authSessionMode = 'auto',
        public int $httpClientConnectTimeoutMs = 500,
        public int $httpClientTimeoutMs = 2000,
        public int $telemetryTimeoutMs = 400,
    ) {
    }

    public static function fromEnv(Env $env, string $defaultServiceName = 'examhub-service'): self
    {
        $dbHost = $env->require('DB_HOST');
        $dbPort = $env->getInt('DB_PORT', 3306);
        $dbName = $env->require('DB_NAME');
        $dbUser = $env->require('DB_USER');
        $dbPass = $env->get('DB_PASS', '');
        $dbSslMode = $env->get('DB_SSL_MODE', '');
        $dbSslCa = self::nullableEnv($env->get('DB_SSL_CA', ''));

        return new self(
            serviceName: $env->get('SERVICE_NAME', $defaultServiceName),
            dbHost: $dbHost,
            dbPort: $dbPort,
            dbName: $dbName,
            dbUser: $dbUser,
            dbPass: $dbPass,
            logDbHost: $env->get('LOG_DB_HOST', $dbHost),
            logDbPort: $env->getInt('LOG_DB_PORT', $dbPort),
            logDbName: $env->get('LOG_DB_NAME', $dbName . '_logs'),
            logDbUser: $env->get('LOG_DB_USER', $dbUser),
            logDbPass: $env->get('LOG_DB_PASS', $dbPass),
            logRetentionDays: $env->getInt('LOG_RETENTION_DAYS', 90),
            jwtSecret: $env->require('APP_JWT_SECRET'),
            encryptionKey: $env->require('APP_ENCRYPTION_KEY'),
            tokenTtlSeconds: $env->getInt('AUTH_TOKEN_TTL_SECONDS', 28800),
            allowCorsAll: $env->getBool('CORS_ALLOW_ALL', true),
            corsAllowedOrigins: self::csvEnv($env->get('CORS_ALLOWED_ORIGINS', '')),
            seedAdminName: $env->get('SEED_ADMIN_NAME', 'System Administrator'),
            seedAdminEmail: $env->get('SEED_ADMIN_EMAIL', ''),
            seedAdminPassword: $env->get('SEED_ADMIN_PASSWORD', ''),
            seedAdminDepartment: self::nullableEnv($env->get('SEED_ADMIN_DEPARTMENT', '')),
            seedTeacherName: $env->get('SEED_TEACHER_NAME', 'Seed Teacher'),
            seedTeacherEmail: $env->get('SEED_TEACHER_EMAIL', ''),
            seedTeacherPassword: $env->get('SEED_TEACHER_PASSWORD', ''),
            seedTeacherDepartment: self::nullableEnv($env->get('SEED_TEACHER_DEPARTMENT', '')),
            seedStudentName: $env->get('SEED_STUDENT_NAME', 'Seed Student'),
            seedStudentEmail: $env->get('SEED_STUDENT_EMAIL', ''),
            seedStudentPassword: $env->get('SEED_STUDENT_PASSWORD', ''),
            seedStudentDepartment: self::nullableEnv($env->get('SEED_STUDENT_DEPARTMENT', '')),
            sessionIdleTtlSeconds: max(1, $env->getInt('AUTH_SESSION_IDLE_TTL_SECONDS', 1200)),
            dbSslMode: $dbSslMode,
            dbSslCa: $dbSslCa,
            logDbSslMode: $env->get('LOG_DB_SSL_MODE', $dbSslMode),
            logDbSslCa: self::nullableEnv($env->get('LOG_DB_SSL_CA', $dbSslCa ?? '')),
            identityServiceUrl: rtrim($env->get('IDENTITY_SERVICE_URL', ''), '/'),
            assessmentServiceUrl: rtrim($env->get('ASSESSMENT_SERVICE_URL', ''), '/'),
            analyticsServiceUrl: rtrim($env->get('ANALYTICS_SERVICE_URL', ''), '/'),
            integrityServiceUrl: rtrim($env->get('INTEGRITY_SERVICE_URL', ''), '/'),
            internalServiceToken: $env->get('INTERNAL_SERVICE_TOKEN', ''),
            authSessionMode: strtolower(trim($env->get('AUTH_SESSION_MODE', 'auto'))),
            httpClientConnectTimeoutMs: max(50, $env->getInt('HTTP_CLIENT_CONNECT_TIMEOUT_MS', 500)),
            httpClientTimeoutMs: max(100, $env->getInt('HTTP_CLIENT_TIMEOUT_MS', 2000)),
            telemetryTimeoutMs: max(50, $env->getInt('TELEMETRY_TIMEOUT_MS', 400)),
        );
    }

    private static function nullableEnv(string $value): ?string
    {
        $trimmed = trim($value);
        return $trimmed === '' ? null : $trimmed;
    }

    /**
     * @return array<int, string>
     */
    private static function csvEnv(string $value): array
    {
        if (trim($value) === '') {
            return [];
        }

        $items = array_map(
            static fn (string $item): string => trim($item),
            explode(',', $value),
        );

        return array_values(
            array_filter(
                $items,
                static fn (string $item): bool => $item !== '',
            ),
        );
    }
}
