<?php

declare(strict_types=1);

namespace ExamHub\Analytics\Presentation;

use ExamHub\SharedKernel\Http\Request;
use ExamHub\SharedKernel\Http\Router;

final class AnalyticsRoutes
{
    public static function register(
        Router $router,
        HealthController $healthController,
        AdminAnalyticsController $adminController,
        ReportsController $reportsController,
        DataController $dataController,
        DocsController $docsController,
    ): void {
        $router->add('GET', '/health', static fn (): array => $healthController->health());

        $router->add('GET', '/admin/exams', static fn (): array => $adminController->getAdminExams(), true, ['admin']);
        $router->add('GET', '/admin/results', static fn (): array => $adminController->getAdminResults(), true, ['admin']);

        $router->add('GET', '/reports/exam-performance', static fn (Request $request, array $params, ?array $authUser): array => $reportsController->getExamPerformance($authUser ?? []), true, ['admin', 'teacher']);
        $router->add('GET', '/reports/pass-fail', static fn (Request $request, array $params, ?array $authUser): array => $reportsController->getPassFail($authUser ?? []), true, ['admin', 'teacher']);
        $router->add('GET', '/reports/question-analytics', static fn (Request $request, array $params, ?array $authUser): array => $reportsController->getQuestionAnalytics($authUser ?? []), true, ['admin', 'teacher']);

        $router->add('GET', '/data/summary', static fn (Request $request, array $params, ?array $authUser): array => $dataController->getSummary($authUser ?? []), true);
        $router->add('GET', '/data/all', static fn (Request $request, array $params, ?array $authUser): array => $dataController->getAllData($authUser ?? []), true);

        $router->add('GET', '/docs/verify', static fn (): array => $docsController->verify(), true, ['admin']);
    }
}
