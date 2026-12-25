<?php

declare(strict_types=1);

require_once __DIR__ . '/../bootstrap/autoload.php';

use ExamHub\Analytics\Modules\Psychometrics\Application\AdaptiveResultsReportService;
use ExamHub\Analytics\Modules\Psychometrics\Application\AdaptiveResultsSnapshotLookup;
use ExamHub\SharedKernel\Support\ApiException;

$lookup = new class implements AdaptiveResultsSnapshotLookup {
    public array $calls = [];
    public function getForOwner(array $user, string $examId, string $correlationId): array
    {
        $this->calls[] = compact('user', 'examId', 'correlationId');
        return [
            'exam' => ['id' => $examId, 'title' => 'Adaptive Logic', 'className' => 'Class A', 'subject' => 'Logic'],
            'sessions' => [
                ['state' => 'active', 'completionStatus' => null],
                ['state' => 'completed', 'completionStatus' => 'completed', 'stoppingReason' => 'precision', 'rawPercentage' => 60.0, 'abilityEstimate' => 0.2, 'abilityStandardError' => 0.4, 'scaledScore' => 50.0, 'scaledStandardError' => 4.0, 'precisionMet' => true],
                ['state' => 'completed', 'completionStatus' => 'completed', 'stoppingReason' => 'maximum_length', 'rawPercentage' => 80.0, 'abilityEstimate' => 0.8, 'abilityStandardError' => 0.2, 'scaledScore' => 60.0, 'scaledStandardError' => 2.0, 'precisionMet' => false],
                ['state' => 'invalidated', 'completionStatus' => 'invalidated', 'stoppingReason' => 'time_limit', 'abilityEstimate' => 99.0, 'precisionMet' => false],
            ],
        ];
    }
};
$service = new AdaptiveResultsReportService($lookup);
$report = $service->getReport(['id' => 'teacher-1', 'role' => 'teacher'], 'exam-1', 'request-1');
$results = $report['results'] ?? [];
if (($report['sessionCounts'] ?? []) !== ['total' => 4, 'active' => 1, 'completed' => 2, 'invalidated' => 1, 'expired' => 0]
    || ($results['sampleSize'] ?? 0) !== 2 || abs((float) ($results['meanAbility'] ?? 0.0) - 0.5) > 1e-12
    || abs((float) ($results['meanRawPercentage'] ?? 0.0) - 70.0) > 1e-12
    || ($results['precisionMetCount'] ?? 0) !== 1
    || ($results['stoppingReasons']['time_limit'] ?? 0) !== 1
    || count($results['abilityDistribution']['bins'] ?? []) !== 2
    || str_contains(json_encode($report, JSON_THROW_ON_ERROR), 'studentId')) {
    fwrite(STDERR, "Adaptive results summary statistics or de-identification failed.\n");
    exit(1);
}
if (($lookup->calls[0]['correlationId'] ?? '') !== 'request-1') {
    fwrite(STDERR, "Adaptive results lookup lost its correlation id.\n");
    exit(1);
}

try {
    $service->getReport(['id' => 'student-1', 'role' => 'student'], 'exam-1', 'request-2');
    fwrite(STDERR, "Student was allowed to request the teacher adaptive results report.\n");
    exit(1);
} catch (ApiException $exception) {
    if ($exception->status !== 403) { throw $exception; }
}

fwrite(STDOUT, "Adaptive results report service tests passed.\n");
