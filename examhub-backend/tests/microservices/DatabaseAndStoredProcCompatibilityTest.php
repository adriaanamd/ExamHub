<?php

declare(strict_types=1);

require_once __DIR__ . '/../../packages/shared-kernel/vendor/autoload.php';
require_once __DIR__ . '/../../services/identity/bootstrap/autoload.php';
require_once __DIR__ . '/../../services/assessment/bootstrap/autoload.php';
require_once __DIR__ . '/../../services/analytics/bootstrap/autoload.php';
require_once __DIR__ . '/../../services/integrity/bootstrap/autoload.php';

use ExamHub\Analytics\Bootstrap\AnalyticsApplicationFactory;
use ExamHub\Analytics\Modules\Psychometrics\Application\CalibrationJobProcessor;
use ExamHub\Analytics\Modules\Psychometrics\Infrastructure\PythonCalibrationProcess;
use ExamHub\Analytics\Modules\Psychometrics\Infrastructure\RoutinePsychometricRepository;
use ExamHub\Analytics\Modules\Psychometrics\Domain\InvalidatedStudentLookup;
use ExamHub\Analytics\Modules\Psychometrics\Domain\AdaptiveResultsSnapshotLookup;
use ExamHub\Assessment\Bootstrap\AssessmentApplicationFactory;
use ExamHub\Assessment\Modules\Adaptive\Infrastructure\RoutineAdaptiveSessionRepository;
use ExamHub\Assessment\Modules\Adaptive\Infrastructure\RoutineAdaptiveSessionStartRepository;
use ExamHub\Assessment\Modules\Adaptive\Infrastructure\RoutineAdaptiveFinalizationRepository;
use ExamHub\Assessment\Modules\Adaptive\Infrastructure\RoutineItemExposureRepository;
use ExamHub\Assessment\Modules\Adaptive\Application\AdaptiveFinalizationService;
use ExamHub\Assessment\Modules\Adaptive\Domain\AdaptiveResultScorer;
use ExamHub\Identity\Bootstrap\IdentityApplicationFactory;
use ExamHub\Integrity\Bootstrap\IntegrityApplicationFactory;
use ExamHub\SharedKernel\Config\Env;
use ExamHub\SharedKernel\Config\ServiceConfig;
use ExamHub\SharedKernel\Database\MysqlPdoFactory;
use ExamHub\SharedKernel\Database\RoutineGateway;
use ExamHub\SharedKernel\Database\SqlScriptRunner;
use ExamHub\SharedKernel\Http\Request;
use ExamHub\SharedKernel\Http\InternalServiceAuth;
use ExamHub\SharedKernel\Security\AesGcmCrypto;
use ExamHub\SharedKernel\Support\ApiException;

$failures = [];
$backendRoot = dirname(__DIR__, 2);

$dbHost = getenv('TEST_DB_HOST') ?: '127.0.0.1';
$dbPort = (int) (getenv('TEST_DB_PORT') ?: 3306);
$dbUser = getenv('TEST_DB_USER') ?: 'root';
$dbPass = getenv('TEST_DB_PASS') !== false ? (string) getenv('TEST_DB_PASS') : '';

$appDb = 'examhub_test_' . substr(md5((string) getmypid()), 0, 6);
$logDb = $appDb . '_logs';

$serverPdo = new PDO(sprintf('mysql:host=%s;port=%d;charset=utf8mb4', $dbHost, $dbPort), $dbUser, $dbPass, [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
]);

try {
    $serverPdo->exec("CREATE DATABASE `{$appDb}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    $serverPdo->exec("CREATE DATABASE `{$logDb}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");

    $appPdo = MysqlPdoFactory::create($dbHost, $dbPort, $appDb, $dbUser, $dbPass);
    $logPdo = MysqlPdoFactory::create($dbHost, $dbPort, $logDb, $dbUser, $dbPass);

    $appRunner = new SqlScriptRunner($appPdo);
    $appFiles = glob($backendRoot . '/database/app_*.sql') ?: [];
    sort($appFiles, SORT_STRING);
    foreach ($appFiles as $file) {
        $sql = file_get_contents($file);
        if (!is_string($sql)) {
            throw new RuntimeException("Cannot read {$file}");
        }
        $appRunner->runScript(SqlScriptRunner::retargetDatabase($sql, 'examhub', $appDb));
    }
    $snapshotMigrationPath = $backendRoot . '/database/app_023_adaptive_item_bank_snapshots.sql';
    $snapshotMigration = file_get_contents($snapshotMigrationPath);
    if (!is_string($snapshotMigration)) {
        throw new RuntimeException("Cannot read {$snapshotMigrationPath}");
    }
    $appRunner->runScript(SqlScriptRunner::retargetDatabase($snapshotMigration, 'examhub', $appDb));

    $logRunner = new SqlScriptRunner($logPdo);
    $logFiles = glob($backendRoot . '/database/logs_*.sql') ?: [];
    sort($logFiles, SORT_STRING);
    foreach ($logFiles as $file) {
        $sql = file_get_contents($file);
        if (!is_string($sql)) {
            throw new RuntimeException("Cannot read {$file}");
        }
        $retargeted = SqlScriptRunner::retargetDatabase($sql, 'examhub_logs', $logDb);
        $retargeted = SqlScriptRunner::retargetDatabase($retargeted, 'examhub', $appDb);
        $logRunner->runScript($retargeted);
    }

    $envPath = sys_get_temp_dir() . '/examhub_dbcompat_' . uniqid('', true) . '.env';
    file_put_contents($envPath, implode("\n", [
        "DB_HOST={$dbHost}",
        "DB_PORT={$dbPort}",
        "DB_NAME={$appDb}",
        "DB_USER={$dbUser}",
        "DB_PASS={$dbPass}",
        "LOG_DB_HOST={$dbHost}",
        "LOG_DB_PORT={$dbPort}",
        "LOG_DB_NAME={$logDb}",
        "LOG_DB_USER={$dbUser}",
        "LOG_DB_PASS={$dbPass}",
        'APP_JWT_SECRET=compat-test-jwt-secret',
        'APP_ENCRYPTION_KEY=base64:RaP/ZRjHT7vR6WD2xM5S7ldg3rk0+m939M+FvNrO7ds=',
        'INTEGRITY_SERVICE_URL=http://integrity.test.local',
        'INTERNAL_SERVICE_TOKEN=db-compat-internal-token',
        'SEED_ADMIN_EMAIL=admin@test.local',
        'SEED_ADMIN_PASSWORD=Admin123!',
        'SEED_TEACHER_EMAIL=teacher@test.local',
        'SEED_TEACHER_PASSWORD=Teacher123!',
        'SEED_STUDENT_EMAIL=student@test.local',
        'SEED_STUDENT_PASSWORD=Student123!',
        'AUTH_SESSION_MODE=db',
    ]));
    $config = ServiceConfig::fromEnv(new Env($envPath), 'db-compat');
    @unlink($envPath);

    $appGateway = new RoutineGateway($appPdo);
    $logGateway = new RoutineGateway($logPdo);

    $identity = IdentityApplicationFactory::create($config, $appGateway);
    $identity['seedService']->bootstrap();
    $assessment = AssessmentApplicationFactory::create($config, $appGateway);
    $integrity = IntegrityApplicationFactory::create($config, $logGateway, $appGateway);
    $invalidatedLookup = new class($integrity['router'], $config) implements InvalidatedStudentLookup {
        public function __construct(private ExamHub\SharedKernel\Http\Router $router, private ServiceConfig $config) {}
        public function findForExam(array $user, string $examId, string $correlationId): array
        {
            $request = new Request(
                'POST',
                "/internal/psychometrics/exams/{$examId}/invalidated-students",
                [
                    'x-internal-service-token' => $this->config->internalServiceToken,
                    'x-correlation-id' => $correlationId,
                ],
                ['userId' => (string) ($user['id'] ?? ''), 'role' => (string) ($user['role'] ?? '')],
            );
            $response = $this->router->dispatch(
                $request,
                static fn (): ?array => null,
                fn (Request $internalRequest): bool => InternalServiceAuth::verifyRequest($internalRequest, $this->config),
            );
            if ($response['status'] !== 200 || !is_array($response['data']['studentIds'] ?? null)) {
                throw new ApiException(503, 'Integrity invalidation lookup integration failed.');
            }
            return $response['data']['studentIds'];
        }
    };
    $adaptiveResultsLookup = new class($assessment['router'], $config) implements AdaptiveResultsSnapshotLookup {
        public function __construct(private ExamHub\SharedKernel\Http\Router $router, private ServiceConfig $config) {}
        public function getForOwner(array $user, string $examId, string $correlationId): array
        {
            $response = $this->router->dispatch(
                new Request('POST', "/internal/psychometrics/exams/{$examId}/adaptive-results", [
                    'x-internal-service-token' => $this->config->internalServiceToken,
                    'x-correlation-id' => $correlationId,
                ], ['userId' => (string) ($user['id'] ?? ''), 'role' => (string) ($user['role'] ?? '')]),
                static fn (): ?array => null,
                fn (Request $request): bool => InternalServiceAuth::verifyRequest($request, $this->config),
            );
            if ($response['status'] !== 200 || !is_array($response['data']['exam'] ?? null)
                || !is_array($response['data']['sessions'] ?? null)) {
                throw new ApiException($response['status'] === 404 ? 404 : 503, 'Adaptive result snapshot integration failed.');
            }
            return $response['data'];
        }
    };
    $analytics = AnalyticsApplicationFactory::create($config, $appGateway, $invalidatedLookup, $adaptiveResultsLookup);

    // Login as teacher & student
    $teacherLogin = $identity['router']->dispatch(
        new Request('POST', '/auth/login', [], ['email' => 'teacher@test.local', 'password' => 'Teacher123!']),
        static fn (): ?array => null,
    );
    if ($teacherLogin['status'] !== 200 || empty($teacherLogin['data']['token'])) {
        $failures[] = 'Seed teacher login failed against real MariaDB stored procedures.';
    }
    $teacherToken = (string) ($teacherLogin['data']['token'] ?? '');
    $teacherUser = $teacherLogin['data']['user'] ?? [];

    $studentLogin = $identity['router']->dispatch(
        new Request('POST', '/auth/login', [], ['email' => 'student@test.local', 'password' => 'Student123!']),
        static fn (): ?array => null,
    );
    $studentUser = $studentLogin['data']['user'] ?? [];

    // Create class, enroll student, create exam, start & submit attempt, record violation, query analytics!
    $classResp = $assessment['router']->dispatch(
        new Request('POST', '/classes', [], ['name' => 'CS101', 'subject' => 'CompSci']),
        static fn (): array => $teacherUser,
    );
    if ($classResp['status'] !== 201) {
        $failures[] = 'Class creation via sp_classes_create failed.';
    }
    $classId = (string) ($classResp['data']['id'] ?? '');

    $enrollResp = $assessment['router']->dispatch(
        new Request('POST', "/classes/{$classId}/enroll", [], ['studentId' => (string) $studentUser['id']]),
        static fn (): array => $teacherUser,
    );
    if ($enrollResp['status'] !== 200 || !in_array($studentUser['id'], $enrollResp['data']['studentIds'] ?? [], true)) {
        $failures[] = 'Student enrollment via sp_classes_enroll_student failed.';
    }

    $examResp = $assessment['router']->dispatch(
        new Request('POST', '/exams', [], [
            'title' => 'Final Exam',
            'description' => 'DB Compat Exam',
            'classId' => $classId,
            'duration' => 60,
            'totalMarks' => 10,
            'passingMarks' => 5,
            'startDate' => gmdate('Y-m-d H:i:s', time() - 300),
            'endDate' => gmdate('Y-m-d H:i:s', time() + 3600),
            'status' => 'published',
            'questions' => [
                ['id' => 'q-1', 'text' => 'Capital of France?', 'type' => 'mcq', 'topic' => 'Geo', 'marks' => 10, 'options' => ['Paris', 'Rome'], 'correctAnswer' => 'Paris'],
            ],
        ]),
        static fn (): array => $teacherUser,
    );
    if ($examResp['status'] !== 201) {
        $failures[] = 'Exam creation via sp_exams_create failed.';
    }
    $examId = (string) ($examResp['data']['id'] ?? '');
    $constructResp = $analytics['router']->dispatch(
        new Request('POST', '/psychometrics/constructs', [], [
            'constructKey' => 'compat-psychometric', 'displayName' => 'Compatibility psychometrics',
            'subject' => 'CompSci', 'description' => 'MariaDB API integration fixture',
        ]),
        static fn (): array => $teacherUser,
    );
    $apiConstructId = (string) ($constructResp['data']['id'] ?? '');
    $constructList = $analytics['router']->dispatch(
        new Request('GET', '/psychometrics/constructs', [], []),
        static fn (): array => $teacherUser,
    );
    $constructItems = $analytics['router']->dispatch(
        new Request('GET', "/psychometrics/constructs/{$apiConstructId}/items", [], []),
        static fn (): array => $teacherUser,
    );
    $insufficientCalibration = $analytics['router']->dispatch(
        new Request('POST', "/psychometrics/constructs/{$apiConstructId}/calibrations", [], ['examId' => $examId]),
        static fn (): array => $teacherUser,
    );
    if ($constructResp['status'] !== 201 || $constructList['status'] !== 200
        || !in_array($apiConstructId, array_column($constructList['data'] ?? [], 'id'), true)
        || $constructItems['status'] !== 200 || ($constructItems['data'] ?? null) !== []
        || $insufficientCalibration['status'] !== 422) {
        $failures[] = 'Owner-scoped psychometric construct and calibration feasibility endpoints failed.';
    }
    $datasetJson = json_encode([
        'itemIds' => ['calibration-fixture-item'],
        'revisionByItem' => ['calibration-fixture-item' => str_repeat('a', 64)],
        'responses' => [[1], [0]],
    ], JSON_THROW_ON_ERROR);
    $encryptedDataset = (new AesGcmCrypto($config->encryptionKey))->encrypt($datasetJson);
    if ($encryptedDataset === null) {
        throw new RuntimeException('Psychometric payload fixture could not be encrypted.');
    }
    $queuedCalibration = $appGateway->call('sp_psychometric_calibration_enqueue_with_payload', [
        '10000000-0000-4000-8000-000000000099', $apiConstructId, $teacherUser['id'], 'teacher', '2pl',
        hash('sha256', $datasetJson), json_encode(['fixture' => true], JSON_THROW_ON_ERROR), 2,
        $encryptedDataset['ciphertext'], $encryptedDataset['iv'], $encryptedDataset['tag'],
    ])[0] ?? null;
    $storedCiphertext = $appPdo->prepare('SELECT payload_ciphertext, payload_iv, payload_tag FROM psychometric_calibration_payloads WHERE calibration_run_id = ?');
    $storedCiphertext->execute(['10000000-0000-4000-8000-000000000099']);
    $storedPayload = $storedCiphertext->fetch(PDO::FETCH_ASSOC) ?: [];
    if (($queuedCalibration['model'] ?? '') !== '2pl'
        || !isset($storedPayload['payload_ciphertext'])
        || $storedPayload['payload_ciphertext'] === $datasetJson
        || (new AesGcmCrypto($config->encryptionKey))->decryptFromParts(
            $storedPayload['payload_ciphertext'] ?? null,
            $storedPayload['payload_iv'] ?? null,
            $storedPayload['payload_tag'] ?? null,
        ) !== $datasetJson) {
        $failures[] = 'Encrypted psychometric calibration dataset queue failed on MariaDB.';
    }
    $claimedCalibration = $appGateway->call('sp_psychometric_calibration_claim')[0] ?? null;
    $contendingGateway = new RoutineGateway(MysqlPdoFactory::create($dbHost, $dbPort, $appDb, $dbUser, $dbPass));
    $secondCalibrationClaim = $contendingGateway->call('sp_psychometric_calibration_claim')[0] ?? null;
    $appGateway->call('sp_psychometric_calibration_fail', [
        '10000000-0000-4000-8000-000000000099', 'compatibility_test_complete',
    ]);
    $payloadAfterFailure = $appPdo->prepare('SELECT COUNT(*) FROM psychometric_calibration_payloads WHERE calibration_run_id = ?');
    $payloadAfterFailure->execute(['10000000-0000-4000-8000-000000000099']);
    if (($claimedCalibration['id'] ?? '') !== '10000000-0000-4000-8000-000000000099'
        || $secondCalibrationClaim !== null || (int) $payloadAfterFailure->fetchColumn() !== 0) {
        $failures[] = 'Leased calibration claim or terminal payload cleanup failed on MariaDB.';
    }
    $workerRunId = '10000000-0000-4000-8000-000000000098';
    $workerItemId = 'calibration-worker-fixture-item';
    $workerRevision = str_repeat('b', 64);
    $workerDatasetJson = json_encode([
        'itemIds' => [$workerItemId],
        'revisionByItem' => [$workerItemId => $workerRevision],
        'responses' => [[1], [0]],
    ], JSON_THROW_ON_ERROR);
    $workerEncryptedDataset = (new AesGcmCrypto($config->encryptionKey))->encrypt($workerDatasetJson);
    if ($workerEncryptedDataset === null) {
        throw new RuntimeException('Calibration worker integration fixture could not be encrypted.');
    }
    $appGateway->call('sp_psychometric_calibration_enqueue_with_payload', [
        $workerRunId, $apiConstructId, $teacherUser['id'], 'teacher', 'rasch',
        hash('sha256', $workerDatasetJson), json_encode([
            'minimumSampleSize' => 2, 'quadratureOrder' => 5,
            'revisionByItem' => [$workerItemId => $workerRevision],
        ], JSON_THROW_ON_ERROR), 2,
        $workerEncryptedDataset['ciphertext'], $workerEncryptedDataset['iv'], $workerEncryptedDataset['tag'],
    ]);
    $workerScriptPath = tempnam(sys_get_temp_dir(), 'examhub-calibration-fixture-');
    if (!is_string($workerScriptPath)) {
        throw new RuntimeException('Could not allocate a PHP calibration fixture process.');
    }
    try {
        file_put_contents($workerScriptPath, <<<'PHP'
<?php
$input = json_decode(stream_get_contents(STDIN), true, 512, JSON_THROW_ON_ERROR);
$items = [];
foreach ($input['itemIds'] as $itemId) {
    $items[] = [
        'itemId' => $itemId, 'difficulty' => 0.25, 'discrimination' => 1.0, 'guessing' => 0.0,
        'difficultyStandardError' => 0.2, 'discriminationStandardError' => null,
        'guessingStandardError' => null, 'validResponseCount' => 2, 'status' => 'provisional',
        'fitStatistics' => ['standardizedResidualMean' => 0.125, 'standardizedResidualRms' => 0.75],
    ];
}
echo json_encode([
    'model' => $input['model'], 'converged' => true, 'iterations' => 3,
    'convergenceDelta' => 0.000001, 'logLikelihood' => -1.25,
    'warnings' => [], 'items' => $items,
], JSON_THROW_ON_ERROR);
PHP);
        $workerProcessor = new CalibrationJobProcessor(
            $appGateway,
            new AesGcmCrypto($config->encryptionKey),
            new PythonCalibrationProcess([PHP_BINARY], $workerScriptPath),
        );
        $processedCalibration = $workerProcessor->processNext();
    } finally {
        @unlink($workerScriptPath);
    }
    $workerResultStatement = $appPdo->prepare(
        'SELECT r.status, r.failure_code AS failureCode, i.difficulty_b AS difficulty, i.difficulty_se AS difficultyStandardError, i.eligibility '
        . 'FROM psychometric_calibration_runs r LEFT JOIN psychometric_item_calibrations i ON i.calibration_run_id = r.id '
        . 'WHERE r.id = ?',
    );
    $workerResultStatement->execute([$workerRunId]);
    $workerResult = $workerResultStatement->fetch(PDO::FETCH_ASSOC) ?: [];
    $workerPayloadCheck = $appPdo->prepare('SELECT COUNT(*) FROM psychometric_calibration_payloads WHERE calibration_run_id = ?');
    $workerPayloadCheck->execute([$workerRunId]);
    $mappedWorkerResult = (new RoutinePsychometricRepository($appGateway))->getCalibration(
        $workerRunId,
        'teacher',
        (string) $teacherUser['id'],
    );
    if (($processedCalibration['status'] ?? '') !== 'converged'
        || ($workerResult['status'] ?? '') !== 'converged'
        || abs((float) ($workerResult['difficulty'] ?? 0.0) - 0.25) > 1e-12
        || abs((float) ($workerResult['difficultyStandardError'] ?? 0.0) - 0.2) > 1e-12
        || ($workerResult['eligibility'] ?? '') !== 'provisional'
        || (int) $workerPayloadCheck->fetchColumn() !== 0
        || !is_array($mappedWorkerResult['run']['diagnostics'] ?? null)
        || !is_array($mappedWorkerResult['items'][0]['parameterUncertainty'] ?? null)
        || !is_array($mappedWorkerResult['items'][0]['fitStatistics'] ?? null)
        || abs((float) ($mappedWorkerResult['items'][0]['fitStatistics']['standardizedResidualRms'] ?? 0.0) - 0.75) > 1e-12) {
        $failures[] = 'PHP worker result and terminal lifecycle did not persist against MariaDB: '
            . json_encode(['processed' => $processedCalibration, 'stored' => $workerResult], JSON_THROW_ON_ERROR);
    }

    $createLifecycleFixture = static function (string $runId, string $itemId, string $revision, int $validN) use (
        $appPdo,
        $apiConstructId,
        $teacherUser,
    ): void {
        $appPdo->prepare(
            'INSERT INTO psychometric_calibration_runs '
            . '(id, construct_id, requested_by, model, status, dataset_sha256, configuration_json, sample_size) '
            . 'VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
        )->execute([
            $runId,
            $apiConstructId,
            $teacherUser['id'],
            'rasch',
            'converged',
            hash('sha256', $runId),
            json_encode(['minimumSampleSize' => 200], JSON_THROW_ON_ERROR),
            200,
        ]);
        $appPdo->prepare(
            'INSERT INTO psychometric_item_calibrations '
            . '(calibration_run_id, item_id, item_revision_sha256, difficulty_b, discrimination_a, guessing_c, '
            . 'difficulty_se, valid_response_count, standard_error_json, fit_statistics_json, eligibility) '
            . 'VALUES (?, ?, ?, 0.25, 1.0, 0.0, 0.2, ?, JSON_OBJECT(\'difficulty\', 0.2), JSON_OBJECT(), \'provisional\')'
        )->execute([$runId, $itemId, $revision, $validN]);
    };

    $firstLifecycleRunId = '10000000-0000-4000-8000-000000000080';
    $secondLifecycleRunId = '10000000-0000-4000-8000-000000000081';
    $firstLifecycleItemId = 'lifecycle-item-first';
    $secondLifecycleItemId = 'lifecycle-item-second';
    $firstLifecycleRevision = str_repeat('1', 64);
    $secondLifecycleRevision = str_repeat('2', 64);
    $insufficientLifecycleRunId = '10000000-0000-4000-8000-000000000082';
    $insufficientLifecycleItemId = 'lifecycle-item-insufficient';
    $insufficientLifecycleRevision = str_repeat('3', 64);
    $createLifecycleFixture($firstLifecycleRunId, $firstLifecycleItemId, $firstLifecycleRevision, 200);
    $createLifecycleFixture($secondLifecycleRunId, $secondLifecycleItemId, $secondLifecycleRevision, 200);
    $createLifecycleFixture($insufficientLifecycleRunId, $insufficientLifecycleItemId, $insufficientLifecycleRevision, 199);
    $firstReview = $appGateway->call('sp_psychometric_calibration_item_review_for_user', [
        $firstLifecycleRunId,
        $firstLifecycleItemId,
        $firstLifecycleRevision,
        'eligible',
        'Reviewed item parameters and uncertainty.',
        'teacher',
        $teacherUser['id'],
    ])[0] ?? null;
    $secondReview = $appGateway->call('sp_psychometric_calibration_item_review_for_user', [
        $secondLifecycleRunId,
        $secondLifecycleItemId,
        $secondLifecycleRevision,
        'eligible',
        'Reviewed replacement calibration.',
        'teacher',
        $teacherUser['id'],
    ])[0] ?? null;
    $insufficientReview = $appGateway->call('sp_psychometric_calibration_item_review_for_user', [
        $insufficientLifecycleRunId,
        $insufficientLifecycleItemId,
        $insufficientLifecycleRevision,
        'eligible',
        'This item has too few observed responses.',
        'teacher',
        $teacherUser['id'],
    ])[0] ?? null;
    $insufficientActivation = $appGateway->call('sp_psychometric_calibration_activate_for_user', [
        $insufficientLifecycleRunId,
        'No items passed review.',
        'teacher',
        $teacherUser['id'],
    ])[0] ?? null;
    $firstActivation = $appGateway->call('sp_psychometric_calibration_activate_for_user', [
        $firstLifecycleRunId,
        'First run approved after item-level review.',
        'teacher',
        $teacherUser['id'],
    ])[0] ?? null;
    $secondActivation = $appGateway->call('sp_psychometric_calibration_activate_for_user', [
        $secondLifecycleRunId,
        'Second run approved after item-level review.',
        'teacher',
        $teacherUser['id'],
    ])[0] ?? null;
    $rollback = $appGateway->call('sp_psychometric_calibration_rollback_for_user', [
        $apiConstructId,
        'Revert to the previous reviewed version.',
        'teacher',
        $teacherUser['id'],
    ])[0] ?? null;
    $lifecycleConstruct = $appPdo->prepare(
        'SELECT active_calibration_run_id AS activeRunId, previous_calibration_run_id AS previousRunId '
        . 'FROM psychometric_constructs WHERE id = ?'
    );
    $lifecycleConstruct->execute([$apiConstructId]);
    $lifecyclePointer = $lifecycleConstruct->fetch(PDO::FETCH_ASSOC) ?: [];
    $lifecycleEventCount = $appPdo->prepare(
        'SELECT COUNT(*) FROM psychometric_calibration_lifecycle_events WHERE construct_id = ?'
    );
    $lifecycleEventCount->execute([$apiConstructId]);
    if (($firstReview['outcome'] ?? '') !== 'reviewed'
        || ($secondReview['outcome'] ?? '') !== 'reviewed'
        || ($insufficientReview['outcome'] ?? '') !== 'item_not_eligible'
        || ($insufficientActivation['outcome'] ?? '') !== 'no_eligible_items'
        || ($firstActivation['outcome'] ?? '') !== 'activated'
        || ($secondActivation['previousCalibrationRunId'] ?? '') !== $firstLifecycleRunId
        || ($rollback['outcome'] ?? '') !== 'rolled_back'
        || ($lifecyclePointer['activeRunId'] ?? '') !== $firstLifecycleRunId
        || ($lifecyclePointer['previousRunId'] ?? null) !== null
        || (int) $lifecycleEventCount->fetchColumn() !== 3) {
        $failures[] = 'Calibration review, activation, and rollback did not preserve version history transactionally.';
    }
    $unauthorizedReview = $appGateway->call('sp_psychometric_calibration_item_review_for_user', [
        $firstLifecycleRunId,
        $firstLifecycleItemId,
        $firstLifecycleRevision,
        'eligible',
        null,
        'teacher',
        '10000000-0000-4000-8000-000000000099',
    ])[0] ?? null;
    if (($unauthorizedReview['outcome'] ?? '') !== 'not_found') {
        $failures[] = 'Calibration item review exposed or modified another teacher’s construct.';
    }
    $routedReview = $analytics['router']->dispatch(
        new Request('PATCH', "/psychometrics/calibrations/{$firstLifecycleRunId}/items/{$firstLifecycleItemId}/lifecycle", [], [
            'revisionSha256' => $firstLifecycleRevision,
            'status' => 'eligible',
            'reviewNotes' => 'Reviewed through the teacher API.',
        ]),
        static fn (): array => $teacherUser,
    );
    $routedActivation = $analytics['router']->dispatch(
        new Request('POST', "/psychometrics/calibrations/{$secondLifecycleRunId}/activate", [], [
            'reviewNotes' => 'Activate through the teacher API.',
        ]),
        static fn (): array => $teacherUser,
    );
    $routedRollback = $analytics['router']->dispatch(
        new Request('POST', "/psychometrics/constructs/{$apiConstructId}/calibrations/rollback", [], [
            'reviewNotes' => 'Rollback through the teacher API.',
        ]),
        static fn (): array => $teacherUser,
    );
    $constructListAfterRollback = $analytics['router']->dispatch(
        new Request('GET', '/psychometrics/constructs', [], []),
        static fn (): array => $teacherUser,
    );
    $routedConstruct = array_values(array_filter(
        $constructListAfterRollback['data'] ?? [],
        static fn (array $construct): bool => ($construct['id'] ?? '') === $apiConstructId,
    ))[0] ?? [];
    if ($routedReview['status'] !== 200
        || ($routedReview['data']['eligibility'] ?? '') !== 'eligible'
        || $routedActivation['status'] !== 200
        || $routedRollback['status'] !== 200
        || ($routedRollback['data']['activeCalibrationRunId'] ?? '') !== $firstLifecycleRunId
        || ($routedConstruct['activeCalibrationRunId'] ?? '') !== $firstLifecycleRunId
        || ($routedConstruct['previousCalibrationRunId'] ?? null) !== null) {
        $failures[] = 'Owner-scoped calibration lifecycle routes or construct read models failed.';
    }
    $retireReviewedItem = $appGateway->call('sp_psychometric_calibration_item_review_for_user', [
        $firstLifecycleRunId,
        $firstLifecycleItemId,
        $firstLifecycleRevision,
        'retired',
        'Retired after review; a new content revision is required for future use.',
        'teacher',
        $teacherUser['id'],
    ])[0] ?? null;
    $reapproveRetiredItem = $appGateway->call('sp_psychometric_calibration_item_review_for_user', [
        $firstLifecycleRunId,
        $firstLifecycleItemId,
        $firstLifecycleRevision,
        'eligible',
        'Attempt to reuse the retired revision.',
        'teacher',
        $teacherUser['id'],
    ])[0] ?? null;
    if (($retireReviewedItem['outcome'] ?? '') !== 'reviewed'
        || ($reapproveRetiredItem['outcome'] ?? '') !== 'retired_item') {
        $failures[] = 'A retired item revision was allowed back into the production calibrated bank.';
    }

    $constructId = '10000000-0000-4000-8000-000000000001';
    $calibrationId = '10000000-0000-4000-8000-000000000002';
    $appPdo->prepare('INSERT INTO psychometric_constructs (id, owner_user_id, construct_key, display_name, subject, status) VALUES (?, ?, ?, ?, ?, ?)')
        ->execute([$constructId, $teacherUser['id'], 'compat-construct', 'Compatibility construct', 'Geo', 'active']);
    $appPdo->prepare('INSERT INTO psychometric_calibration_runs (id, construct_id, requested_by, model, status, dataset_sha256, configuration_json, sample_size) VALUES (?, ?, ?, ?, ?, ?, ?, ?)')
        ->execute([$calibrationId, $constructId, $teacherUser['id'], 'rasch', 'converged', str_repeat('e', 64), json_encode(['priorMean' => 0, 'priorStandardDeviation' => 1]), 20]);

    // A published adaptive session keeps its published item content after the live exam is edited.
    $snapshotQuestion = [
        'id' => 'q-snapshot', 'text' => 'Pinned original question?', 'type' => 'mcq', 'topic' => 'Geo',
        'marks' => 10, 'options' => ['Original answer', 'Distractor'], 'correctAnswer' => 'Original answer',
    ];
    $snapshotExamResp = $assessment['router']->dispatch(
        new Request('POST', '/exams', [], [
            'title' => 'Snapshot CAT Exam', 'description' => 'Published item bank snapshot test',
            'classId' => $classId, 'duration' => 60, 'totalMarks' => 10, 'passingMarks' => 5,
            'startDate' => gmdate('Y-m-d H:i:s', time() - 300),
            'endDate' => gmdate('Y-m-d H:i:s', time() + 3600), 'status' => 'published',
            'questions' => [$snapshotQuestion],
        ]),
        static fn (): array => $teacherUser,
    );
    $snapshotExamId = (string) ($snapshotExamResp['data']['id'] ?? '');
    $storedSnapshotQuestions = json_decode((string) $appPdo->query(
        "SELECT questions_json FROM exams WHERE id = " . $appPdo->quote($snapshotExamId),
    )->fetchColumn(), true, 512, JSON_THROW_ON_ERROR);
    $storedSnapshotQuestion = $storedSnapshotQuestions[0] ?? [];
    $snapshotRevision = hash('sha256', json_encode($storedSnapshotQuestion, JSON_THROW_ON_ERROR));
    $appPdo->prepare('INSERT INTO psychometric_item_calibrations (calibration_run_id, item_id, item_revision_sha256, difficulty_b, discrimination_a, valid_response_count, eligibility) VALUES (?, ?, ?, ?, ?, ?, ?)')
        ->execute([$calibrationId, 'q-snapshot', $snapshotRevision, 0.0, 1.0, 20, 'eligible']);
    $appPdo->prepare('INSERT INTO adaptive_exam_configurations (exam_id, construct_id, calibration_run_id, status, configuration_json) VALUES (?, ?, ?, ?, ?)')
        ->execute([$snapshotExamId, $constructId, $calibrationId, 'draft', json_encode([
            'durationSeconds' => 1800, 'abilityEstimator' => 'eap', 'priorMean' => 0, 'priorStandardDeviation' => 1,
            'minimumLength' => 1, 'maximumLength' => 2, 'maximumExposure' => 10,
        ], JSON_THROW_ON_ERROR)]);
    $publishedSnapshotConfig = $appGateway->call('sp_adaptive_exam_config_publish_for_teacher', [
        $snapshotExamId, 'teacher', (string) $teacherUser['id'], str_repeat('c', 64), json_encode(['feasible' => true], JSON_THROW_ON_ERROR),
    ])[0] ?? [];
    $snapshotSessionId = '10000000-0000-4000-8000-000000000005';
    $snapshotStart = (new RoutineAdaptiveSessionStartRepository($appGateway))->start(
        $snapshotSessionId,
        $snapshotExamId,
        (string) $studentUser['id'],
    );
    $changedQuestion = $storedSnapshotQuestion;
    $changedQuestion['text'] = 'Changed live question after publication?';
    $changedQuestion['options'] = ['Changed answer', 'Distractor'];
    $changedQuestion['correctAnswer'] = 'Changed answer';
    $appPdo->prepare('UPDATE exams SET questions_json = ? WHERE id = ?')->execute([
        json_encode([$changedQuestion], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        $snapshotExamId,
    ]);
    $snapshotRepository = new RoutineAdaptiveSessionRepository($appGateway);
    $snapshotSession = $snapshotRepository->findForStudent($snapshotSessionId, (string) $studentUser['id']);
    $snapshotClaim = $snapshotRepository->claimNextItem(
        $snapshotSessionId,
        (string) $studentUser['id'],
        (int) ($snapshotSession['version'] ?? -1),
        'q-snapshot',
        $snapshotRevision,
        'snapshot-test',
        10,
    );
    $snapshotSession = $snapshotRepository->findForStudent($snapshotSessionId, (string) $studentUser['id']);
    if (($snapshotExamResp['status'] ?? 0) !== 201 || ($publishedSnapshotConfig['status'] ?? '') !== 'published'
        || ($snapshotStart['state'] ?? '') !== 'active' || ($snapshotClaim['status'] ?? '') !== 'claimed'
        || ($snapshotSession['activeItem']['text'] ?? '') !== 'Pinned original question?'
        || ($snapshotSession['activeItem']['answerKey'] ?? '') !== 'Original answer') {
        $failures[] = 'Adaptive session did not preserve the published item-bank content after a live question edit.';
    }

    // Adaptive session read model and response transaction must run on the same MariaDB schema.
    $adaptiveSessionId = '10000000-0000-4000-8000-000000000003';
    $itemRevision = str_repeat('d', 64);
    $appPdo->prepare('INSERT INTO psychometric_item_calibrations (calibration_run_id, item_id, item_revision_sha256, difficulty_b, discrimination_a, valid_response_count, eligibility) VALUES (?, ?, ?, ?, ?, ?, ?)')
        ->execute([$calibrationId, 'q-1', $itemRevision, 0.0, 1.0, 20, 'eligible']);
    $appPdo->prepare('INSERT INTO adaptive_exam_sessions (id, exam_id, student_id, construct_id, calibration_run_id, item_bank_revision_sha256, configuration_json, state, ability_estimator, current_ability, posterior_variance, administered_count, active_item_id, item_sequence_json, content_state_json, exposure_decisions_json, deadline_ts) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')
        ->execute([$adaptiveSessionId, $examId, $studentUser['id'], $constructId, $calibrationId, str_repeat('f', 64), json_encode(['priorMean' => 0, 'priorStandardDeviation' => 1]), 'active', 'eap', 0.0, 1.0, 0, 'q-1', '[]', '{}', '{}', gmdate('Y-m-d H:i:s', time() + 3600)]);
    $adaptiveRepository = new RoutineAdaptiveSessionRepository($appGateway);
    $loadedAdaptiveSession = $adaptiveRepository->findForStudent($adaptiveSessionId, (string) $studentUser['id']);
    if (($loadedAdaptiveSession['activeItem']['answerKey'] ?? null) !== 'Paris') {
        $failures[] = 'Adaptive session repository did not privately resolve the active item snapshot.';
    }
    $exposureRepository = new RoutineItemExposureRepository($appGateway);
    $exposureRepository->registerEligible($adaptiveSessionId, $constructId, 'q-1', $itemRevision, 'default', 2);
    if (!$exposureRepository->reserve($adaptiveSessionId, $constructId, 'q-1', $itemRevision, 'default', 2)['reserved']) {
        $failures[] = 'Adaptive item exposure reservation failed below its hard cap.';
    }
    $adaptiveResponse = [
        'sessionId' => $adaptiveSessionId,
        'studentId' => (string) $studentUser['id'],
        'itemId' => 'q-1',
        'itemRevisionSha256' => $itemRevision,
        'exposureWindow' => 'default',
        'response' => 'Paris',
        'correct' => true,
        'idempotencyHash' => hash('sha256', 'adaptive-request-1'),
        'ability' => 0.25,
        'variance' => 0.6,
        'expectedVersion' => 0,
    ];
    if ($adaptiveRepository->recordResponse($adaptiveResponse)['status'] !== 'recorded'
        || $adaptiveRepository->recordResponse($adaptiveResponse)['status'] !== 'duplicate') {
        $failures[] = 'Adaptive response transaction was not idempotent in MariaDB.';
    }
    $staleAdaptiveResponse = $adaptiveResponse;
    $staleAdaptiveResponse['idempotencyHash'] = hash('sha256', 'adaptive-request-2');
    if ($adaptiveRepository->recordResponse($staleAdaptiveResponse)['status'] !== 'conflict') {
        $failures[] = 'Adaptive response transaction accepted a stale item replay.';
    }
    $exposureState = $appPdo->query("SELECT administrations, active_reservations FROM adaptive_item_exposure WHERE construct_id = '{$constructId}' AND item_id = 'q-1' AND exposure_window = 'default'")->fetch(PDO::FETCH_ASSOC);
    if ((int) ($exposureState['administrations'] ?? -1) !== 1 || (int) ($exposureState['active_reservations'] ?? -1) !== 0) {
        $failures[] = 'Adaptive response did not atomically finalize its exposure reservation.';
    }
    $adaptiveFinalizer = new AdaptiveFinalizationService(
        $adaptiveRepository,
        new RoutineAdaptiveFinalizationRepository($appGateway),
        new AdaptiveResultScorer(),
    );
    $appPdo->prepare(
        "UPDATE adaptive_exam_sessions SET configuration_json = JSON_SET(configuration_json, '$.resultReleasePolicy', 'immediate') WHERE id = ?"
    )->execute([$adaptiveSessionId]);
    $finalAdaptiveResult = $adaptiveFinalizer->finalize((string) $studentUser['id'], $adaptiveSessionId, [
        'stop' => true, 'valid' => true, 'reason' => 'maximum_length', 'precisionMet' => false,
    ]);
    if (($finalAdaptiveResult['status'] ?? '') !== 'finalized'
        || ($finalAdaptiveResult['result']['completionStatus'] ?? '') !== 'completed'
        || ($finalAdaptiveResult['result']['stoppingReason'] ?? '') !== 'maximum_length'
        || ($finalAdaptiveResult['result']['precisionMet'] ?? true) !== false
        || ($finalAdaptiveResult['resultReleased'] ?? false) !== true) {
        $failures[] = 'Adaptive finalization did not preserve the bounded stopping reason and precision status.';
    }
    $releaseAdaptiveResults = $assessment['router']->dispatch(
        new Request('POST', "/exams/{$examId}/adaptive-results/release", [], []),
        static fn (): array => $teacherUser,
    );
    $releasedAdaptiveResult = (new RoutineAdaptiveFinalizationRepository($appGateway))->getForStudent(
        $adaptiveSessionId,
        (string) $studentUser['id'],
    );
    $studentRecoveredResult = $assessment['router']->dispatch(
        new Request('GET', "/adaptive-sessions/{$adaptiveSessionId}/next", [], []),
        static fn (): array => $studentUser,
    );
    $unauthorizedAdaptiveRelease = $assessment['router']->dispatch(
        new Request('POST', "/exams/{$examId}/adaptive-results/release", [], []),
        static fn (): array => ['id' => '10000000-0000-4000-8000-000000000099', 'role' => 'teacher'],
    );
    if ($releaseAdaptiveResults['status'] !== 200
        || ($releaseAdaptiveResults['data']['releasedCount'] ?? 0) !== 1
        || ($releasedAdaptiveResult['resultReleased'] ?? false) !== true
        || $studentRecoveredResult['status'] !== 200
        || ($studentRecoveredResult['data']['resultReleased'] ?? false) !== true
        || ($studentRecoveredResult['data']['result']['stoppingReason'] ?? '') !== 'maximum_length'
        || $unauthorizedAdaptiveRelease['status'] !== 404) {
        $failures[] = 'Immediate result release, teacher approval, owner authorization, or student recovery failed.';
    }
    if ($adaptiveFinalizer->finalize((string) $studentUser['id'], $adaptiveSessionId, [
        'stop' => true, 'valid' => true, 'reason' => 'maximum_length', 'precisionMet' => false,
    ])['status'] !== 'duplicate') {
        $failures[] = 'Adaptive finalization retry was not idempotent.';
    }

    $adaptiveAuditEvent = [
        'eventId' => '50000000-0000-4000-8000-000000000001',
        'sessionId' => $adaptiveSessionId,
        'examId' => $examId,
        'studentId' => (string) $studentUser['id'],
        'eventType' => 'item_selected',
        'itemId' => 'q-1',
        'itemRevisionSha256' => $itemRevision,
        'details' => ['algorithm' => 'max_information', 'selectionScore' => 0.75],
    ];
    $auditDispatch = static fn (array $body): array => $integrity['router']->dispatch(
        new Request('POST', '/internal/adaptive-audit/events', [], $body),
        static fn (): ?array => null,
        static fn (): bool => true,
    );
    if ($auditDispatch($adaptiveAuditEvent)['status'] !== 202 || $auditDispatch($adaptiveAuditEvent)['status'] !== 202) {
        $failures[] = 'Adaptive integrity audit event was rejected or could not be retried.';
    }
    $auditTrail = $integrity['router']->dispatch(
        new Request('GET', "/internal/adaptive-audit/sessions/{$adaptiveSessionId}", [], []),
        static fn (): ?array => null,
        static fn (): bool => true,
    );
    $unauthorizedAudit = $integrity['router']->dispatch(
        new Request('POST', '/internal/adaptive-audit/events', [], $adaptiveAuditEvent),
        static fn (): ?array => null,
    );
    if ($auditTrail['status'] !== 200 || count($auditTrail['data'] ?? []) !== 1 || $unauthorizedAudit['status'] !== 403) {
        $failures[] = 'Adaptive audit trail listing or internal-only route authorization failed.';
    }

    $recoverableSessionId = '10000000-0000-4000-8000-000000000004';
    $recoverableExamResp = $assessment['router']->dispatch(
        new Request('POST', '/exams', [], [
            'title' => 'Recovery Exam', 'description' => 'Adaptive recovery fixture', 'classId' => $classId,
            'duration' => 60, 'totalMarks' => 10, 'passingMarks' => 5,
            'startDate' => gmdate('Y-m-d H:i:s', time() - 300),
            'endDate' => gmdate('Y-m-d H:i:s', time() + 3600), 'status' => 'published',
            'questions' => [['id' => 'recovery-q-1', 'text' => 'Capital of France?', 'type' => 'mcq', 'topic' => 'Geo', 'marks' => 10, 'options' => ['Paris', 'Rome'], 'correctAnswer' => 'Paris']],
        ]),
        static fn (): array => $teacherUser,
    );
    $recoverableExamId = (string) ($recoverableExamResp['data']['id'] ?? '');
    $recoverableQuestionsJson = $appPdo->prepare('SELECT questions_json FROM exams WHERE id = ?');
    $recoverableQuestionsJson->execute([$recoverableExamId]);
    $recoverableQuestions = json_decode((string) $recoverableQuestionsJson->fetchColumn(), true, 512, JSON_THROW_ON_ERROR);
    $recoverableItemRevision = hash('sha256', json_encode($recoverableQuestions[0], JSON_THROW_ON_ERROR));
    $appPdo->prepare('INSERT INTO psychometric_item_calibrations (calibration_run_id, item_id, item_revision_sha256, difficulty_b, discrimination_a, valid_response_count, eligibility) VALUES (?, ?, ?, ?, ?, ?, ?)')
        ->execute([$calibrationId, 'recovery-q-1', $recoverableItemRevision, 0.2, 1.0, 20, 'eligible']);
    $adaptiveConfigDraft = $assessment['router']->dispatch(
        new Request('PUT', "/exams/{$recoverableExamId}/adaptive-config", [], [
            'constructId' => $constructId, 'calibrationRunId' => $calibrationId,
            'minimumLength' => 1, 'maximumLength' => 1, 'durationSeconds' => 3600,
            'precisionTarget' => 0.25, 'maximumExposure' => 2,
            'topicQuotas' => ['Geo' => ['minimum' => 1, 'maximum' => 1]],
        ]),
        static fn (): array => $teacherUser,
    );
    $adaptiveConfigPublished = $assessment['router']->dispatch(
        new Request('POST', "/exams/{$recoverableExamId}/adaptive-config/publish", [], []),
        static fn (): array => $teacherUser,
    );
    $adaptiveStarted = $assessment['router']->dispatch(
        new Request('POST', '/adaptive-sessions/start', [], ['examId' => $recoverableExamId]),
        static fn (): array => $studentUser,
    );
    $adaptiveCatalog = $assessment['router']->dispatch(
        new Request('GET', '/adaptive-exams', [], []),
        static fn (): array => $studentUser,
    );
    $teacherAdaptiveCatalog = $assessment['router']->dispatch(
        new Request('GET', '/adaptive-exams', [], []),
        static fn (): array => $teacherUser,
    );
    $recoverableSessionId = (string) ($adaptiveStarted['data']['sessionId'] ?? '');
    $catalogExam = array_values(array_filter(
        $adaptiveCatalog['data'] ?? [],
        static fn (array $exam): bool => ($exam['id'] ?? '') === $recoverableExamId,
    ))[0] ?? [];
    if ($adaptiveConfigDraft['status'] !== 200 || $adaptiveConfigPublished['status'] !== 200
        || $adaptiveStarted['status'] !== 201 || $recoverableSessionId === ''
        || array_key_exists('currentAbility', $adaptiveStarted['data'] ?? [])
        || array_key_exists('posteriorVariance', $adaptiveStarted['data'] ?? [])
        || $adaptiveCatalog['status'] !== 200 || ($catalogExam['sessionId'] ?? '') !== $recoverableSessionId
        || isset($catalogExam['questions']) || isset($catalogExam['currentAbility'])
        || $teacherAdaptiveCatalog['status'] !== 403) {
        throw new RuntimeException('Adaptive publication, safe student discovery, or session initialization failed: '
            . json_encode([$adaptiveConfigDraft, $adaptiveConfigPublished, $adaptiveStarted, $adaptiveCatalog, $teacherAdaptiveCatalog], JSON_THROW_ON_ERROR));
    }
    $claim = $adaptiveRepository->claimNextItem($recoverableSessionId, (string) $studentUser['id'], 0, 'recovery-q-1', $recoverableItemRevision, 'default', 2);
    $claimRetry = $adaptiveRepository->claimNextItem($recoverableSessionId, (string) $studentUser['id'], 0, 'different-item', str_repeat('a', 64), 'default', 2);
    if (($claim['status'] ?? '') !== 'claimed' || ($claimRetry['status'] ?? '') !== 'resumed'
        || ($claimRetry['activeItemId'] ?? '') !== 'recovery-q-1') {
        $failures[] = 'Concurrent adaptive next-item calls did not converge on the single claimed question.';
    }
    $expiredResult = $adaptiveFinalizer->finalize((string) $studentUser['id'], $recoverableSessionId, [
        'stop' => true, 'valid' => false, 'reason' => 'time_limit', 'precisionMet' => false,
    ]);
    if (($expiredResult['result']['completionStatus'] ?? '') !== 'invalidated') {
        $failures[] = 'Time-expired adaptive session was not retained as invalidated.';
    }
    $adaptiveResultsReport = $analytics['router']->dispatch(
        new Request('GET', "/psychometrics/exams/{$recoverableExamId}/adaptive-results", [], []),
        static fn (): array => $teacherUser,
    );
    $adaptiveResultsAsStudent = $analytics['router']->dispatch(
        new Request('GET', "/psychometrics/exams/{$recoverableExamId}/adaptive-results", [], []),
        static fn (): array => $studentUser,
    );
    if ($adaptiveResultsReport['status'] !== 200
        || ($adaptiveResultsReport['data']['sessionCounts']['invalidated'] ?? 0) !== 1
        || ($adaptiveResultsReport['data']['results']['sampleSize'] ?? -1) !== 0
        || ($adaptiveResultsReport['data']['results']['stoppingReasons']['time_limit'] ?? 0) !== 1
        || $adaptiveResultsAsStudent['status'] !== 403
        || isset($adaptiveResultsReport['data']['studentId'])) {
        $failures[] = 'Analytics adaptive result aggregation, invalidated-attempt handling, or authorization failed.';
    }
    $releasedExposure = $appPdo->query("SELECT administrations, active_reservations FROM adaptive_item_exposure WHERE construct_id = '{$constructId}' AND item_id = 'q-1' AND exposure_window = 'default'")->fetch(PDO::FETCH_ASSOC);
    if ((int) ($releasedExposure['administrations'] ?? -1) !== 1 || (int) ($releasedExposure['active_reservations'] ?? -1) !== 0) {
        $failures[] = 'Finalizing an interrupted session did not release its outstanding exposure reservation.';
    }

    $startResp = $assessment['router']->dispatch(
        new Request('POST', '/results/start', [], ['examId' => $examId]),
        static fn (): array => $studentUser,
    );
    if ($startResp['status'] !== 201) {
        $failures[] = 'Attempt start via sp_results_start_attempt failed.';
    }
    $subId = (string) ($startResp['data']['id'] ?? '');

    $submitResp = $assessment['router']->dispatch(
        new Request('POST', '/results/submit', [], [
            'submissionId' => $subId,
            'examId' => $examId,
            'answers' => [['questionId' => 'q-1', 'answer' => 'Paris']],
            'questionTelemetry' => [['questionId' => 'q-1', 'timeSpentSeconds' => 15, 'visitCount' => 1, 'answerChangeCount' => 0]],
        ]),
        static fn (): array => $studentUser,
    );
    if ($submitResp['status'] !== 201 || ($submitResp['data']['totalScore'] ?? 0.0) !== 10.0) {
        $failures[] = 'Submission via sp_results_submit_started_attempt failed.';
    }

    // Integrity violation & case upsert against examhub_logs
    $violResp = $integrity['router']->dispatch(
        new Request('POST', "/exams/{$examId}/violations", [], ['type' => 'tab_switch', 'details' => 'Left tab']),
        static fn (): array => $studentUser,
    );
    if ($violResp['status'] !== 201) {
        $failures[] = 'Violation recording via sp_violation_create failed.';
    }
    $logPdo->prepare("INSERT INTO `{$logDb}`.violation_cases (id, exam_id, student_id, severity, outcome, reviewed_by) VALUES (?, ?, ?, ?, ?, ?)")
        ->execute(['60000000-0000-4000-8000-000000000001', $examId, $studentUser['id'], 'high', 'invalidated', $teacherUser['id']]);

    // Analytics report & question analytics against disposable DB
    $qaResp = $analytics['router']->dispatch(
        new Request('GET', '/reports/question-analytics', [], []),
        static fn (): array => $teacherUser,
    );
    if ($qaResp['status'] !== 200 || ($qaResp['data']['coverage']['totalSubmissions'] ?? 0) !== 1) {
        $failures[] = 'Question analytics read model against MariaDB failed.';
    }
    $classicalReport = $analytics['router']->dispatch(
        new Request('GET', "/psychometrics/exams/{$examId}/classical", [], []),
        static fn (): array => $teacherUser,
    );
    if ($classicalReport['status'] !== 200
        || ($classicalReport['data']['excludedInvalidatedAttemptCount'] ?? 0) !== 1
        || ($classicalReport['data']['usableAttemptCount'] ?? -1) !== 0) {
        $failures[] = 'Classical test report did not exclude the Integrity invalidation outcome.';
    }

    // Auth session idle timeout & revocation check
    if ($identity['authService']->authenticateFromToken($teacherToken) === null) {
        $failures[] = 'Active session verification via sp_auth_get_user_by_session failed.';
    }
    $identity['authService']->logout($teacherToken);
    if ($identity['authService']->authenticateFromToken($teacherToken) !== null) {
        $failures[] = 'Revoked session via sp_session_revoke still authenticated.';
    }
} finally {
    $serverPdo->exec("DROP DATABASE IF EXISTS `{$logDb}`");
    $serverPdo->exec("DROP DATABASE IF EXISTS `{$appDb}`");
}

if ($failures !== []) {
    fwrite(STDERR, implode("\n", $failures) . "\n");
    exit(1);
}

fwrite(STDOUT, "Database schema, stored procedure, and cross-service MariaDB compatibility tests passed.\n");
