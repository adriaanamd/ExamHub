<?php

declare(strict_types=1);

require_once __DIR__ . '/../bootstrap/autoload.php';

use ExamHub\Analytics\Modules\Psychometrics\Application\PsychometricService;
use ExamHub\Analytics\Modules\Psychometrics\Domain\PsychometricRepository;
use ExamHub\Analytics\Modules\Psychometrics\Domain\HistoricalResponseMatrixBuilder;
use ExamHub\SharedKernel\Support\ApiException;

$repository = new class implements PsychometricRepository {
    public array $queued = [];
    public array $attempts = [];
    public string $subject = 'Mathematics';
    public function listConstructs(string $role, string $userId): array { return []; }
    public function createConstruct(array $construct): ?array { return $construct; }
    public function findConstruct(string $constructId, string $role, string $userId): ?array { return ['id' => $constructId, 'subject' => $this->subject]; }
    public function getHistoricalExam(string $examId, string $role, string $userId): array
    {
        return [
            'exam' => ['id' => $examId, 'subject' => 'Mathematics', 'questions' => [
                ['id' => 'q1', 'correctAnswer' => 'A', 'marks' => 1, 'topic' => 'Algebra'],
            ]],
            'attempts' => $this->attempts,
        ];
    }
    public function enqueueCalibration(array $run): ?array { $this->queued = $run; return $run; }
    public function getCalibration(string $runId, string $role, string $userId): array { return ['run' => null, 'items' => []]; }
    public function listItems(string $constructId, string $role, string $userId): array { return []; }
};
$attempts = [];
for ($i = 0; $i < 200; $i++) {
    $attempts[] = ['id' => 'attempt-' . $i, 'examId' => 'exam-1', 'status' => 'submitted', 'answers' => [
        ['questionId' => 'q1', 'answer' => $i % 2 === 0 ? 'A' : 'B'],
    ]];
}
$repository->attempts = $attempts;
$service = new PsychometricService($repository, new HistoricalResponseMatrixBuilder());
$run = $service->enqueueCalibration(['id' => 'teacher-1', 'role' => 'teacher'], 'construct-1', ['examId' => 'exam-1']);
if (($run['model'] ?? '') !== 'rasch' || ($run['sampleSize'] ?? 0) !== 200
    || preg_match('/^[a-f0-9]{64}$/', (string) ($run['datasetSha256'] ?? '')) !== 1
    || str_contains((string) ($run['configurationJson'] ?? ''), 'attempt-0')) {
    fwrite(STDERR, "Calibration request did not record scoped provenance without storing student response rows.\n");
    exit(1);
}
try {
    $service->enqueueCalibration(['id' => 'teacher-1', 'role' => 'teacher'], 'construct-1', ['examId' => 'exam-1', 'model' => '2pl']);
    fwrite(STDERR, "Unsupported calibration model was queued.\n");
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

fwrite(STDOUT, "Psychometric API service tests passed.\n");
