<?php

declare(strict_types=1);

require_once __DIR__ . '/../bootstrap/autoload.php';

use ExamHub\Analytics\Modules\Psychometrics\Application\PsychometricService;
use ExamHub\Analytics\Modules\Psychometrics\Application\ClassicalTestReportService;
use ExamHub\Analytics\Modules\Psychometrics\Domain\ClassicalItemStatistics;
use ExamHub\Analytics\Modules\Psychometrics\Domain\ClassicalTestStatistics;
use ExamHub\Analytics\Modules\Psychometrics\Domain\DistractorAndCorrelationStatistics;
use ExamHub\Analytics\Modules\Psychometrics\Domain\PsychometricRepository;
use ExamHub\Analytics\Modules\Psychometrics\Domain\HistoricalResponseMatrixBuilder;
use ExamHub\SharedKernel\Support\ApiException;
use ExamHub\SharedKernel\Security\AesGcmCrypto;

$repository = new class implements PsychometricRepository {
    public array $queued = [];
    public array $attempts = [];
    public ?array $reviewOutcome = ['outcome' => 'reviewed'];
    public ?array $activationOutcome = ['outcome' => 'activated'];
    public ?array $rollbackOutcome = ['outcome' => 'rolled_back'];
    public array $exam = ['id' => 'exam-1', 'subject' => 'Mathematics', 'questions' => [
        ['id' => 'q1', 'correctAnswer' => 'A', 'marks' => 1, 'topic' => 'Algebra'],
    ]];
    public string $subject = 'Mathematics';
    public function listConstructs(string $role, string $userId): array { return []; }
    public function createConstruct(array $construct): ?array { return $construct; }
    public function findConstruct(string $constructId, string $role, string $userId): ?array { return ['id' => $constructId, 'subject' => $this->subject]; }
    public function getHistoricalExam(string $examId, string $role, string $userId): array
    {
        return [
            'exam' => $this->exam,
            'attempts' => $this->attempts,
        ];
    }
    public function enqueueCalibration(array $run): ?array { $this->queued = $run; return $run; }
    public function getCalibration(string $runId, string $role, string $userId): array { return ['run' => null, 'items' => []]; }
    public function listItems(string $constructId, string $role, string $userId): array { return []; }
    public function reviewCalibrationItem(array $review): ?array { return $this->reviewOutcome; }
    public function activateCalibration(string $runId, string $reviewNotes, string $role, string $userId): ?array { return $this->activationOutcome; }
    public function rollbackCalibration(string $constructId, string $reviewNotes, string $role, string $userId): ?array { return $this->rollbackOutcome; }
};
$attempts = [];
for ($i = 0; $i < 201; $i++) {
    $attempts[] = ['id' => 'attempt-' . $i, 'studentId' => 'student-' . $i, 'examId' => 'exam-1', 'status' => 'submitted', 'answers' => [
        ['questionId' => 'q1', 'answer' => $i % 2 === 0 ? 'A' : 'B'],
    ]];
}
$repository->attempts = $attempts;
$crypto = new AesGcmCrypto(str_repeat('k', 32));
$service = new PsychometricService($repository, new HistoricalResponseMatrixBuilder(), $crypto);
$run = $service->enqueueCalibration(['id' => 'teacher-1', 'role' => 'teacher'], 'construct-1', ['examId' => 'exam-1'], ['student-0']);
if (($run['model'] ?? '') !== 'rasch' || ($run['sampleSize'] ?? 0) !== 200
    || preg_match('/^[a-f0-9]{64}$/', (string) ($run['datasetSha256'] ?? '')) !== 1
    || str_contains((string) ($run['configurationJson'] ?? ''), 'attempt-0')
    || (json_decode((string) ($run['configurationJson'] ?? ''), true)['excludedInvalidatedAttemptCount'] ?? 0) !== 1
    || !is_string($run['payloadCiphertext'] ?? null)) {
    fwrite(STDERR, "Calibration request did not record scoped provenance with an encrypted response matrix.\n");
    exit(1);
}
$encryptedDataset = $crypto->decryptFromParts(
    $run['payloadCiphertext'] ?? null,
    $run['payloadIv'] ?? null,
    $run['payloadTag'] ?? null,
);
if (!is_string($encryptedDataset) || str_contains($encryptedDataset, 'attempt-0')
    || str_contains($encryptedDataset, 'student-') || !str_contains($encryptedDataset, '"responses"')
    || count(json_decode($encryptedDataset, true)['responses'] ?? []) !== 200) {
    fwrite(STDERR, "Calibration payload did not encrypt an anonymized response matrix.\n");
    exit(1);
}
$insufficientTwoPl = false;
try {
    $service->enqueueCalibration(['id' => 'teacher-1', 'role' => 'teacher'], 'construct-1', ['examId' => 'exam-1', 'model' => '2pl']);
} catch (ApiException $exception) {
    $insufficientTwoPl = $exception->status === 422;
}
if (!$insufficientTwoPl) {
    fwrite(STDERR, "2PL calibration did not enforce its higher operational sample safeguard.\n");
    exit(1);
}
$modelAttempts = [];
for ($i = 0; $i < 1000; $i++) {
    $modelAttempts[] = ['id' => 'model-attempt-' . $i, 'studentId' => 'model-student-' . $i, 'examId' => 'exam-1', 'status' => 'submitted', 'answers' => [
        ['questionId' => 'q1', 'answer' => $i % 2 === 0 ? 'A' : 'B'],
    ]];
}
$repository->attempts = array_slice($modelAttempts, 0, 500);
$twoPlRun = $service->enqueueCalibration(
    ['id' => 'teacher-1', 'role' => 'teacher'],
    'construct-1',
    ['examId' => 'exam-1', 'model' => '2pl'],
);
if (($twoPlRun['model'] ?? '') !== '2pl'
    || (json_decode((string) ($twoPlRun['configurationJson'] ?? ''), true)['minimumSampleSize'] ?? 0) !== 500) {
    fwrite(STDERR, "2PL calibration did not persist its configured sample safeguard.\n");
    exit(1);
}
$insufficientThreePl = false;
try {
    $service->enqueueCalibration(
        ['id' => 'teacher-1', 'role' => 'teacher'],
        'construct-1',
        ['examId' => 'exam-1', 'model' => '3pl'],
    );
} catch (ApiException $exception) {
    $insufficientThreePl = $exception->status === 422;
}
if (!$insufficientThreePl) {
    fwrite(STDERR, "3PL calibration did not enforce its higher operational sample safeguard.\n");
    exit(1);
}
$repository->attempts = $modelAttempts;
$threePlRun = $service->enqueueCalibration(
    ['id' => 'teacher-1', 'role' => 'teacher'],
    'construct-1',
    ['examId' => 'exam-1', 'model' => '3pl'],
);
if (($threePlRun['model'] ?? '') !== '3pl'
    || (json_decode((string) ($threePlRun['configurationJson'] ?? ''), true)['minimumSampleSize'] ?? 0) !== 1000) {
    fwrite(STDERR, "3PL calibration did not persist its configured sample safeguard.\n");
    exit(1);
}
$repository->exam = ['id' => 'exam-1', 'subject' => 'Mathematics', 'questions' => [
    ['id' => 'q1', 'text' => 'Choose A', 'type' => 'mcq', 'correctAnswer' => 'A', 'marks' => 1, 'topic' => 'Algebra', 'options' => ['A', 'B']],
    ['id' => 'q2', 'text' => 'Choose X', 'type' => 'mcq', 'correctAnswer' => 'X', 'marks' => 1, 'topic' => 'Geometry', 'options' => ['X', 'Y']],
]];
$repository->attempts = [
    ['id' => 'a1', 'studentId' => 'student-a1', 'examId' => 'exam-1', 'status' => 'graded', 'answers' => [['questionId' => 'q1', 'answer' => 'A'], ['questionId' => 'q2', 'answer' => 'X']]],
    ['id' => 'a2', 'studentId' => 'student-a2', 'examId' => 'exam-1', 'status' => 'submitted', 'answers' => [['questionId' => 'q1', 'answer' => 'A'], ['questionId' => 'q2', 'answer' => 'X']]],
    ['id' => 'a3', 'studentId' => 'student-a3', 'examId' => 'exam-1', 'status' => 'submitted', 'answers' => [['questionId' => 'q1', 'answer' => 'B'], ['questionId' => 'q2', 'answer' => 'X']]],
    ['id' => 'a4', 'studentId' => 'student-a4', 'examId' => 'exam-1', 'status' => 'submitted', 'answers' => [['questionId' => 'q1', 'answer' => 'B'], ['questionId' => 'q2', 'answer' => 'Y']]],
    ['id' => 'a5', 'studentId' => 'student-a5', 'examId' => 'exam-1', 'status' => 'submitted', 'answers' => [['questionId' => 'q1', 'answer' => 'A'], ['questionId' => 'q2', 'answer' => 'Y']]],
    ['id' => 'a6', 'studentId' => 'student-a6', 'examId' => 'exam-1', 'status' => 'submitted', 'answers' => [['questionId' => 'q1', 'answer' => 'A']]],
];
$classicalService = new ClassicalTestReportService(
    $repository,
    new HistoricalResponseMatrixBuilder(),
    new ClassicalItemStatistics(),
    new ClassicalTestStatistics(),
    new DistractorAndCorrelationStatistics(),
);
$classical = $classicalService->getReport(['id' => 'teacher-1', 'role' => 'teacher'], 'exam-1', invalidatedStudentIds: ['student-a5']);
$q1Report = $classical['items'][0] ?? [];
$q2Report = $classical['items'][1] ?? [];
if (($classical['usableAttemptCount'] ?? 0) !== 5 || ($classical['excludedInvalidatedAttemptCount'] ?? 0) !== 1
    || ($classical['test']['attemptN'] ?? 0) !== 4 || ($q1Report['validN'] ?? 0) !== 5
    || abs((float) ($q1Report['difficulty'] ?? 0.0) - 0.6) > 1e-12
    || abs((float) ($q1Report['discrimination'] ?? 0.0) - 1.0) > 1e-12
    || ($q2Report['omittedN'] ?? 0) !== 1 || ($q1Report['distractors'][0]['count'] ?? 0) !== 3) {
    fwrite(STDERR, "Classical report did not preserve item statistics, missing policy, distractors, or invalidation exclusion.\n");
    exit(1);
}
$classicalIncorrect = $classicalService->getReport(
    ['id' => 'teacher-1', 'role' => 'teacher'],
    'exam-1',
    missingPolicy: 'incorrect',
    invalidatedStudentIds: ['student-a5'],
);
if (($classicalIncorrect['test']['attemptN'] ?? 0) !== 5
    || ($classicalIncorrect['test']['missingPolicy'] ?? '') !== 'incorrect') {
    fwrite(STDERR, "Classical report did not apply the explicitly selected missing response policy.\n");
    exit(1);
}
try {
    $classicalService->getReport(['id' => 'student-1', 'role' => 'student'], 'exam-1');
    fwrite(STDERR, "Student was allowed to read a teacher-only psychometric report.\n");
    exit(1);
} catch (ApiException $exception) {
    if ($exception->status !== 403) { throw $exception; }
}
try {
    $classicalService->getReport(['id' => 'teacher-1', 'role' => 'teacher'], 'exam-1', missingPolicy: 'unknown');
    fwrite(STDERR, "Classical report accepted an unknown missing response policy.\n");
    exit(1);
} catch (ApiException $exception) {
    if ($exception->status !== 422) { throw $exception; }
}
$repository->exam = ['id' => 'exam-essay', 'subject' => 'Mathematics', 'questions' => [
    ['id' => 'essay-1', 'text' => 'Explain your reasoning.', 'type' => 'essay', 'topic' => 'Reasoning', 'marks' => 5],
]];
$repository->attempts = [[
    'id' => 'essay-attempt', 'studentId' => 'student-essay', 'examId' => 'exam-essay', 'status' => 'submitted',
    'answers' => [['questionId' => 'essay-1', 'answer' => 'A long written response']],
]];
$essayReport = $classicalService->getReport(['id' => 'teacher-1', 'role' => 'teacher'], 'exam-essay');
if (($essayReport['items'][0]['distractors'] ?? null) !== []) {
    fwrite(STDERR, "Free-response text was incorrectly exposed as a distractor option.\n");
    exit(1);
}
try {
    $service->enqueueCalibration(['id' => 'teacher-1', 'role' => 'teacher'], 'construct-1', ['examId' => 'exam-1', 'model' => 'unknown']);
    fwrite(STDERR, "Unknown calibration model was queued.\n");
    exit(1);
} catch (ApiException $exception) {
    if ($exception->status !== 422) {
        throw $exception;
    }
}
$repository->attempts = array_slice($attempts, 0, 199);
try {
    $service->enqueueCalibration(['id' => 'teacher-1', 'role' => 'teacher'], 'construct-1', ['examId' => 'exam-1']);
    fwrite(STDERR, "Calibration accepted fewer than its operational sample safeguard.\n");
    exit(1);
} catch (ApiException $exception) {
    if ($exception->status !== 422) {
        throw $exception;
    }
}

$reviewedLifecycleItem = $service->reviewCalibrationItem(
    ['id' => 'teacher-1', 'role' => 'teacher'],
    'run-review',
    'q1',
    ['revisionSha256' => str_repeat('a', 64), 'status' => 'eligible', 'reviewNotes' => 'Reviewed curves and uncertainty.'],
);
$activatedLifecycleRun = $service->activateCalibration(
    ['id' => 'teacher-1', 'role' => 'teacher'],
    'run-review',
    ['reviewNotes' => 'All production items reviewed.'],
);
$rolledBackLifecycleRun = $service->rollbackCalibration(
    ['id' => 'teacher-1', 'role' => 'teacher'],
    'construct-1',
    ['reviewNotes' => 'Restore prior reviewed run.'],
);
if (($reviewedLifecycleItem['outcome'] ?? '') !== 'reviewed'
    || ($activatedLifecycleRun['outcome'] ?? '') !== 'activated'
    || ($rolledBackLifecycleRun['outcome'] ?? '') !== 'rolled_back') {
    fwrite(STDERR, "Calibration item review, activation, or rollback did not pass its service boundary.\n");
    exit(1);
}
$repository->reviewOutcome = ['outcome' => 'item_not_eligible'];
$ineligibleReviewRejected = false;
try {
    $service->reviewCalibrationItem(
        ['id' => 'teacher-1', 'role' => 'teacher'],
        'run-review',
        'q1',
        ['revisionSha256' => str_repeat('a', 64), 'status' => 'eligible'],
    );
} catch (ApiException $exception) {
    $ineligibleReviewRejected = $exception->status === 422;
}
$repository->reviewOutcome = ['outcome' => 'retired_item'];
$retiredReviewRejected = false;
try {
    $service->reviewCalibrationItem(
        ['id' => 'teacher-1', 'role' => 'teacher'],
        'run-review',
        'q1',
        ['revisionSha256' => str_repeat('a', 64), 'status' => 'eligible'],
    );
} catch (ApiException $exception) {
    $retiredReviewRejected = $exception->status === 409;
}
$repository->rollbackOutcome = ['outcome' => 'no_previous_calibration'];
$missingRollbackRejected = false;
try {
    $service->rollbackCalibration(['id' => 'teacher-1', 'role' => 'teacher'], 'construct-1');
} catch (ApiException $exception) {
    $missingRollbackRejected = $exception->status === 409;
}
if (!$ineligibleReviewRejected || !$retiredReviewRejected || !$missingRollbackRejected) {
    fwrite(STDERR, "Calibration lifecycle service did not reject unsafe approval or unavailable rollback.\n");
    exit(1);
}

fwrite(STDOUT, "Psychometric API service tests passed.\n");
