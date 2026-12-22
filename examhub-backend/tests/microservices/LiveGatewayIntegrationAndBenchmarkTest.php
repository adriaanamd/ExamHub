<?php

declare(strict_types=1);

require_once __DIR__ . '/../../packages/shared-kernel/vendor/autoload.php';
require_once __DIR__ . '/../../services/identity/bootstrap/autoload.php';

use ExamHub\Identity\Bootstrap\IdentityApplicationFactory;
use ExamHub\SharedKernel\Config\Env;
use ExamHub\SharedKernel\Config\ServiceConfig;
use ExamHub\SharedKernel\Database\MysqlPdoFactory;
use ExamHub\SharedKernel\Database\RoutineGateway;
use ExamHub\SharedKernel\Database\SqlScriptRunner;

$failures = [];
$backendRoot = dirname(__DIR__, 2);

$dbHost = '127.0.0.1';
$dbPort = 3306;
$dbUser = 'root';
$dbPass = '';

$appDb = 'examhub_e2e_' . substr(md5((string) getmypid()), 0, 6);
$logDb = $appDb . '_logs';

$serverPdo = new PDO("mysql:host={$dbHost};port={$dbPort};charset=utf8mb4", $dbUser, $dbPass, [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
]);

$procs = [];

try {
    $serverPdo->exec("CREATE DATABASE `{$appDb}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    $serverPdo->exec("CREATE DATABASE `{$logDb}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");

    $appPdo = MysqlPdoFactory::create($dbHost, $dbPort, $appDb, $dbUser, $dbPass);
    $logPdo = MysqlPdoFactory::create($dbHost, $dbPort, $logDb, $dbUser, $dbPass);

    $appRunner = new SqlScriptRunner($appPdo);
    $appFiles = glob($backendRoot . '/database/app_*.sql') ?: [];
    sort($appFiles, SORT_STRING);
    foreach ($appFiles as $file) {
        $appRunner->runScript(SqlScriptRunner::retargetDatabase((string) file_get_contents($file), 'examhub', $appDb));
    }

    $logRunner = new SqlScriptRunner($logPdo);
    $logFiles = glob($backendRoot . '/database/logs_*.sql') ?: [];
    sort($logFiles, SORT_STRING);
    foreach ($logFiles as $file) {
        $sql = SqlScriptRunner::retargetDatabase((string) file_get_contents($file), 'examhub_logs', $logDb);
        $sql = SqlScriptRunner::retargetDatabase($sql, 'examhub', $appDb);
        $logRunner->runScript($sql);
    }

    // Seed core accounts in disposable DB
    $envPath = sys_get_temp_dir() . '/examhub_e2e_seed_' . uniqid('', true) . '.env';
    $sharedEnv = [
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
        'APP_JWT_SECRET=live-e2e-jwt-secret',
        'APP_ENCRYPTION_KEY=base64:RaP/ZRjHT7vR6WD2xM5S7ldg3rk0+m939M+FvNrO7ds=',
        'IDENTITY_SERVICE_URL=http://127.0.0.1:18001',
        'ASSESSMENT_SERVICE_URL=http://127.0.0.1:18002',
        'ANALYTICS_SERVICE_URL=http://127.0.0.1:18003',
        'INTEGRITY_SERVICE_URL=http://127.0.0.1:18004',
        'INTERNAL_SERVICE_TOKEN=live-e2e-internal-token',
        'AUTH_SESSION_MODE=rest',
        'CORS_ALLOW_ALL=true',
        'SEED_ADMIN_EMAIL=admin@e2e.local',
        'SEED_ADMIN_PASSWORD=Admin123!',
        'SEED_TEACHER_EMAIL=teacher@e2e.local',
        'SEED_TEACHER_PASSWORD=Teacher123!',
        'SEED_STUDENT_EMAIL=student@e2e.local',
        'SEED_STUDENT_PASSWORD=Student123!',
    ];
    file_put_contents($envPath, implode("\n", $sharedEnv));
    $seedConfig = ServiceConfig::fromEnv(new Env($envPath), 'seed');
    @unlink($envPath);
    IdentityApplicationFactory::create($seedConfig, new RoutineGateway($appPdo))['seedService']->bootstrap();

    // Put env vars into child process environment (cleanly without touching repo .env)
    foreach ($sharedEnv as $line) {
        putenv($line);
    }

    $services = [
        ['port' => 18001, 'script' => $backendRoot . '/services/identity/public/index.php', 'cwd' => $backendRoot . '/services/identity/public'],
        ['port' => 18002, 'script' => $backendRoot . '/services/assessment/public/index.php', 'cwd' => $backendRoot . '/services/assessment/public'],
        ['port' => 18003, 'script' => $backendRoot . '/services/analytics/public/index.php', 'cwd' => $backendRoot . '/services/analytics/public'],
        ['port' => 18004, 'script' => $backendRoot . '/services/integrity/public/index.php', 'cwd' => $backendRoot . '/services/integrity/public'],
        ['port' => 18081, 'script' => $backendRoot . '/gateway/local-router.php', 'cwd' => $backendRoot . '/gateway'],
    ];

    foreach ($services as $svc) {
        $cmd = sprintf('%s -S 127.0.0.1:%d -t %s %s', escapeshellarg(PHP_BINARY), $svc['port'], escapeshellarg($svc['cwd']), escapeshellarg($svc['script']));
        $nullOut = PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null';
        $proc = proc_open($cmd, [0 => ['file', $nullOut, 'r'], 1 => ['file', $nullOut, 'w'], 2 => ['file', $nullOut, 'w']], $pipes, $svc['cwd']);
        if (!is_resource($proc)) {
            throw new RuntimeException('Failed to start local server on port ' . $svc['port']);
        }
        $procs[] = $proc;
    }

    // Wait for gateway readiness
    $ready = false;
    for ($i = 0; $i < 30; $i++) {
        $res = httpCall('GET', 'http://127.0.0.1:18081/api/health');
        if ($res['status'] === 200) {
            $ready = true;
            break;
        }
        usleep(100000);
    }
    if (!$ready) {
        throw new RuntimeException('Local gateway did not become ready in time.');
    }

    // 1. Verify internal endpoint is blocked via gateway (403)
    $blocked = httpCall('POST', 'http://127.0.0.1:18081/api/internal/auth/introspect', null, ['token' => 'x']);
    if ($blocked['status'] !== 403) {
        $failures[] = 'Gateway must return 403 for /api/internal/* routes.';
    }

    // 2. Login admin, teacher, student via gateway -> Identity
    $adminLogin = httpCall('POST', 'http://127.0.0.1:18081/api/auth/login', null, ['email' => 'admin@e2e.local', 'password' => 'Admin123!']);
    $teacherLogin = httpCall('POST', 'http://127.0.0.1:18081/api/auth/login', null, ['email' => 'teacher@e2e.local', 'password' => 'Teacher123!']);
    $studentLogin = httpCall('POST', 'http://127.0.0.1:18081/api/auth/login', null, ['email' => 'student@e2e.local', 'password' => 'Student123!']);

    $adminTok = (string) ($adminLogin['body']['token'] ?? '');
    $teacherTok = (string) ($teacherLogin['body']['token'] ?? '');
    $studentTok = (string) ($studentLogin['body']['token'] ?? '');
    $studentId = (string) ($studentLogin['body']['user']['id'] ?? '');
    if ($adminTok === '' || $teacherTok === '' || $studentTok === '') {
        $failures[] = 'Live login via gateway failed.';
    }

    // 3. Create class + enroll student + create exam via gateway -> Assessment (uses Identity REST introspection!)
    $cls = httpCall('POST', 'http://127.0.0.1:18081/api/classes', $teacherTok, ['name' => 'Live101', 'subject' => 'Systems']);
    $classId = (string) ($cls['body']['id'] ?? '');
    $enroll = httpCall('POST', "http://127.0.0.1:18081/api/classes/{$classId}/enroll", $teacherTok, ['studentId' => $studentId]);
    if ($cls['status'] !== 201 || $enroll['status'] !== 200) {
        $failures[] = 'Live class create/enroll via gateway failed.';
    }

    $exam = httpCall('POST', 'http://127.0.0.1:18081/api/exams', $teacherTok, [
        'title' => 'Gateway Exam',
        'description' => 'Live E2E',
        'classId' => $classId,
        'duration' => 30,
        'totalMarks' => 10,
        'passingMarks' => 5,
        'startDate' => gmdate('Y-m-d H:i:s', time() - 60),
        'endDate' => gmdate('Y-m-d H:i:s', time() + 3600),
        'status' => 'published',
        'questions' => [['id' => 'q1', 'text' => '1+1?', 'type' => 'mcq', 'marks' => 10, 'options' => ['1', '2'], 'correctAnswer' => '2']],
    ]);
    $examId = (string) ($exam['body']['id'] ?? '');
    if ($exam['status'] !== 201) {
        $failures[] = 'Live exam creation via gateway failed.';
    }

    // 4. Student accommodation (Assessment calls Identity GET /internal/users/{id} over REST!)
    $acc = httpCall('PUT', "http://127.0.0.1:18081/api/exams/{$examId}/accommodations/{$studentId}", $teacherTok, ['extraTimeMinutes' => 10, 'attemptLimit' => 2]);
    if ($acc['status'] !== 200 || ($acc['body']['extraTimeMinutes'] ?? 0) !== 10) {
        $failures[] = 'Accommodation upsert across Assessment -> Identity REST failed.';
    }

    // 5. Violation route under /api/exams/{id}/violations -> Integrity
    $viol = httpCall('POST', "http://127.0.0.1:18081/api/exams/{$examId}/violations", $studentTok, ['type' => 'tab_switch', 'details' => 'live test']);
    if ($viol['status'] !== 201) {
        $failures[] = 'Violation POST through gateway failed to route to Integrity.';
    }

    // 6. Start & submit attempt -> Assessment
    $start = httpCall('POST', 'http://127.0.0.1:18081/api/results/start', $studentTok, ['examId' => $examId]);
    $subId = (string) ($start['body']['id'] ?? '');
    $submit = httpCall('POST', 'http://127.0.0.1:18081/api/results/submit', $studentTok, [
        'submissionId' => $subId,
        'examId' => $examId,
        'answers' => [['questionId' => 'q1', 'answer' => '2']],
    ]);
    if ($submit['status'] !== 201 || ($submit['body']['totalScore'] ?? 0) !== 10) {
        $failures[] = 'Live start/submit attempt via gateway failed.';
    }

    // 7. Analytics & Admin logs/violations split routing
    $qa = httpCall('GET', 'http://127.0.0.1:18081/api/reports/question-analytics', $teacherTok);
    $adminLogs = httpCall('GET', 'http://127.0.0.1:18081/api/admin/logs', $adminTok);
    $adminViolations = httpCall('GET', 'http://127.0.0.1:18081/api/admin/violations', $adminTok);
    $docsVerify = httpCall('GET', 'http://127.0.0.1:18081/api/docs/verify', $adminTok);
    if ($qa['status'] !== 200 || $adminLogs['status'] !== 200 || $adminViolations['status'] !== 200 || $docsVerify['status'] !== 200) {
        $failures[] = 'Analytics or Integrity admin routes failed through gateway.';
    }

    // 8. Benchmark representative endpoints (10 iterations each)
    $benchTargets = [
        'gateway_health' => ['GET', 'http://127.0.0.1:18081/api/health', null],
        'identity_profile' => ['GET', 'http://127.0.0.1:18081/api/users/profile', $studentTok],
        'assessment_exams_list' => ['GET', 'http://127.0.0.1:18081/api/exams', $studentTok],
        'analytics_summary' => ['GET', 'http://127.0.0.1:18081/api/data/summary', $adminTok],
    ];
    $timings = [];
    foreach ($benchTargets as $label => [$m, $u, $tok]) {
        $samples = [];
        for ($i = 0; $i < 10; $i++) {
            $t0 = hrtime(true);
            $r = httpCall($m, $u, $tok);
            $samples[] = (hrtime(true) - $t0) / 1e6;
            if ($r['status'] !== 200) {
                $failures[] = "Benchmark call {$label} returned HTTP {$r['status']}";
            }
        }
        sort($samples);
        $timings[$label] = [
            'avgMs' => round(array_sum($samples) / count($samples), 2),
            'p95Ms' => round($samples[(int) floor(0.95 * (count($samples) - 1))], 2),
        ];
    }

    fwrite(STDOUT, "Live Gateway Integration & Benchmark Results:\n" . json_encode($timings, JSON_PRETTY_PRINT) . "\n");
} finally {
    foreach ($procs as $proc) {
        if (is_resource($proc)) {
            $status = proc_get_status($proc);
            if (!empty($status['pid'])) {
                if (PHP_OS_FAMILY === 'Windows') {
                    exec(sprintf('taskkill /F /T /PID %d 2>NUL', (int) $status['pid']));
                } else {
                    proc_terminate($proc);
                }
            }
            proc_close($proc);
        }
    }
    $serverPdo->exec("DROP DATABASE IF EXISTS `{$logDb}`");
    $serverPdo->exec("DROP DATABASE IF EXISTS `{$appDb}`");
}

if ($failures !== []) {
    fwrite(STDERR, implode("\n", $failures) . "\n");
    exit(1);
}

fwrite(STDOUT, "Live 4-microservice + gateway end-to-end integration tests passed.\n");

/**
 * @param array<string, mixed>|null $json
 * @return array{status: int, body: array<string, mixed>}
 */
function httpCall(string $method, string $url, ?string $token = null, ?array $json = null): array
{
    $ch = curl_init($url);
    $headers = ['Accept: application/json', 'X-Correlation-Id: test-' . bin2hex(random_bytes(4))];
    if ($token !== null) {
        $headers[] = 'Authorization: Bearer ' . $token;
    }
    if ($json !== null) {
        $headers[] = 'Content-Type: application/json';
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($json));
    }
    curl_setopt($ch, CURLOPT_CUSTOMREQUEST, $method);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
    curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 3);
    curl_setopt($ch, CURLOPT_TIMEOUT, 10);
    $raw = curl_exec($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $decoded = is_string($raw) ? json_decode($raw, true) : [];
    return ['status' => $status, 'body' => is_array($decoded) ? $decoded : []];
}
