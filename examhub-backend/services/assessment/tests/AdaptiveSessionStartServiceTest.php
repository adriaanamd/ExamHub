<?php

declare(strict_types=1);

require_once __DIR__ . '/../bootstrap/autoload.php';

use ExamHub\Assessment\Modules\Adaptive\Application\AdaptiveSessionStartService;
use ExamHub\Assessment\Modules\Adaptive\Domain\AdaptiveSessionStartRepository;
use ExamHub\SharedKernel\Support\ApiException;

$repository = new class implements AdaptiveSessionStartRepository {
    public array $calls = [];
    public function start(string $sessionId, string $examId, string $studentId): ?array
    {
        $this->calls[] = compact('sessionId', 'examId', 'studentId');
        return ['sessionId' => $sessionId, 'examId' => $examId, 'studentId' => $studentId, 'state' => 'active', 'currentAbility' => 0.0];
    }
};
$service = new AdaptiveSessionStartService($repository);
$session = $service->start(['id' => 'student-1', 'role' => 'student'], 'exam-1');
if ($session['state'] !== 'active' || $repository->calls[0]['examId'] !== 'exam-1'
    || preg_match('/^[a-f0-9-]{36}$/', $repository->calls[0]['sessionId']) !== 1) {
    fwrite(STDERR, "Adaptive session start did not create a durable session identifier.\n");
    exit(1);
}
try {
    $service->start(['id' => 'teacher-1', 'role' => 'teacher'], 'exam-1');
    fwrite(STDERR, "Teacher was allowed to enter a student adaptive session.\n");
    exit(1);
} catch (ApiException $exception) {
    if ($exception->status !== 422) { throw $exception; }
}

fwrite(STDOUT, "Adaptive session start service tests passed.\n");
