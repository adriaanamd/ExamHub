<?php

declare(strict_types=1);

namespace ExamHub\Assessment\Bootstrap;

use ExamHub\Assessment\Modules\Accommodations\Presentation\AccommodationRoutes;
use ExamHub\Assessment\Modules\Accommodations\Presentation\AccommodationsController;
use ExamHub\Assessment\Modules\Adaptive\Presentation\AdaptiveExamController;
use ExamHub\Assessment\Modules\Adaptive\Presentation\AdaptiveSessionController;
use ExamHub\Assessment\Modules\Adaptive\Presentation\AdaptiveExamResultsSnapshotController;
use ExamHub\Assessment\Modules\Adaptive\Presentation\AdaptiveRoutes;
use ExamHub\Assessment\Modules\Classes\Presentation\ClassRoutes;
use ExamHub\Assessment\Modules\Classes\Presentation\ClassesController;
use ExamHub\Assessment\Modules\Exams\Presentation\ExamRoutes;
use ExamHub\Assessment\Modules\Exams\Presentation\ExamsController;
use ExamHub\Assessment\Modules\Results\Presentation\ResultRoutes;
use ExamHub\Assessment\Modules\Results\Presentation\ResultsController;
use ExamHub\SharedKernel\Http\Router;

final class ModuleRegistry
{
    public static function register(
        Router $router,
        HealthController $healthController,
        ClassesController $classesController,
        AccommodationsController $accommodationsController,
        ExamsController $examsController,
        ResultsController $resultsController,
        AdaptiveExamController $adaptiveExamController,
        AdaptiveSessionController $adaptiveSessionController,
        AdaptiveExamResultsSnapshotController $adaptiveExamResultsSnapshotController,
    ): void {
        HealthRoutes::register($router, $healthController);
        ClassRoutes::register($router, $classesController);
        AccommodationRoutes::register($router, $accommodationsController);
        ExamRoutes::register($router, $examsController);
        ResultRoutes::register($router, $resultsController);
        AdaptiveRoutes::register($router, $adaptiveExamController, $adaptiveSessionController, $adaptiveExamResultsSnapshotController);
    }
}
