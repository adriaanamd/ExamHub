<?php

declare(strict_types=1);

require_once __DIR__ . '/../bootstrap/autoload.php';

use ExamHub\Assessment\Modules\Exams\Application\ExamPayloadValidator;
use ExamHub\SharedKernel\Support\ApiException;

$failures = [];
$validator = new ExamPayloadValidator();

$valid = $validator->validateAndBuild([
    'title' => 'Quiz 1',
    'description' => 'Chapter 1',
    'classId' => 'c-1',
    'duration' => 30,
    'totalMarks' => 10,
    'passingMarks' => 6,
    'startDate' => '2026-05-01 09:00:00',
    'endDate' => '2026-05-01 11:00:00',
    'status' => 'published',
    'questions' => [
        ['id' => 'q1', 'text' => '2+2?', 'type' => 'mcq', 'marks' => 10, 'options' => ['3', '4'], 'correctAnswer' => '4'],
    ],
]);
if (($valid['title'] ?? '') !== 'Quiz 1' || count($valid['questions']) !== 1) {
    $failures[] = 'Valid exam payload failed validation.';
}

try {
    $validator->validateAndBuild([
        'title' => 'Bad Exam',
        'description' => 'Desc',
        'classId' => 'c-1',
        'duration' => 30,
        'totalMarks' => 10,
        'passingMarks' => 15,
        'startDate' => '2026-05-01 09:00:00',
        'endDate' => '2026-05-01 11:00:00',
        'questions' => [['text' => 'Q', 'type' => 'essay', 'marks' => 10]],
    ]);
    $failures[] = 'passingMarks > totalMarks must fail.';
} catch (ApiException $e) {
    if ($e->status !== 422) {
        $failures[] = 'Expected 422 for passingMarks > totalMarks.';
    }
}

if ($failures !== []) {
    fwrite(STDERR, implode("\n", $failures) . "\n");
    exit(1);
}

fwrite(STDOUT, "Assessment exam validation tests passed.\n");
