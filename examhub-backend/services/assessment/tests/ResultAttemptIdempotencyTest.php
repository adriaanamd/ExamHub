<?php

declare(strict_types=1);

require_once __DIR__ . '/../bootstrap/autoload.php';

use ExamHub\Assessment\Modules\Accommodations\Application\StudentExamAccommodationService;
use ExamHub\Assessment\Modules\Accommodations\Domain\AccommodationRepository;
use ExamHub\Assessment\Modules\Accommodations\Domain\AttemptWindowPolicy;
use ExamHub\Assessment\Modules\Classes\Domain\ClassRepository;
use ExamHub\Assessment\Modules\Exams\Domain\ExamRepository;
use ExamHub\Assessment\Modules\Results\Application\ResultService;
use ExamHub\Assessment\Modules\Results\Domain\ResultRepository;
use ExamHub\Assessment\Shared\AssessmentRowMapper;
use ExamHub\Assessment\Shared\AssessmentRowMapperInterface;
use ExamHub\Contracts\Users\StudentDirectoryPort;
use ExamHub\SharedKernel\Events\DomainEventDispatcher;
use ExamHub\SharedKernel\Security\AesGcmCrypto;
use ExamHub\SharedKernel\Security\EncryptedFieldDecoder;
use ExamHub\SharedKernel\Support\ApiException;
use ExamHub\SharedKernel\Support\ValueNormalizer;

$failures = [];

$crypto = new AesGcmCrypto('0123456789abcdef0123456789abcdef');
$normalizer = new ValueNormalizer();
$mapper = new AssessmentRowMapper(new EncryptedFieldDecoder($crypto, $normalizer), $normalizer);
$policy = new AttemptWindowPolicy();
$events = new DomainEventDispatcher();

$examRow = [
    'id' => 'e-1',
    'title' => 'Midterm',
    'description' => 'Desc',
    'classId' => 'c-1',
    'teacherId' => 't-1',
    'duration' => 60,
    'totalMarks' => 10,
    'passingMarks' => 5,
    'startDate' => gmdate('Y-m-d H:i:s', time() - 3600),
    'endDate' => gmdate('Y-m-d H:i:s', time() + 3600),
    'status' => 'published',
    'questions' => json_encode([['id' => 'q-1', 'text' => '2+2?', 'type' => 'mcq', 'marks' => 10, 'options' => ['3', '4'], 'correctAnswer' => '4']]),
    'createdAt' => '2026-01-01',
];

$attempts = [];
$resultRepo = new class($examRow, $attempts) implements ResultRepository {
    public function __construct(private array $examRow, public array &$attempts) {}
    public function startAttempt(array $parameters): ?array
    {
        $row = [
            'id' => $parameters[0],
            'examId' => $parameters[1],
            'studentId' => $parameters[2],
            'attemptNo' => $parameters[3],
            'answers' => '[]',
            'startedAt' => $parameters[4],
            'allowedDurationMinutes' => $parameters[5],
            'effectiveWindowStartAt' => $parameters[6],
            'effectiveWindowEndAt' => $parameters[7],
            'status' => 'in_progress',
        ];
        $this->attempts[$parameters[0]] = $row;
        return $row;
    }
    public function submitStartedAttempt(array $parameters): ?array
    {
        $id = $parameters[0];
        $this->attempts[$id]['answers'] = $parameters[1];
        $this->attempts[$id]['totalScore'] = $parameters[2];
        $this->attempts[$id]['percentage'] = $parameters[3];
        $this->attempts[$id]['grade'] = $parameters[4];
        $this->attempts[$id]['submittedAt'] = $parameters[9];
        $this->attempts[$id]['gradedAt'] = $parameters[10];
        $this->attempts[$id]['status'] = $parameters[11];
        return $this->attempts[$id];
    }
    public function findByStudentForUser(string $studentId, string $role, string $userId): array { return array_values($this->attempts); }
    public function findByIdForUser(string $submissionId, string $role, string $userId): ?array { return $this->attempts[$submissionId] ?? null; }
    public function updateGrade(array $parameters): ?array { return null; }
    public function findExamForUser(string $examId, string $role, string $userId): ?array { return $this->examRow; }
    public function findByExamAndStudent(string $examId, string $studentId): array { return array_values($this->attempts); }
    public function updateStatus(string $submissionId, string $status, string $updatedAt): void {}
    public function deleteQuestionMetrics(string $submissionId): void {}
    public function upsertQuestionMetric(array $parameters): void {}
};

$accRepo = new class implements AccommodationRepository {
    public function findByExam(string $examId): array { return []; }
    public function findByExamAndStudent(string $examId, string $studentId): ?array { return null; }
    public function findByStudent(string $studentId): array { return []; }
    public function findAttemptCountsForStudent(string $studentId): array { return []; }
    public function upsert(array $parameters): ?array { return null; }
    public function delete(string $examId, string $studentId): void {}
};
$examRepo = new class($examRow) implements ExamRepository {
    public function __construct(private array $examRow) {}
    public function findForUser(string $role, string $userId): array { return [$this->examRow]; }
    public function findByIdForUser(string $examId, string $role, string $userId): ?array { return $this->examRow; }
    public function findById(string $examId): ?array { return $this->examRow; }
    public function create(array $parameters): ?array { return null; }
    public function update(array $parameters): ?array { return null; }
    public function delete(string $examId): void {}
};
$classRepo = new class implements ClassRepository {
    public function findAll(): array { return []; }
    public function findById(string $classId): ?array { return ['id' => $classId, 'studentIds' => ['s-1']]; }
    public function findByCode(string $code): ?array { return null; }
    public function create(array $parameters): void {}
    public function update(array $parameters): void {}
    public function delete(string $classId): void {}
    public function enrollStudent(string $classId, string $studentId): void {}
    public function removeStudent(string $classId, string $studentId): void {}
};
$dir = new class implements StudentDirectoryPort {
    public function findUserById(string $userId, string $correlationId = ''): ?array { return ['id' => $userId, 'name' => 'Stu', 'email' => 's@e.com', 'role' => 'student']; }
};

$accService = new StudentExamAccommodationService($accRepo, $examRepo, $classRepo, $dir, $crypto, $mapper, $normalizer, $policy);
$resultService = new ResultService($crypto, $mapper, $normalizer, $accService, $resultRepo, $policy, $events);

$student = ['id' => 's-1', 'role' => 'student'];
$firstStart = $resultService->startAttempt($student, ['id' => 'att-1', 'examId' => 'e-1']);
$idempotentRetry = $resultService->startAttempt($student, ['id' => 'att-1', 'examId' => 'e-1']);
if (($firstStart['id'] ?? '') !== 'att-1' || ($idempotentRetry['id'] ?? '') !== 'att-1') {
    $failures[] = 'Idempotent startAttempt retry with same id failed.';
}

try {
    $resultService->startAttempt($student, ['id' => 'att-2', 'examId' => 'e-1']);
    $failures[] = 'Starting a second concurrent attempt while one is in_progress must fail with 409.';
} catch (ApiException $e) {
    if ($e->status !== 409) {
        $failures[] = 'Concurrent attempt start should return 409.';
    }
}

$submitted = $resultService->submitResult($student, [
    'submissionId' => 'att-1',
    'examId' => 'e-1',
    'answers' => [['questionId' => 'q-1', 'answer' => '4']],
]);
if (($submitted['status'] ?? '') !== 'graded' || ($submitted['totalScore'] ?? 0.0) !== 10.0) {
    $failures[] = 'Auto-grading MCQ submission failed.';
}

try {
    $resultService->submitResult($student, [
        'submissionId' => 'att-1',
        'examId' => 'e-1',
        'answers' => [['questionId' => 'q-1', 'answer' => '3']],
    ]);
    $failures[] = 'Duplicate submission on already-graded attempt must fail with 409.';
} catch (ApiException $e) {
    if ($e->status !== 409) {
        $failures[] = 'Duplicate submission should return 409.';
    }
}

if (count($events->dispatchedEvents()) !== 1) {
    $failures[] = 'Expected 1 AttemptSubmitted event.';
}

if ($failures !== []) {
    fwrite(STDERR, implode("\n", $failures) . "\n");
    exit(1);
}

fwrite(STDOUT, "Assessment attempt idempotency and grading tests passed.\n");
