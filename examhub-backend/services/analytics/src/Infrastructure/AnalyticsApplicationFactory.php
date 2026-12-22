<?php

declare(strict_types=1);

namespace ExamHub\Analytics\Infrastructure;

use ExamHub\Analytics\Application\ApiDocsVerificationService;
use ExamHub\Analytics\Application\DataService;
use ExamHub\Analytics\Application\ReportService;
use ExamHub\Analytics\Domain\QuestionAnalyticsCalculator;
use ExamHub\Analytics\Presentation\AdminAnalyticsController;
use ExamHub\Analytics\Presentation\AnalyticsRoutes;
use ExamHub\Analytics\Presentation\DataController;
use ExamHub\Analytics\Presentation\DocsController;
use ExamHub\Analytics\Presentation\HealthController;
use ExamHub\Analytics\Presentation\ReportsController;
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

        $repository = new RoutineAnalyticsRepository($gateway, $mapper);
        $dataService = new DataService($repository);
        $reportService = new ReportService($repository, $dataService, new QuestionAnalyticsCalculator());
        $docsService = new ApiDocsVerificationService();

        $router = new Router();
        AnalyticsRoutes::register(
            $router,
            new HealthController(),
            new AdminAnalyticsController($reportService),
            new ReportsController($reportService),
            new DataController($dataService),
            new DocsController($docsService),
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
