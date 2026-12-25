<?php

declare(strict_types=1);

namespace ExamHub\Analytics\Bootstrap;

use ExamHub\Analytics\Modules\Data\Application\DataService;
use ExamHub\Analytics\Modules\Data\Infrastructure\RoutineDataReadRepository;
use ExamHub\Analytics\Modules\Data\Presentation\DataController;
use ExamHub\Analytics\Modules\Docs\Application\ApiDocsVerificationService;
use ExamHub\Analytics\Modules\Docs\Presentation\DocsController;
use ExamHub\Analytics\Modules\Reports\Application\ReportService;
use ExamHub\Analytics\Modules\Reports\Domain\QuestionAnalyticsCalculator;
use ExamHub\Analytics\Modules\Reports\Infrastructure\RoutineReportRepository;
use ExamHub\Analytics\Modules\Reports\Presentation\AdminAnalyticsController;
use ExamHub\Analytics\Modules\Reports\Presentation\ReportsController;
use ExamHub\Analytics\Modules\Psychometrics\Application\PsychometricService;
use ExamHub\Analytics\Modules\Psychometrics\Application\ClassicalTestReportService;
use ExamHub\Analytics\Modules\Psychometrics\Application\AdaptiveResultsReportService;
use ExamHub\Analytics\Modules\Psychometrics\Application\AdaptiveResultsSnapshotLookup;
use ExamHub\Analytics\Modules\Psychometrics\Application\AbilityEstimationService;
use ExamHub\Analytics\Modules\Psychometrics\Application\InvalidatedStudentLookup;
use ExamHub\Analytics\Modules\Psychometrics\Domain\HistoricalResponseMatrixBuilder;
use ExamHub\Analytics\Modules\Psychometrics\Domain\ClassicalItemStatistics;
use ExamHub\Analytics\Modules\Psychometrics\Domain\ClassicalTestStatistics;
use ExamHub\Analytics\Modules\Psychometrics\Domain\DistractorAndCorrelationStatistics;
use ExamHub\Analytics\Modules\Psychometrics\Domain\ExpectedAPosterioriAbilityEstimator;
use ExamHub\Analytics\Modules\Psychometrics\Domain\MaximumAPosterioriAbilityEstimator;
use ExamHub\Analytics\Modules\Psychometrics\Domain\MaximumLikelihoodAbilityEstimator;
use ExamHub\Analytics\Modules\Psychometrics\Infrastructure\RoutinePsychometricRepository;
use ExamHub\Analytics\Modules\Psychometrics\Infrastructure\HttpInvalidatedStudentLookup;
use ExamHub\Analytics\Modules\Psychometrics\Infrastructure\HttpAdaptiveResultsSnapshotLookup;
use ExamHub\Analytics\Modules\Psychometrics\Presentation\PsychometricController;
use ExamHub\Analytics\Modules\Psychometrics\Presentation\AbilityEstimationController;
use ExamHub\Analytics\Shared\AnalyticsRowMapper;
use ExamHub\Contracts\Auth\HybridTokenSessionVerifier;
use ExamHub\Contracts\Auth\TokenSessionVerifier;
use ExamHub\Contracts\Telemetry\FailOpenHttpTelemetryPublisher;
use ExamHub\Contracts\Telemetry\TelemetryPublisher;
use ExamHub\SharedKernel\Config\ServiceConfig;
use ExamHub\SharedKernel\Database\RoutineGateway;
use ExamHub\SharedKernel\Http\CurlHttpTransport;
use ExamHub\SharedKernel\Http\Router;
use ExamHub\SharedKernel\Security\AesGcmCrypto;
use ExamHub\SharedKernel\Security\EncryptedFieldDecoder;
use ExamHub\SharedKernel\Security\JwtService;
use ExamHub\SharedKernel\Support\ValueNormalizer;

final class AnalyticsApplicationFactory
{
    /**
     * @return array{
     *   router: Router,
     *   tokenVerifier: TokenSessionVerifier,
     *   telemetry: TelemetryPublisher
     * }
     */
    public static function create(
        ServiceConfig $config,
        RoutineGateway $gateway,
        ?InvalidatedStudentLookup $invalidatedStudentLookup = null,
        ?AdaptiveResultsSnapshotLookup $adaptiveResultsSnapshotLookup = null,
    ): array
    {
        $httpTransport = new CurlHttpTransport();
        $crypto = new AesGcmCrypto($config->encryptionKey);
        $normalizer = new ValueNormalizer();
        $decoder = new EncryptedFieldDecoder($crypto, $normalizer);
        $mapper = new AnalyticsRowMapper($decoder, $normalizer);

        $dataRepository = new RoutineDataReadRepository($gateway, $mapper);
        $dataService = new DataService($dataRepository);

        $reportRepository = new RoutineReportRepository($gateway, $mapper);
        $reportService = new ReportService($reportRepository, $dataService, new QuestionAnalyticsCalculator());
        $psychometricRepository = new RoutinePsychometricRepository($gateway);
        $matrixBuilder = new HistoricalResponseMatrixBuilder();
        $psychometricService = new PsychometricService($psychometricRepository, $matrixBuilder, $crypto);
        $classicalTestReportService = new ClassicalTestReportService(
            $psychometricRepository,
            $matrixBuilder,
            new ClassicalItemStatistics(),
            new ClassicalTestStatistics(),
            new DistractorAndCorrelationStatistics(),
        );
        $invalidatedStudentLookup ??= new HttpInvalidatedStudentLookup($config, $httpTransport);
        $adaptiveResultsSnapshotLookup ??= new HttpAdaptiveResultsSnapshotLookup($config, $httpTransport);
        $adaptiveResultsReportService = new AdaptiveResultsReportService($adaptiveResultsSnapshotLookup);

        $docsService = new ApiDocsVerificationService();

        $router = new Router();
        ModuleRegistry::register(
            $router,
            new HealthController(),
            new AdminAnalyticsController($reportService),
            new ReportsController($reportService),
            new DataController($dataService),
            new DocsController($docsService),
            new PsychometricController($psychometricService, $classicalTestReportService, $invalidatedStudentLookup, $adaptiveResultsReportService),
            new AbilityEstimationController(new AbilityEstimationService(
                new MaximumLikelihoodAbilityEstimator(),
                new MaximumAPosterioriAbilityEstimator(),
                new ExpectedAPosterioriAbilityEstimator(),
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
        ];
    }
}
