<?php

declare(strict_types=1);

namespace ExamHub\Integrity\Bootstrap;

use ExamHub\Integrity\Modules\AdminAudit\Presentation\AdminAuditRoutes;
use ExamHub\Integrity\Modules\AdminAudit\Presentation\AdminIntegrityController;
use ExamHub\Integrity\Modules\AdaptiveAudit\Presentation\AdaptiveExamAuditController;
use ExamHub\Integrity\Modules\AdaptiveAudit\Presentation\AdaptiveExamAuditRoutes;
use ExamHub\Integrity\Modules\Logging\Presentation\InternalTelemetryController;
use ExamHub\Integrity\Modules\Logging\Presentation\LoggingRoutes;
use ExamHub\Integrity\Modules\Violations\Presentation\ExamViolationsController;
use ExamHub\Integrity\Modules\Violations\Presentation\ViolationRoutes;
use ExamHub\SharedKernel\Http\Router;

final class ModuleRegistry
{
    public static function register(
        Router $router,
        HealthController $healthController,
        ExamViolationsController $violationsController,
        AdminIntegrityController $adminController,
        InternalTelemetryController $internalTelemetryController,
        AdaptiveExamAuditController $adaptiveAuditController,
    ): void {
        HealthRoutes::register($router, $healthController);
        ViolationRoutes::register($router, $violationsController);
        AdminAuditRoutes::register($router, $adminController);
        LoggingRoutes::register($router, $internalTelemetryController);
        AdaptiveExamAuditRoutes::register($router, $adaptiveAuditController);
    }
}
