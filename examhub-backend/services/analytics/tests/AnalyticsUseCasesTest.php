<?php

declare(strict_types=1);

require_once __DIR__ . '/../bootstrap/autoload.php';

use ExamHub\Analytics\Bootstrap\AnalyticsApplicationFactory;
use ExamHub\Analytics\Modules\Data\Application\DataService;
use ExamHub\Analytics\Modules\Data\Domain\DataReadRepository;
use ExamHub\Analytics\Modules\Docs\Application\ApiDocsVerificationService;
use ExamHub\Analytics\Modules\Reports\Application\ReportService;
use ExamHub\Analytics\Modules\Reports\Domain\QuestionAnalyticsCalculator;
use ExamHub\Analytics\Modules\Reports\Domain\ReportRepository;
use ExamHub\SharedKernel\Config\Env;
use ExamHub\SharedKernel\Config\ServiceConfig;
use ExamHub\SharedKernel\Database\RoutineGateway;
use ExamHub\SharedKernel\Http\Request;

$failures = [];

$docs = (new ApiDocsVerificationService())->verifyRequiredEndpoints();
if (($docs['summary']['required'] ?? 0) !== 13 || ($docs['summary']['missing'] ?? 1) !== 0) {
    $failures[] = 'ApiDocsVerificationService expected all 13 required endpoints to match GatewayRouteCatalog.';
}

$mockDataRepo = new class implements DataReadRepository {
    public function getScopedAllData(string $role, string $userId): array
    {
        return ['users' => [], 'exams' => [], 'classes' => [], 'submissions' => []];
    }

    public function getScopedSummary(string $role, string $userId): array
    {
        return ['role' => $role, 'totalUsers' => 3, 'studentUsers' => 1, 'teacherUsers' => 1, 'adminUsers' => 1, 'totalExams' => 2, 'draftExams' => 1, 'publishedExams' => 1, 'completedExams' => 0, 'totalClasses' => 1, 'populatedClasses' => 1, 'emptyClasses' => 0, 'totalSubmissions' => 4, 'pendingSubmissions' => 1, 'gradedSubmissions' => 3, 'averageScore' => 88.5, 'passRate' => 100.0];
    }
};

$mockReportRepo = new class implements ReportRepository {
    public function getAdminExamsOverview(): array { return [['id' => 'e1', 'submissionCount' => 3]]; }
    public function getAdminResultsOverview(): array { return [['id' => 'r1', 'studentName' => 'Alice']]; }
    public function getExamPerformance(string $role, string $userId): array
    {
        return [['examId' => 'e1', 'examTitle' => 'Quiz', 'classId' => 'c1', 'className' => 'CS', 'totalSubmissions' => 2, 'averageScore' => 85.5, 'highestScore' => 90, 'lowestScore' => 81, 'passCount' => 2, 'failCount' => 0]];
    }
    public function getPassFail(string $role, string $userId): array
    {
        return [[['total' => 2, 'passed' => 2, 'failed' => 0, 'passRate' => 100.0]], [], []];
    }
    public function getScopedQuestionMetrics(string $role, string $userId): array { return []; }
};

$dataService = new DataService($mockDataRepo);
$reportService = new ReportService($mockReportRepo, $dataService, new QuestionAnalyticsCalculator());

$summary = $dataService->getSummary(['id' => 'a1', 'role' => 'admin']);
if (($summary['users']['total'] ?? 0) !== 3 || ($summary['submissions']['averageScore'] ?? 0.0) !== 88.5) {
    $failures[] = 'DataService::getSummary mapped values unexpectedly.';
}

$passFail = $reportService->getPassFailReport(['id' => 't1', 'role' => 'teacher']);
if (($passFail['overall']['passRate'] ?? 0.0) !== 100.0) {
    $failures[] = 'ReportService::getPassFailReport mapped values unexpectedly.';
}

$qa = $reportService->getQuestionAnalyticsReport(['id' => 't1', 'role' => 'teacher']);
if (!isset($qa['coverage'])) {
    $failures[] = 'ReportService::getQuestionAnalyticsReport missing coverage payload.';
}

// Verify Analytics routes including restored /reports/question-analytics
$envPath = sys_get_temp_dir() . '/examhub_ana_' . uniqid('', true) . '.env';
file_put_contents($envPath, "DB_HOST=127.0.0.1\nDB_NAME=examhub\nDB_USER=root\nAPP_JWT_SECRET=s\nAPP_ENCRYPTION_KEY=0123456789abcdef0123456789abcdef\n");
$config = ServiceConfig::fromEnv(new Env($envPath), 'analytics-service');
@unlink($envPath);

$dummyPdo = new PDO('sqlite::memory:');
$app = AnalyticsApplicationFactory::create($config, new RoutineGateway($dummyPdo));
$health = $app['router']->dispatch(new Request('GET', '/health', [], []), static fn (): ?array => null);
if ($health['status'] !== 200 || ($health['data']['service'] ?? '') !== 'analytics-service') {
    $failures[] = 'Analytics /health check failed.';
}

$unauthQa = $app['router']->dispatch(new Request('GET', '/reports/question-analytics', [], []), static fn (): ?array => null);
if ($unauthQa['status'] !== 401) {
    $failures[] = 'GET /reports/question-analytics must require authentication (401).';
}
$unauthClassical = $app['router']->dispatch(
    new Request('GET', '/psychometrics/exams/e1/classical', [], []),
    static fn (): ?array => null,
);
if ($unauthClassical['status'] !== 401) {
    $failures[] = 'GET /psychometrics/exams/:id/classical must require authentication (401).';
}
$unauthAdaptiveResults = $app['router']->dispatch(
    new Request('GET', '/psychometrics/exams/e1/adaptive-results', [], []),
    static fn (): ?array => null,
);
if ($unauthAdaptiveResults['status'] !== 401) {
    $failures[] = 'GET /psychometrics/exams/:id/adaptive-results must require authentication (401).';
}

if ($failures !== []) {
    fwrite(STDERR, implode("\n", $failures) . "\n");
    exit(1);
}

fwrite(STDOUT, "Analytics use-case and route tests passed.\n");
