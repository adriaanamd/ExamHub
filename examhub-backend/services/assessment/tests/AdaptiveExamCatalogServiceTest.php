<?php

declare(strict_types=1);

require_once __DIR__ . '/../bootstrap/autoload.php';

use ExamHub\Assessment\Modules\Adaptive\Application\AdaptiveExamCatalogService;
use ExamHub\Assessment\Modules\Adaptive\Domain\AdaptiveExamCatalogRepository;
use ExamHub\SharedKernel\Support\ApiException;

$repository = new class implements AdaptiveExamCatalogRepository {
    public array $studentIds = [];

    public function findPublishedForStudent(string $studentId): array
    {
        $this->studentIds[] = $studentId;
        return [[
            'id' => 'exam-1', 'title' => 'Adaptive Logic', 'classId' => 'class-1',
            'sessionId' => 'session-1', 'sessionState' => 'active',
            'questions' => [['correctAnswer' => 'Alpha']], 'currentAbility' => 1.4,
        ], ['title' => 'Invalid row without an identifier']];
    }
};
$service = new AdaptiveExamCatalogService($repository);
$exams = $service->listForStudent(['id' => 'student-1', 'role' => 'student']);
if (count($exams) !== 1 || $exams[0]['id'] !== 'exam-1'
    || $exams[0]['sessionState'] !== 'active'
    || isset($exams[0]['questions']) || isset($exams[0]['currentAbility'])
    || $repository->studentIds !== ['student-1']) {
    fwrite(STDERR, "Adaptive exam discovery did not return only scoped safe metadata.\n");
    exit(1);
}

try {
    $service->listForStudent(['id' => 'teacher-1', 'role' => 'teacher']);
    fwrite(STDERR, "A teacher was allowed to use student adaptive exam discovery.\n");
    exit(1);
} catch (ApiException $exception) {
    if ($exception->status !== 403) { throw $exception; }
}

fwrite(STDOUT, "Adaptive exam catalog service tests passed.\n");
