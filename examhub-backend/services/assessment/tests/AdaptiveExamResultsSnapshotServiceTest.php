<?php

declare(strict_types=1);

require_once __DIR__ . '/../bootstrap/autoload.php';

use ExamHub\Assessment\Modules\Adaptive\Application\AdaptiveExamResultsSnapshotService;
use ExamHub\Assessment\Modules\Adaptive\Domain\AdaptiveExamResultsSnapshotRepository;
use ExamHub\SharedKernel\Support\ApiException;

$repository = new class implements AdaptiveExamResultsSnapshotRepository {
    public array $calls = [];
    public function findForOwner(string $examId, string $userId, string $role): array
    {
        $this->calls[] = compact('examId', 'userId', 'role');
        return [[
            'examId' => $examId, 'title' => 'Adaptive Exam', 'className' => 'Class A', 'subject' => 'Logic',
            'sessionState' => 'completed', 'completionStatus' => 'completed', 'stoppingReason' => 'precision',
            'administeredCount' => 8, 'correctCount' => 5, 'abilityEstimate' => 0.4,
            'studentId' => 'private-student-id', 'responses' => [['response' => 'private']],
        ]];
    }
    public function releaseCompletedResultsForOwner(string $examId, string $userId, string $role): array
    {
        $this->calls[] = compact('examId', 'userId', 'role');
        return ['outcome' => 'released', 'releasedCount' => 2];
    }
};
$service = new AdaptiveExamResultsSnapshotService($repository);
$snapshot = $service->getForOwner(['id' => 'teacher-1', 'role' => 'teacher'], 'exam-1');
if (($snapshot['exam']['title'] ?? '') !== 'Adaptive Exam' || count($snapshot['sessions'] ?? []) !== 1
    || ($snapshot['sessions'][0]['state'] ?? '') !== 'completed'
    || isset($snapshot['sessions'][0]['studentId']) || isset($snapshot['sessions'][0]['responses'])
    || $repository->calls !== [['examId' => 'exam-1', 'userId' => 'teacher-1', 'role' => 'teacher']]) {
    fwrite(STDERR, "Adaptive owner snapshot exposed private student data or ignored owner scope.\n");
    exit(1);
}
$released = $service->releaseForOwner(['id' => 'teacher-1', 'role' => 'teacher'], 'exam-1');
if (($released['releasedCount'] ?? 0) !== 2
    || $repository->calls[1] !== ['examId' => 'exam-1', 'userId' => 'teacher-1', 'role' => 'teacher']) {
    fwrite(STDERR, "Teacher result release did not preserve examination ownership.\n");
    exit(1);
}

foreach ([['id' => 'student-1', 'role' => 'student'], ['id' => '', 'role' => 'teacher']] as $user) {
    try {
        $service->getForOwner($user, 'exam-1');
        fwrite(STDERR, "An unauthorized identity was accepted for an adaptive owner snapshot.\n");
        exit(1);
    } catch (ApiException $exception) {
        if ($exception->status !== 403) { throw $exception; }
    }
}

fwrite(STDOUT, "Adaptive exam results snapshot service tests passed.\n");
