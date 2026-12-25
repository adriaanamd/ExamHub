<?php

declare(strict_types=1);

namespace ExamHub\Analytics\Bootstrap;

use ExamHub\Analytics\Modules\Data\Presentation\DataController;
use ExamHub\Analytics\Modules\Data\Presentation\DataRoutes;
use ExamHub\Analytics\Modules\Docs\Presentation\DocsController;
use ExamHub\Analytics\Modules\Docs\Presentation\DocsRoutes;
use ExamHub\Analytics\Modules\Reports\Presentation\AdminAnalyticsController;
use ExamHub\Analytics\Modules\Reports\Presentation\ReportRoutes;
use ExamHub\Analytics\Modules\Reports\Presentation\ReportsController;
use ExamHub\Analytics\Modules\Psychometrics\Presentation\PsychometricController;
use ExamHub\Analytics\Modules\Psychometrics\Presentation\PsychometricRoutes;
use ExamHub\Analytics\Modules\Psychometrics\Presentation\AbilityEstimationController;
use ExamHub\Analytics\Modules\Psychometrics\Presentation\AbilityEstimationRoutes;
use ExamHub\SharedKernel\Http\Router;

final class ModuleRegistry
{
    public static function register(
        Router $router,
        HealthController $healthController,
        AdminAnalyticsController $adminController,
        ReportsController $reportsController,
        DataController $dataController,
        DocsController $docsController,
        PsychometricController $psychometricController,
        AbilityEstimationController $abilityEstimationController,
    ): void {
        HealthRoutes::register($router, $healthController);
        ReportRoutes::register($router, $adminController, $reportsController);
        DataRoutes::register($router, $dataController);
        DocsRoutes::register($router, $docsController);
        PsychometricRoutes::register($router, $psychometricController);
        AbilityEstimationRoutes::register($router, $abilityEstimationController);
    }
}
