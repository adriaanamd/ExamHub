<?php

declare(strict_types=1);

require_once __DIR__ . '/../bootstrap/autoload.php';

use ExamHub\Analytics\Modules\Reports\Domain\QuestionAnalyticsCalculator;

$failures = [];

$calculator = new QuestionAnalyticsCalculator();
$report = $calculator->calculate(
    authUser: ['id' => 't-1', 'role' => 'teacher'],
    exams: [
        [
            'id' => 'e-1',
            'title' => 'Midterm',
            'classId' => 'c-1',
            'teacherId' => 't-1',
            'questions' => [
                ['id' => 'q-1', 'text' => '2+2?', 'type' => 'mcq', 'topic' => 'Arithmetic', 'marks' => 5, 'correctAnswer' => '4'],
            ],
        ],
        [
            'id' => 'e-other',
            'title' => 'Other Teacher Exam',
            'classId' => 'c-2',
            'teacherId' => 't-other',
            'questions' => [
                ['id' => 'q-2', 'text' => 'Hidden', 'type' => 'mcq', 'topic' => 'Other', 'marks' => 5, 'correctAnswer' => 'A'],
            ],
        ],
    ],
    classes: [['id' => 'c-1', 'name' => 'Math 101']],
    submissions: [
        [
            'id' => 'sub-1',
            'examId' => 'e-1',
            'answers' => [
                ['questionId' => 'q-1', 'answer' => '4', 'marksAwarded' => 5],
            ],
        ],
        [
            'id' => 'sub-2',
            'examId' => 'e-1',
            'answers' => [
                ['questionId' => 'q-1', 'answer' => '3', 'marksAwarded' => 0],
            ],
        ],
    ],
    questionMetrics: [
        ['submissionId' => 'sub-1', 'examId' => 'e-1', 'questionId' => 'q-1', 'timeSpentSeconds' => 20, 'visitCount' => 1, 'answerChangeCount' => 0, 'topic' => 'Arithmetic'],
        ['submissionId' => 'sub-2', 'examId' => 'e-1', 'questionId' => 'q-1', 'timeSpentSeconds' => 40, 'visitCount' => 2, 'answerChangeCount' => 1, 'topic' => 'Arithmetic'],
    ],
);

if (($report['coverage']['totalQuestions'] ?? 0) !== 1) {
    $failures[] = 'Teacher scoping failed to exclude other teachers exams.';
}
if (($report['questions'][0]['averageScorePct'] ?? null) !== 50.0) {
    $failures[] = 'Question averageScorePct calculation mismatch.';
}
if (($report['questions'][0]['averageTimeSpentSeconds'] ?? null) !== 30) {
    $failures[] = 'Question averageTimeSpentSeconds calculation mismatch.';
}
if (($report['commonWrongAnswers'][0]['option'] ?? '') !== '3') {
    $failures[] = 'Common wrong answers did not capture option 3.';
}

if ($failures !== []) {
    fwrite(STDERR, implode("\n", $failures) . "\n");
    exit(1);
}

fwrite(STDOUT, "Analytics domain tests passed.\n");
