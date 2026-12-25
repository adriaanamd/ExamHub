<?php

declare(strict_types=1);

require_once __DIR__ . '/../bootstrap/autoload.php';

use ExamHub\Analytics\Modules\Psychometrics\Domain\HistoricalResponseMatrixBuilder;

$matrix = (new HistoricalResponseMatrixBuilder())->build(
    exams: [['id' => 'exam-1', 'questions' => [
        ['id' => 'q1', 'correctAnswer' => 'A', 'marks' => 1, 'topic' => 'Algebra'],
        ['id' => 'q2', 'correctAnswer' => 'B', 'marks' => 1],
    ]]],
    attempts: [
        ['id' => 'a1', 'examId' => 'exam-1', 'status' => 'submitted', 'answers' => [['questionId' => 'q1', 'answer' => 'A']]],
        ['id' => 'a2', 'examId' => 'exam-1', 'status' => 'in_progress', 'answers' => [['questionId' => 'q1', 'answer' => 'Z']]],
        ['id' => 'a3', 'examId' => 'exam-1', 'status' => 'graded', 'invalidated' => true, 'answers' => [['questionId' => 'q1', 'answer' => 'A']]],
    ],
);
$keys = array_keys($matrix['attempts'][0]['states']);
$actual = array_map(static fn (array $attempt): array => array_map(
    static fn (string $key): string => $attempt['states'][$key]['state'], $keys,
), $matrix['attempts']);
$expected = [
    ['observed_correct', 'omitted'],
    ['observed_incorrect', 'missing'],
    ['invalidated', 'invalidated'],
];
if ($actual !== $expected || count($matrix['items']) !== 2 || isset($matrix['attempts'][0]['studentId'])) {
    fwrite(STDERR, "Historical response matrix expectations failed.\n");
    exit(1);
}
fwrite(STDOUT, "Historical response matrix tests passed.\n");
