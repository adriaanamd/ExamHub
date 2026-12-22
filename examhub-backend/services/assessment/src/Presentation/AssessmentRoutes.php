<?php

declare(strict_types=1);

namespace ExamHub\Assessment\Presentation;

use ExamHub\SharedKernel\Http\Request;
use ExamHub\SharedKernel\Http\Router;

final class AssessmentRoutes
{
    public static function register(
        Router $router,
        HealthController $healthController,
        ClassesController $classesController,
        ExamsController $examsController,
        ResultsController $resultsController,
    ): void {
        $router->add('GET', '/health', static fn (): array => $healthController->health());

        // Classes (8 routes)
        $router->add('GET', '/classes', static fn (): array => $classesController->getClasses(), true);
        $router->add('POST', '/classes', static fn (Request $request, array $params, ?array $authUser): array => $classesController->createClass($request, $authUser ?? []), true, ['admin', 'teacher']);
        $router->add('PUT', '/classes/:id', static fn (Request $request, array $params, ?array $authUser): array => $classesController->updateClass($request, $params, $authUser ?? []), true, ['admin', 'teacher']);
        $router->add('DELETE', '/classes/:id', static fn (Request $request, array $params, ?array $authUser): array => $classesController->deleteClass($params, $authUser ?? []), true, ['admin', 'teacher']);
        $router->add('POST', '/classes/join', static fn (Request $request, array $params, ?array $authUser): array => $classesController->joinClass($request, $authUser ?? []), true, ['student']);
        $router->add('POST', '/classes/:id/leave', static fn (Request $request, array $params, ?array $authUser): array => $classesController->leaveClass($params, $authUser ?? []), true);
        $router->add('POST', '/classes/:id/enroll', static fn (Request $request, array $params, ?array $authUser): array => $classesController->enrollStudent($request, $params, $authUser ?? []), true, ['admin', 'teacher']);
        $router->add('DELETE', '/classes/:id/students/:studentId', static fn (Request $request, array $params, ?array $authUser): array => $classesController->removeStudent($params, $authUser ?? []), true, ['admin', 'teacher']);

        // Exams and Student Accommodations (9 routes)
        $router->add('GET', '/exams', static fn (Request $request, array $params, ?array $authUser): array => $examsController->getExams($authUser ?? []), true);
        $router->add('POST', '/exams', static fn (Request $request, array $params, ?array $authUser): array => $examsController->createExam($request, $authUser ?? []), true, ['admin', 'teacher']);
        $router->add('GET', '/exams/:id/accommodations', static fn (Request $request, array $params, ?array $authUser): array => $examsController->getExamAccommodations($params, $authUser ?? []), true, ['admin', 'teacher']);
        $router->add('GET', '/exams/:id/accommodations/:studentId', static fn (Request $request, array $params, ?array $authUser): array => $examsController->getExamAccommodation($params, $authUser ?? []), true, ['admin', 'teacher']);
        $router->add('PUT', '/exams/:id/accommodations/:studentId', static fn (Request $request, array $params, ?array $authUser): array => $examsController->upsertExamAccommodation($request, $params, $authUser ?? []), true, ['admin', 'teacher']);
        $router->add('DELETE', '/exams/:id/accommodations/:studentId', static fn (Request $request, array $params, ?array $authUser): array => $examsController->deleteExamAccommodation($params, $authUser ?? []), true, ['admin', 'teacher']);
        $router->add('GET', '/exams/:id', static fn (Request $request, array $params, ?array $authUser): array => $examsController->getExamById($params, $authUser ?? []), true);
        $router->add('PUT', '/exams/:id', static fn (Request $request, array $params, ?array $authUser): array => $examsController->updateExam($request, $params, $authUser ?? []), true, ['admin', 'teacher']);
        $router->add('DELETE', '/exams/:id', static fn (Request $request, array $params, ?array $authUser): array => $examsController->deleteExam($params, $authUser ?? []), true, ['admin', 'teacher']);

        // Results, Attempts, and Grading (4 routes)
        $router->add('POST', '/results/start', static fn (Request $request, array $params, ?array $authUser): array => $resultsController->startAttempt($request, $authUser ?? []), true, ['student']);
        $router->add('POST', '/results/submit', static fn (Request $request, array $params, ?array $authUser): array => $resultsController->submitResult($request, $authUser ?? []), true, ['student']);
        $router->add('GET', '/results/student/:id', static fn (Request $request, array $params, ?array $authUser): array => $resultsController->getResultsByStudent($params, $authUser ?? []), true);
        $router->add('PUT', '/results/:id/grade', static fn (Request $request, array $params, ?array $authUser): array => $resultsController->gradeResult($request, $params, $authUser ?? []), true, ['admin', 'teacher']);
    }
}
