<?php

declare(strict_types=1);

require_once __DIR__ . '/../bootstrap/autoload.php';

use ExamHub\Integrity\Bootstrap\IntegrityApplicationFactory;
use ExamHub\Integrity\Modules\Logging\Application\AuditLogService;
use ExamHub\Integrity\Modules\Logging\Application\LogRetentionService;
use ExamHub\Integrity\Modules\Logging\Application\RequestLogService;
use ExamHub\Integrity\Modules\Logging\Domain\LogRepository;
use ExamHub\Integrity\Modules\Violations\Application\ExamViolationService;
use ExamHub\Integrity\Modules\Violations\Application\ViolationCaseService;
use ExamHub\Integrity\Modules\Violations\Domain\ViolationCase;
use ExamHub\Integrity\Modules\Violations\Domain\ViolationCaseRepository;
use ExamHub\Integrity\Modules\Violations\Domain\ViolationRepository;
use ExamHub\Integrity\Modules\Violations\Domain\ViolationType;
use ExamHub\Integrity\Modules\Violations\Infrastructure\RoutineViolationRepository;
use ExamHub\SharedKernel\Config\Env;
use ExamHub\SharedKernel\Config\ServiceConfig;
use ExamHub\SharedKernel\Events\DomainEventDispatcher;
use ExamHub\SharedKernel\Http\Request;
use ExamHub\SharedKernel\Http\InternalServiceAuth;
use ExamHub\SharedKernel\Support\ApiException;

$failures = [];

// 1. Fail-open noncritical logging
$failingLogRepo = new class implements LogRepository {
    public function writeRequestLog(string $requestId, string $method, string $path, int $statusCode, int $durationMs, ?string $userId, ?string $role, ?string $ipAddress, ?string $userAgent, ?string $errorSummary): void
    {
        throw new RuntimeException('DB down');
    }
    public function writeAuditLog(string $requestId, string $method, string $path, ?string $routePattern, ?string $targetId, string $outcome, int $statusCode, int $durationMs, ?string $actorUserId, ?string $actorRole): void
    {
        throw new RuntimeException('DB down');
    }
    public function purgeOlderThanDays(int $retentionDays): void
    {
        throw new RuntimeException('DB down');
    }
};

(new RequestLogService($failingLogRepo))->write('req-1', 'GET', '/health', 200, 1, null, null, null, null, null);
(new AuditLogService($failingLogRepo))->writeHttpEvent('req-1', 'GET', '/health', '/health', [], 200, 1, null, null);
(new LogRetentionService($failingLogRepo, 90))->purge();

// 2. Fail-closed integrity-critical violation recording
$unavailableRepo = new RoutineViolationRepository(null);
try {
    (new ExamViolationService($unavailableRepo))->record('exam-1', 'stu-1', 'tab_switch', 'left tab');
    $failures[] = 'Integrity-critical violation recording must NOT silently succeed when DB is unavailable.';
} catch (ApiException $e) {
    if ($e->status !== 503) {
        $failures[] = 'Expected 503 when violation repository is unavailable.';
    }
}

// 3. Domain events emitted on violation & case upsert
$events = new DomainEventDispatcher();
$mockViolationRepo = new class implements ViolationRepository {
    public function record(string $examId, string $studentId, ViolationType $type, ?string $details): array
    {
        return ['id' => 'v1', 'examId' => $examId, 'studentId' => $studentId, 'type' => $type->value, 'details' => $details];
    }
    public function listByExam(string $examId): array { return []; }
};
$mockCaseRepo = new class implements ViolationCaseRepository {
    public function findByExam(string $examId): array { return []; }
    public function findByExamAndStudent(string $examId, string $studentId): array { return []; }
    public function findInvalidatedStudentIdsForOwner(string $examId, string $userId, string $role): array { return ['student-1']; }
    public function upsert(ViolationCase $case): array
    {
        return ['id' => $case->id, 'examId' => $case->examId, 'studentId' => $case->studentId, 'severity' => $case->severity->value, 'outcome' => $case->outcome->value];
    }
};

$vResult = (new ExamViolationService($mockViolationRepo, $events))->record('e1', 's1', 'window_blur', 'blur');
$cResult = (new ViolationCaseService($mockCaseRepo, $events))->upsert('e1', 's1', ['severity' => 'high', 'outcome' => 'warned'], 't1');
$invalidatedIds = (new ViolationCaseService($mockCaseRepo, $events))->getInvalidatedStudentIdsForOwner(
    '11111111-1111-4111-8111-111111111111', '22222222-2222-4222-8222-222222222222', 'teacher',
);
if (($vResult['type'] ?? '') !== 'window_blur' || ($cResult['outcome'] ?? '') !== 'warned') {
    $failures[] = 'Integrity use cases returned unexpected data.';
}
if ($invalidatedIds !== ['student-1']) {
    $failures[] = 'Integrity invalidation lookup did not return the owner-scoped student ids.';
}
if (count($events->dispatchedEvents()) !== 2) {
    $failures[] = 'Expected 2 domain events dispatched by integrity use cases.';
}

// 4. Router & internal token boundary test
$envPath = sys_get_temp_dir() . '/examhub_int_' . uniqid('', true) . '.env';
file_put_contents($envPath, "DB_HOST=127.0.0.1\nDB_NAME=examhub\nDB_USER=root\nAPP_JWT_SECRET=s\nAPP_ENCRYPTION_KEY=0123456789abcdef0123456789abcdef\nINTERNAL_SERVICE_TOKEN=int-secret\n");
$config = ServiceConfig::fromEnv(new Env($envPath), 'integrity-service');
@unlink($envPath);

$app = IntegrityApplicationFactory::create($config, null, null);
$health = $app['router']->dispatch(new Request('GET', '/health', [], []), static fn (): ?array => null);
if ($health['status'] !== 200 || ($health['data']['service'] ?? '') !== 'integrity-service') {
    $failures[] = 'Integrity /health check failed.';
}
$invalidLookupUnauthorized = $app['router']->dispatch(
    new Request('POST', '/internal/psychometrics/exams/11111111-1111-4111-8111-111111111111/invalidated-students', [], [
        'userId' => '22222222-2222-4222-8222-222222222222', 'role' => 'teacher',
    ]),
    static fn (): ?array => null,
    static fn (Request $request): bool => InternalServiceAuth::verifyRequest($request, $config),
);
if ($invalidLookupUnauthorized['status'] !== 403) {
    $failures[] = 'Integrity invalidation lookup was accessible without the internal service token.';
}

if ($failures !== []) {
    fwrite(STDERR, implode("\n", $failures) . "\n");
    exit(1);
}

fwrite(STDOUT, "Integrity use-case and routing tests passed.\n");
