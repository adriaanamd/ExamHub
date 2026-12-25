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
use ExamHub\Analytics\Modules\Psychometrics\Domain\HistoricalResponseMatrixBuilder;
use ExamHub\Analytics\Modules\Psychometrics\Infrastructure\RoutinePsychometricRepository;
use ExamHub\Analytics\Modules\Psychometrics\Presentation\PsychometricController;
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
    public static function create(ServiceConfig $config, RoutineGateway $gateway): array
    {
        $crypto = new AesGcmCrypto($config->encryptionKey);
        $normalizer = new ValueNormalizer();
        $decoder = new EncryptedFieldDecoder($crypto, $normalizer);
        $mapper = new AnalyticsRowMapper($decoder, $normalizer);

        $dataRepository = new RoutineDataReadRepository($gateway, $mapper);
        $dataService = new DataService($dataRepository);

        $reportRepository = new RoutineReportRepository($gateway, $mapper);
        $reportService = new ReportService($reportRepository, $dataService, new QuestionAnalyticsCalculator());
        $psychometricService = new PsychometricService(
            new RoutinePsychometricRepository($gateway),
            new HistoricalResponseMatrixBuilder(),
        );

        $docsService = new ApiDocsVerificationService();

        $router = new Router();
        ModuleRegistry::register(
            $router,
            new HealthController(),
            new AdminAnalyticsController($reportService),
            new ReportsController($reportService),
            new DataController($dataService),
            new DocsController($docsService),
            new PsychometricController($psychometricService),
        );

        $httpTransport = new CurlHttpTransport();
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
