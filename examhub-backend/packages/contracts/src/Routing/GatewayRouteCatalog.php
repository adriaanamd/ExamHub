<?php

declare(strict_types=1);

namespace ExamHub\Contracts\Routing;

final class GatewayRouteCatalog
{
    public const SERVICE_GATEWAY = 'gateway';
    public const SERVICE_IDENTITY = 'identity';
    public const SERVICE_ASSESSMENT = 'assessment';
    public const SERVICE_ANALYTICS = 'analytics';
    public const SERVICE_INTEGRITY = 'integrity';

    /**
     * Canonical list of all public ExamHub API routes, their owning service,
     * and whether authentication/roles are required.
     *
     * @return array<int, array{method: string, path: string, service: string, auth: bool, roles: array<int, string>}>
     */
    public static function publicRoutes(): array
    {
        return [
            ['method' => 'GET', 'path' => '/api/health', 'service' => self::SERVICE_GATEWAY, 'auth' => false, 'roles' => []],

            // Identity and Access Management (10 routes)
            ['method' => 'POST', 'path' => '/api/auth/register', 'service' => self::SERVICE_IDENTITY, 'auth' => false, 'roles' => []],
            ['method' => 'POST', 'path' => '/api/auth/login', 'service' => self::SERVICE_IDENTITY, 'auth' => false, 'roles' => []],
            ['method' => 'DELETE', 'path' => '/api/auth/logout', 'service' => self::SERVICE_IDENTITY, 'auth' => true, 'roles' => []],
            ['method' => 'GET', 'path' => '/api/users/profile', 'service' => self::SERVICE_IDENTITY, 'auth' => true, 'roles' => []],
            ['method' => 'PUT', 'path' => '/api/users/profile', 'service' => self::SERVICE_IDENTITY, 'auth' => true, 'roles' => []],
            ['method' => 'GET', 'path' => '/api/users', 'service' => self::SERVICE_IDENTITY, 'auth' => true, 'roles' => ['admin']],
            ['method' => 'POST', 'path' => '/api/users', 'service' => self::SERVICE_IDENTITY, 'auth' => true, 'roles' => ['admin']],
            ['method' => 'PUT', 'path' => '/api/users/{id}', 'service' => self::SERVICE_IDENTITY, 'auth' => true, 'roles' => ['admin']],
            ['method' => 'DELETE', 'path' => '/api/users/{id}', 'service' => self::SERVICE_IDENTITY, 'auth' => true, 'roles' => ['admin']],
            ['method' => 'POST', 'path' => '/api/data/reseed', 'service' => self::SERVICE_IDENTITY, 'auth' => true, 'roles' => ['admin']],

            // Assessment Management
            ['method' => 'GET', 'path' => '/api/classes', 'service' => self::SERVICE_ASSESSMENT, 'auth' => true, 'roles' => []],
            ['method' => 'POST', 'path' => '/api/classes', 'service' => self::SERVICE_ASSESSMENT, 'auth' => true, 'roles' => ['admin', 'teacher']],
            ['method' => 'PUT', 'path' => '/api/classes/{id}', 'service' => self::SERVICE_ASSESSMENT, 'auth' => true, 'roles' => ['admin', 'teacher']],
            ['method' => 'DELETE', 'path' => '/api/classes/{id}', 'service' => self::SERVICE_ASSESSMENT, 'auth' => true, 'roles' => ['admin', 'teacher']],
            ['method' => 'POST', 'path' => '/api/classes/join', 'service' => self::SERVICE_ASSESSMENT, 'auth' => true, 'roles' => ['student']],
            ['method' => 'POST', 'path' => '/api/classes/{id}/leave', 'service' => self::SERVICE_ASSESSMENT, 'auth' => true, 'roles' => []],
            ['method' => 'POST', 'path' => '/api/classes/{id}/enroll', 'service' => self::SERVICE_ASSESSMENT, 'auth' => true, 'roles' => ['admin', 'teacher']],
            ['method' => 'DELETE', 'path' => '/api/classes/{id}/students/{studentId}', 'service' => self::SERVICE_ASSESSMENT, 'auth' => true, 'roles' => ['admin', 'teacher']],
            ['method' => 'GET', 'path' => '/api/exams', 'service' => self::SERVICE_ASSESSMENT, 'auth' => true, 'roles' => []],
            ['method' => 'POST', 'path' => '/api/exams', 'service' => self::SERVICE_ASSESSMENT, 'auth' => true, 'roles' => ['admin', 'teacher']],
            ['method' => 'GET', 'path' => '/api/exams/{id}/accommodations', 'service' => self::SERVICE_ASSESSMENT, 'auth' => true, 'roles' => ['admin', 'teacher']],
            ['method' => 'GET', 'path' => '/api/exams/{id}/accommodations/{studentId}', 'service' => self::SERVICE_ASSESSMENT, 'auth' => true, 'roles' => ['admin', 'teacher']],
            ['method' => 'PUT', 'path' => '/api/exams/{id}/accommodations/{studentId}', 'service' => self::SERVICE_ASSESSMENT, 'auth' => true, 'roles' => ['admin', 'teacher']],
            ['method' => 'DELETE', 'path' => '/api/exams/{id}/accommodations/{studentId}', 'service' => self::SERVICE_ASSESSMENT, 'auth' => true, 'roles' => ['admin', 'teacher']],
            ['method' => 'GET', 'path' => '/api/exams/{id}', 'service' => self::SERVICE_ASSESSMENT, 'auth' => true, 'roles' => []],
            ['method' => 'PUT', 'path' => '/api/exams/{id}', 'service' => self::SERVICE_ASSESSMENT, 'auth' => true, 'roles' => ['admin', 'teacher']],
            ['method' => 'DELETE', 'path' => '/api/exams/{id}', 'service' => self::SERVICE_ASSESSMENT, 'auth' => true, 'roles' => ['admin', 'teacher']],
            ['method' => 'POST', 'path' => '/api/results/start', 'service' => self::SERVICE_ASSESSMENT, 'auth' => true, 'roles' => ['student']],
            ['method' => 'POST', 'path' => '/api/results/submit', 'service' => self::SERVICE_ASSESSMENT, 'auth' => true, 'roles' => ['student']],
            ['method' => 'GET', 'path' => '/api/results/student/{id}', 'service' => self::SERVICE_ASSESSMENT, 'auth' => true, 'roles' => []],
            ['method' => 'PUT', 'path' => '/api/results/{id}/grade', 'service' => self::SERVICE_ASSESSMENT, 'auth' => true, 'roles' => ['admin', 'teacher']],
            ['method' => 'GET', 'path' => '/api/exams/{id}/adaptive-config', 'service' => self::SERVICE_ASSESSMENT, 'auth' => true, 'roles' => ['admin', 'teacher']],
            ['method' => 'PUT', 'path' => '/api/exams/{id}/adaptive-config', 'service' => self::SERVICE_ASSESSMENT, 'auth' => true, 'roles' => ['admin', 'teacher']],
            ['method' => 'POST', 'path' => '/api/exams/{id}/adaptive-config/publish', 'service' => self::SERVICE_ASSESSMENT, 'auth' => true, 'roles' => ['admin', 'teacher']],
            ['method' => 'GET', 'path' => '/api/adaptive-exams', 'service' => self::SERVICE_ASSESSMENT, 'auth' => true, 'roles' => ['student']],
            ['method' => 'POST', 'path' => '/api/adaptive-sessions/start', 'service' => self::SERVICE_ASSESSMENT, 'auth' => true, 'roles' => ['student']],
            ['method' => 'GET', 'path' => '/api/adaptive-sessions/{id}/next', 'service' => self::SERVICE_ASSESSMENT, 'auth' => true, 'roles' => ['student']],
            ['method' => 'POST', 'path' => '/api/adaptive-sessions/{id}/responses', 'service' => self::SERVICE_ASSESSMENT, 'auth' => true, 'roles' => ['student']],
            ['method' => 'POST', 'path' => '/api/exams/{id}/adaptive-results/release', 'service' => self::SERVICE_ASSESSMENT, 'auth' => true, 'roles' => ['admin', 'teacher']],

            // Analytics and Reporting
            ['method' => 'GET', 'path' => '/api/admin/exams', 'service' => self::SERVICE_ANALYTICS, 'auth' => true, 'roles' => ['admin']],
            ['method' => 'GET', 'path' => '/api/admin/results', 'service' => self::SERVICE_ANALYTICS, 'auth' => true, 'roles' => ['admin']],
            ['method' => 'GET', 'path' => '/api/reports/exam-performance', 'service' => self::SERVICE_ANALYTICS, 'auth' => true, 'roles' => ['admin', 'teacher']],
            ['method' => 'GET', 'path' => '/api/reports/pass-fail', 'service' => self::SERVICE_ANALYTICS, 'auth' => true, 'roles' => ['admin', 'teacher']],
            ['method' => 'GET', 'path' => '/api/reports/question-analytics', 'service' => self::SERVICE_ANALYTICS, 'auth' => true, 'roles' => ['admin', 'teacher']],
            ['method' => 'GET', 'path' => '/api/data/summary', 'service' => self::SERVICE_ANALYTICS, 'auth' => true, 'roles' => []],
            ['method' => 'GET', 'path' => '/api/data/all', 'service' => self::SERVICE_ANALYTICS, 'auth' => true, 'roles' => []],
            ['method' => 'GET', 'path' => '/api/docs/verify', 'service' => self::SERVICE_ANALYTICS, 'auth' => true, 'roles' => ['admin']],
            ['method' => 'GET', 'path' => '/api/psychometrics/constructs', 'service' => self::SERVICE_ANALYTICS, 'auth' => true, 'roles' => ['admin', 'teacher']],
            ['method' => 'POST', 'path' => '/api/psychometrics/constructs', 'service' => self::SERVICE_ANALYTICS, 'auth' => true, 'roles' => ['admin', 'teacher']],
            ['method' => 'GET', 'path' => '/api/psychometrics/constructs/{id}/items', 'service' => self::SERVICE_ANALYTICS, 'auth' => true, 'roles' => ['admin', 'teacher']],
            ['method' => 'GET', 'path' => '/api/psychometrics/exams/{id}/classical', 'service' => self::SERVICE_ANALYTICS, 'auth' => true, 'roles' => ['admin', 'teacher']],
            ['method' => 'GET', 'path' => '/api/psychometrics/exams/{id}/adaptive-results', 'service' => self::SERVICE_ANALYTICS, 'auth' => true, 'roles' => ['admin', 'teacher']],
            ['method' => 'POST', 'path' => '/api/psychometrics/constructs/{id}/calibrations', 'service' => self::SERVICE_ANALYTICS, 'auth' => true, 'roles' => ['admin', 'teacher']],
            ['method' => 'GET', 'path' => '/api/psychometrics/calibrations/{id}', 'service' => self::SERVICE_ANALYTICS, 'auth' => true, 'roles' => ['admin', 'teacher']],
            ['method' => 'PATCH', 'path' => '/api/psychometrics/calibrations/{id}/items/{itemId}/lifecycle', 'service' => self::SERVICE_ANALYTICS, 'auth' => true, 'roles' => ['admin', 'teacher']],
            ['method' => 'POST', 'path' => '/api/psychometrics/calibrations/{id}/activate', 'service' => self::SERVICE_ANALYTICS, 'auth' => true, 'roles' => ['admin', 'teacher']],
            ['method' => 'POST', 'path' => '/api/psychometrics/constructs/{id}/calibrations/rollback', 'service' => self::SERVICE_ANALYTICS, 'auth' => true, 'roles' => ['admin', 'teacher']],

            // Integrity and Audit (6 routes)
            ['method' => 'POST', 'path' => '/api/exams/{id}/violations', 'service' => self::SERVICE_INTEGRITY, 'auth' => true, 'roles' => ['student']],
            ['method' => 'GET', 'path' => '/api/exams/{id}/violations', 'service' => self::SERVICE_INTEGRITY, 'auth' => true, 'roles' => ['teacher', 'admin']],
            ['method' => 'GET', 'path' => '/api/exams/{id}/violation-cases', 'service' => self::SERVICE_INTEGRITY, 'auth' => true, 'roles' => ['teacher', 'admin']],
            ['method' => 'PUT', 'path' => '/api/exams/{id}/violation-cases/{studentId}', 'service' => self::SERVICE_INTEGRITY, 'auth' => true, 'roles' => ['teacher', 'admin']],
            ['method' => 'GET', 'path' => '/api/admin/logs', 'service' => self::SERVICE_INTEGRITY, 'auth' => true, 'roles' => ['admin']],
            ['method' => 'GET', 'path' => '/api/admin/violations', 'service' => self::SERVICE_INTEGRITY, 'auth' => true, 'roles' => ['admin']],
        ];
    }

    /**
     * @return array<int, array{method: string, path: string, service: string, auth: bool, roles: array<int, string>}>
     */
    public static function routesForService(string $service): array
    {
        return array_values(array_filter(
            self::publicRoutes(),
            static fn (array $route): bool => $route['service'] === $service,
        ));
    }
}
