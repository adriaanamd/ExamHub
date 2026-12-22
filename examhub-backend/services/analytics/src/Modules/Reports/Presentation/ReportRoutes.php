<?php

declare(strict_types=1);

namespace ExamHub\Analytics\Modules\Reports\Presentation;

use ExamHub\SharedKernel\Http\Request;
use ExamHub\SharedKernel\Http\Router;

final class ReportRoutes
{
    public static function register(
        Router $router,
        AdminAnalyticsController $adminController,
        ReportsController $reportsController,
    ): void {
        $router->add('GET', '/admin/exams', static fn (): array => $adminController->getAdminExams(), true, ['admin']);
        $router->add('GET', '/admin/results', static fn (): array => $adminController->getAdminResults(), true, ['admin']);

        $router->add('GET', '/reports/exam-performance', static fn (Request $request, array $params, ?array $authUser): array => $reportsController->getExamPerformance($authUser ?? []), true, ['admin', 'teacher']);
        $router->add('GET', '/reports/pass-fail', static fn (Request $request, array $params, ?array $authUser): array => $reportsController->getPassFail($authUser ?? []), true, ['admin', 'teacher']);
        $router->add('GET', '/reports/question-analytics', static fn (Request $request, array $params, ?array $authUser): array => $reportsController->getQuestionAnalytics($authUser ?? []), true, ['admin', 'teacher']);
    }
}
