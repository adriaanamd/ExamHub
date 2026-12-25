<?php

declare(strict_types=1);

namespace ExamHub\Analytics\Modules\Psychometrics\Domain;

final class HistoricalResponseMatrixBuilder
{
    /**
     * @param array<int, array<string, mixed>> $exams
     * @param array<int, array<string, mixed>> $attempts
     * @return array{items: array<int, array{examId: string, itemId: string, revision: string, topic: ?string}>, attempts: array<int, array{key: string, states: array<string, array{state: string, score: ?int}>}>, warnings: array<int, string>}
     */
    public function build(array $exams, array $attempts): array
    {
        $items = [];
        $questionsByExam = [];
        foreach ($exams as $exam) {
            $examId = trim((string) ($exam['id'] ?? ''));
            if ($examId === '') {
                continue;
            }
            $questions = $this->decodeRows($exam['questions'] ?? $exam['questionsJson'] ?? null);
            foreach ($questions as $question) {
                $itemId = trim((string) ($question['id'] ?? ''));
                if ($itemId === '') {
                    continue;
                }
                $key = $this->itemKey($examId, $itemId);
                $revisionSource = $question['revision'] ?? $question['updatedAt'] ?? json_encode($question, JSON_THROW_ON_ERROR);
                $items[$key] = [
                    'examId' => $examId,
                    'itemId' => $itemId,
                    'revision' => hash('sha256', (string) $revisionSource),
                    'topic' => $this->nullableString($question['topic'] ?? null),
                ];
                $questionsByExam[$examId][$itemId] = $question;
            }
        }

        $matrixAttempts = [];
        $warnings = [];
        foreach ($attempts as $attempt) {
            $examId = trim((string) ($attempt['examId'] ?? ''));
            $attemptId = trim((string) ($attempt['id'] ?? ''));
            if ($examId === '' || $attemptId === '' || !isset($questionsByExam[$examId])) {
                $warnings[] = 'Attempt omitted because its exam or identifier is unavailable.';
                continue;
            }

            $status = strtolower(trim((string) ($attempt['status'] ?? '')));
            $completed = in_array($status, ['submitted', 'graded'], true);
            $invalidated = ($attempt['invalidated'] ?? false) === true
                || strtolower((string) ($attempt['integrityOutcome'] ?? '')) === 'invalidated';
            $answers = $this->decodeRows($attempt['answers'] ?? $attempt['answersJson'] ?? null);
            $answerByItem = [];
            foreach ($answers as $answer) {
                $questionId = trim((string) ($answer['questionId'] ?? ''));
                if ($questionId !== '' && isset($questionsByExam[$examId][$questionId])) {
                    $answerByItem[$questionId] = $answer;
                }
            }

            $states = [];
            foreach ($questionsByExam[$examId] as $itemId => $question) {
                $key = $this->itemKey($examId, $itemId);
                if ($invalidated) {
                    $states[$key] = ['state' => 'invalidated', 'score' => null];
                } elseif (!isset($answerByItem[$itemId])) {
                    $states[$key] = ['state' => $completed ? 'omitted' : 'missing', 'score' => null];
                } else {
                    $score = $this->score($question, $answerByItem[$itemId]);
                    $states[$key] = [
                        'state' => $score === null ? 'unscorable' : ($score === 1 ? 'observed_correct' : 'observed_incorrect'),
                        'score' => $score,
                    ];
                }
            }
            $matrixAttempts[] = ['key' => hash('sha256', $attemptId), 'states' => $states];
        }

        return ['items' => array_values($items), 'attempts' => $matrixAttempts, 'warnings' => array_values(array_unique($warnings))];
    }

    /** @return array<int, array<string, mixed>> */
    private function decodeRows(mixed $value): array
    {
        if (is_string($value)) {
            $value = json_decode($value, true);
        }
        return is_array($value) ? array_values(array_filter($value, 'is_array')) : [];
    }

    /** @param array<string, mixed> $question @param array<string, mixed> $answer */
    private function score(array $question, array $answer): ?int
    {
        if (is_bool($answer['isCorrect'] ?? null)) {
            return $answer['isCorrect'] ? 1 : 0;
        }
        if (isset($question['correctAnswer'], $answer['answer'])
            && is_scalar($question['correctAnswer']) && is_scalar($answer['answer'])) {
            return trim((string) $answer['answer']) === trim((string) $question['correctAnswer']) ? 1 : 0;
        }
        if (is_numeric($answer['marksAwarded'] ?? null) && is_numeric($question['marks'] ?? null)) {
            $awarded = (float) $answer['marksAwarded'];
            $maximum = (float) $question['marks'];
            if ($maximum > 0 && ($awarded === 0.0 || $awarded === $maximum)) {
                return $awarded === $maximum ? 1 : 0;
            }
        }
        return null;
    }

    private function itemKey(string $examId, string $itemId): string
    {
        return hash('sha256', $examId . "\0" . $itemId);
    }

    private function nullableString(mixed $value): ?string
    {
        if (!is_scalar($value)) {
            return null;
        }
        $value = trim((string) $value);
        return $value === '' ? null : $value;
    }
}
