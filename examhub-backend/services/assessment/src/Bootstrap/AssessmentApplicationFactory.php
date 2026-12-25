<?php

declare(strict_types=1);

namespace ExamHub\Assessment\Bootstrap;

use ExamHub\Assessment\Modules\Accommodations\Application\StudentExamAccommodationService;
use ExamHub\Assessment\Modules\Accommodations\Domain\AttemptWindowPolicy;
use ExamHub\Assessment\Modules\Adaptive\Application\AdaptiveConfigurationService;
use ExamHub\Assessment\Modules\Adaptive\Application\AdaptiveExamCatalogService;
use ExamHub\Assessment\Modules\Adaptive\Application\AdaptiveExamResultsSnapshotService;
use ExamHub\Assessment\Modules\Adaptive\Application\AdaptiveNextItemService;
use ExamHub\Assessment\Modules\Adaptive\Application\AdaptiveResponseService;
use ExamHub\Assessment\Modules\Adaptive\Application\AdaptiveFinalizationService;
use ExamHub\Assessment\Modules\Adaptive\Application\AdaptiveSessionDeliveryService;
use ExamHub\Assessment\Modules\Adaptive\Application\AdaptiveSessionProgressService;
use ExamHub\Assessment\Modules\Adaptive\Application\AdaptiveSessionStartService;
use ExamHub\Assessment\Modules\Adaptive\Application\ExactAnswerScorer;
use ExamHub\Assessment\Modules\Adaptive\Domain\ContentQuotaFeasibility;
use ExamHub\Assessment\Modules\Adaptive\Domain\MaximumInformationSelector;
use ExamHub\Assessment\Modules\Adaptive\Domain\RandomizedInformationSelector;
use ExamHub\Assessment\Modules\Adaptive\Domain\AdaptiveResultScorer;
use ExamHub\Assessment\Modules\Adaptive\Infrastructure\HttpAbilityEstimator;
use ExamHub\Assessment\Modules\Adaptive\Infrastructure\RoutineAdaptiveFinalizationRepository;
use ExamHub\Assessment\Modules\Adaptive\Infrastructure\RoutineAdaptiveExamCatalogRepository;
use ExamHub\Assessment\Modules\Adaptive\Infrastructure\RoutineAdaptiveExamResultsSnapshotRepository;
use ExamHub\Assessment\Modules\Adaptive\Infrastructure\RoutineAdaptiveExamConfigurationRepository;
use ExamHub\Assessment\Modules\Adaptive\Infrastructure\RoutineAdaptiveSessionRepository;
use ExamHub\Assessment\Modules\Adaptive\Infrastructure\RoutineAdaptiveSessionStartRepository;
use ExamHub\Assessment\Modules\Adaptive\Presentation\AdaptiveExamController;
use ExamHub\Assessment\Modules\Adaptive\Presentation\AdaptiveSessionController;
use ExamHub\Assessment\Modules\Adaptive\Presentation\AdaptiveExamResultsSnapshotController;
use ExamHub\Assessment\Modules\Accommodations\Infrastructure\RoutineAccommodationRepository;
use ExamHub\Assessment\Modules\Accommodations\Presentation\AccommodationsController;
use ExamHub\Assessment\Modules\Classes\Application\ClassService;
use ExamHub\Assessment\Modules\Classes\Infrastructure\RoutineClassRepository;
use ExamHub\Assessment\Modules\Classes\Presentation\ClassesController;
use ExamHub\Assessment\Modules\Exams\Application\ExamPayloadValidator;
use ExamHub\Assessment\Modules\Exams\Application\ExamService;
use ExamHub\Assessment\Modules\Exams\Infrastructure\RoutineExamRepository;
use ExamHub\Assessment\Modules\Exams\Presentation\ExamsController;
use ExamHub\Assessment\Modules\Results\Application\ResultService;
use ExamHub\Assessment\Modules\Results\Infrastructure\RoutineResultRepository;
use ExamHub\Assessment\Modules\Results\Presentation\ResultsController;
use ExamHub\Assessment\Shared\AssessmentRowMapper;
use ExamHub\Contracts\Auth\HybridTokenSessionVerifier;
use ExamHub\Contracts\Auth\TokenSessionVerifier;
use ExamHub\Contracts\Telemetry\FailOpenHttpTelemetryPublisher;
use ExamHub\Contracts\Telemetry\TelemetryPublisher;
use ExamHub\Contracts\Users\HybridStudentDirectoryClient;
use ExamHub\SharedKernel\Config\ServiceConfig;
use ExamHub\SharedKernel\Database\RoutineGateway;
use ExamHub\SharedKernel\Events\DomainEventDispatcher;
use ExamHub\SharedKernel\Http\CurlHttpTransport;
use ExamHub\SharedKernel\Http\Router;
use ExamHub\SharedKernel\Security\AesGcmCrypto;
use ExamHub\SharedKernel\Security\EncryptedFieldDecoder;
use ExamHub\SharedKernel\Security\JwtService;
use ExamHub\SharedKernel\Support\ValueNormalizer;

final class AssessmentApplicationFactory
{
    /**
     * @return array{
     *   router: Router,
     *   tokenVerifier: TokenSessionVerifier,
     *   telemetry: TelemetryPublisher,
     *   resultService: ResultService,
     *   examService: ExamService,
     *   classService: ClassService,
     *   accommodationService: StudentExamAccommodationService,
     *   events: DomainEventDispatcher
     * }
     */
    public static function create(ServiceConfig $config, RoutineGateway $gateway): array
    {
        $crypto = new AesGcmCrypto($config->encryptionKey);
        $normalizer = new ValueNormalizer();
        $decoder = new EncryptedFieldDecoder($crypto, $normalizer);
        $mapper = new AssessmentRowMapper($decoder, $normalizer);
        $events = new DomainEventDispatcher();
        $windowPolicy = new AttemptWindowPolicy();
        $httpTransport = new CurlHttpTransport();

        $classRepo = new RoutineClassRepository($gateway);
        $examRepo = new RoutineExamRepository($gateway);
        $accommodationRepo = new RoutineAccommodationRepository($gateway);
        $resultRepo = new RoutineResultRepository($gateway);
        $studentDirectory = new HybridStudentDirectoryClient($config, $httpTransport, $gateway);

        $classService = new ClassService($classRepo, $mapper, $normalizer);
        $accommodationService = new StudentExamAccommodationService(
            repository: $accommodationRepo,
            examRepository: $examRepo,
            classRepository: $classRepo,
            studentDirectory: $studentDirectory,
            crypto: $crypto,
            mapper: $mapper,
            normalizer: $normalizer,
            policy: $windowPolicy,
        );
        $examService = new ExamService(
            repository: $examRepo,
            mapper: $mapper,
            normalizer: $normalizer,
            validator: new ExamPayloadValidator(),
            accommodationService: $accommodationService,
        );
        $adaptiveConfigurationService = new AdaptiveConfigurationService(
            new RoutineAdaptiveExamConfigurationRepository($gateway),
            $examRepo,
            new ContentQuotaFeasibility(),
        );
        $adaptiveExamCatalogService = new AdaptiveExamCatalogService(new RoutineAdaptiveExamCatalogRepository($gateway));
        $adaptiveSessionStartService = new AdaptiveSessionStartService(new RoutineAdaptiveSessionStartRepository($gateway));
        $adaptiveSessionRepository = new RoutineAdaptiveSessionRepository($gateway);
        $adaptiveSessionDeliveryService = new AdaptiveSessionDeliveryService($adaptiveSessionRepository);
        $adaptiveNextItemService = new AdaptiveNextItemService(
            $adaptiveSessionRepository,
            $adaptiveSessionDeliveryService,
            new MaximumInformationSelector(),
            new RandomizedInformationSelector(),
            new ContentQuotaFeasibility(),
        );
        $adaptiveResponseService = new AdaptiveResponseService(
            $adaptiveSessionRepository,
            new ExactAnswerScorer(),
            new HttpAbilityEstimator($config, $httpTransport),
        );
        $adaptiveFinalizationService = new AdaptiveFinalizationService(
            $adaptiveSessionRepository,
            new RoutineAdaptiveFinalizationRepository($gateway),
            new AdaptiveResultScorer(),
        );
        $adaptiveProgressService = new AdaptiveSessionProgressService(
            $adaptiveSessionRepository,
            $adaptiveNextItemService,
            $adaptiveFinalizationService,
        );
        $resultService = new ResultService(
            crypto: $crypto,
            mapper: $mapper,
            normalizer: $normalizer,
            accommodationService: $accommodationService,
            repository: $resultRepo,
            windowPolicy: $windowPolicy,
            events: $events,
        );

        $router = new Router();
        ModuleRegistry::register(
            $router,
            new HealthController(),
            new ClassesController($classService),
            new AccommodationsController($accommodationService),
            new ExamsController($examService),
            new ResultsController($resultService),
            new AdaptiveExamController($adaptiveConfigurationService, $adaptiveExamCatalogService, $adaptiveSessionStartService),
            new AdaptiveSessionController($adaptiveProgressService, $adaptiveResponseService),
            new AdaptiveExamResultsSnapshotController(new AdaptiveExamResultsSnapshotService(
                new RoutineAdaptiveExamResultsSnapshotRepository($gateway),
            )),
        );

        $tokenVerifier = new HybridTokenSessionVerifier(
            $config,
            new JwtService($config->jwtSecret),
            $httpTransport,
            $gateway,
            $decoder,
        );
        $telemetry = new FailOpenHttpTelemetryPublisher($config, $httpTransport);

        return [
            'router' => $router,
            'tokenVerifier' => $tokenVerifier,
            'telemetry' => $telemetry,
            'resultService' => $resultService,
            'examService' => $examService,
            'classService' => $classService,
            'accommodationService' => $accommodationService,
            'events' => $events,
        ];
    }
}
