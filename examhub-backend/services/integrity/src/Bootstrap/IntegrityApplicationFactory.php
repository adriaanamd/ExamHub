<?php

declare(strict_types=1);

namespace ExamHub\Integrity\Bootstrap;

use ExamHub\Contracts\Auth\HybridTokenSessionVerifier;
use ExamHub\Contracts\Auth\TokenSessionVerifier;
use ExamHub\Integrity\Modules\AdminAudit\Application\AdminLogReadService;
use ExamHub\Integrity\Modules\AdminAudit\Infrastructure\RoutineAdminLogReadRepository;
use ExamHub\Integrity\Modules\AdminAudit\Presentation\AdminIntegrityController;
use ExamHub\Integrity\Modules\AdaptiveAudit\Application\AdaptiveExamAuditService;
use ExamHub\Integrity\Modules\AdaptiveAudit\Infrastructure\RoutineAdaptiveExamAuditRepository;
use ExamHub\Integrity\Modules\AdaptiveAudit\Presentation\AdaptiveExamAuditController;
use ExamHub\Integrity\Modules\Logging\Application\AuditLogService;
use ExamHub\Integrity\Modules\Logging\Application\LogRetentionService;
use ExamHub\Integrity\Modules\Logging\Application\RequestLogService;
use ExamHub\Integrity\Modules\Logging\Infrastructure\RoutineLogRepository;
use ExamHub\Integrity\Modules\Logging\Presentation\InternalTelemetryController;
use ExamHub\Integrity\Modules\Violations\Application\ExamViolationService;
use ExamHub\Integrity\Modules\Violations\Application\ViolationCaseService;
use ExamHub\Integrity\Modules\Violations\Infrastructure\RoutineViolationCaseRepository;
use ExamHub\Integrity\Modules\Violations\Infrastructure\RoutineViolationRepository;
use ExamHub\Integrity\Modules\Violations\Presentation\ExamViolationsController;
use ExamHub\SharedKernel\Config\ServiceConfig;
use ExamHub\SharedKernel\Database\DbConnection;
use ExamHub\SharedKernel\Database\LogDbConnection;
use ExamHub\SharedKernel\Database\RoutineGateway;
use ExamHub\SharedKernel\Events\DomainEventDispatcher;
use ExamHub\SharedKernel\Http\CurlHttpTransport;
use ExamHub\SharedKernel\Http\Router;
use ExamHub\SharedKernel\Security\AesGcmCrypto;
use ExamHub\SharedKernel\Security\EncryptedFieldDecoder;
use ExamHub\SharedKernel\Security\JwtService;
use ExamHub\SharedKernel\Support\ValueNormalizer;
use Throwable;

final class IntegrityApplicationFactory
{
    /**
     * @return array{
     *   router: Router,
     *   tokenVerifier: TokenSessionVerifier,
     *   requestLogService: RequestLogService,
     *   auditLogService: AuditLogService,
     *   events: DomainEventDispatcher
     * }
     */
    public static function create(
        ServiceConfig $config,
        ?RoutineGateway $logGateway = null,
        ?RoutineGateway $appGateway = null,
    ): array {
        if ($logGateway === null) {
            try {
                $logGateway = new RoutineGateway((new LogDbConnection($config))->pdo());
            } catch (Throwable) {
                $logGateway = null;
            }
        }

        if ($appGateway === null && $config->authSessionMode !== 'rest' && $config->identityServiceUrl === '') {
            try {
                $appGateway = new RoutineGateway((new DbConnection($config))->pdo());
            } catch (Throwable) {
                $appGateway = null;
            }
        }

        $events = new DomainEventDispatcher();
        $logRepository = $logGateway !== null ? new RoutineLogRepository($logGateway) : null;

        $requestLogService = new RequestLogService($logRepository);
        $auditLogService = new AuditLogService($logRepository);
        $retentionService = new LogRetentionService($logRepository, $config->logRetentionDays);

        $violationService = new ExamViolationService(new RoutineViolationRepository($logGateway), $events);
        $caseService = new ViolationCaseService(new RoutineViolationCaseRepository($logGateway), $events);
        $adminLogReadService = new AdminLogReadService(new RoutineAdminLogReadRepository($logGateway));
        $adaptiveAuditService = new AdaptiveExamAuditService(new RoutineAdaptiveExamAuditRepository($logGateway));

        $router = new Router();
        ModuleRegistry::register(
            $router,
            new HealthController(),
            new ExamViolationsController($violationService, $caseService),
            new AdminIntegrityController($adminLogReadService),
            new InternalTelemetryController($requestLogService, $auditLogService, $retentionService),
            new AdaptiveExamAuditController($adaptiveAuditService),
        );

        $tokenVerifier = new HybridTokenSessionVerifier(
            $config,
            new JwtService($config->jwtSecret),
            new CurlHttpTransport(),
            $appGateway,
            new EncryptedFieldDecoder(new AesGcmCrypto($config->encryptionKey), new ValueNormalizer()),
        );

        return [
            'router' => $router,
            'tokenVerifier' => $tokenVerifier,
            'requestLogService' => $requestLogService,
            'auditLogService' => $auditLogService,
            'events' => $events,
        ];
    }
}
