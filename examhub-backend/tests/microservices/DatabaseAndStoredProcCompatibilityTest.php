<?php

declare(strict_types=1);

require_once __DIR__ . '/../../packages/shared-kernel/vendor/autoload.php';
require_once __DIR__ . '/../../services/identity/bootstrap/autoload.php';
require_once __DIR__ . '/../../services/assessment/bootstrap/autoload.php';
require_once __DIR__ . '/../../services/analytics/bootstrap/autoload.php';
require_once __DIR__ . '/../../services/integrity/bootstrap/autoload.php';

use ExamHub\Analytics\Infrastructure\AnalyticsApplicationFactory;
use ExamHub\Assessment\Infrastructure\AssessmentApplicationFactory;
use ExamHub\Identity\Infrastructure\IdentityApplicationFactory;
use ExamHub\Integrity\Infrastructure\IntegrityApplicationFactory;
use ExamHub\SharedKernel\Config\Env;
use ExamHub\SharedKernel\Config\ServiceConfig;
use ExamHub\SharedKernel\Database\MysqlPdoFactory;
use ExamHub\SharedKernel\Database\RoutineGateway;
use ExamHub\SharedKernel\Database\SqlScriptRunner;
use ExamHub\SharedKernel\Http\Request;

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
    $analytics = AnalyticsApplicationFactory::create($config, $appGateway);
    $integrity = IntegrityApplicationFactory::create($config, $logGateway, $appGateway);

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

    // Analytics report & question analytics against disposable DB
    $qaResp = $analytics['router']->dispatch(
        new Request('GET', '/reports/question-analytics', [], []),
        static fn (): array => $teacherUser,
    );
    if ($qaResp['status'] !== 200 || ($qaResp['data']['coverage']['totalSubmissions'] ?? 0) !== 1) {
        $failures[] = 'Question analytics read model against MariaDB failed.';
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
