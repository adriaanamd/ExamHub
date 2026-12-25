<?php

declare(strict_types=1);

namespace ExamHub\Analytics\Modules\Psychometrics\Application;

use ExamHub\Analytics\Modules\Psychometrics\Domain\ClassicalItemStatistics;
use ExamHub\Analytics\Modules\Psychometrics\Domain\ClassicalTestStatistics;
use ExamHub\Analytics\Modules\Psychometrics\Domain\DistractorAndCorrelationStatistics;
use ExamHub\Analytics\Modules\Psychometrics\Domain\HistoricalResponseMatrixBuilder;
use ExamHub\Analytics\Modules\Psychometrics\Domain\PsychometricRepository;
use ExamHub\SharedKernel\Support\ApiException;

final class ClassicalTestReportService
{
    public function __construct(
        private PsychometricRepository $repository,
        private HistoricalResponseMatrixBuilder $matrixBuilder,
        private ClassicalItemStatistics $itemStatistics,
        private ClassicalTestStatistics $testStatistics,
        private DistractorAndCorrelationStatistics $distractorStatistics,
    ) {
    }

    /** @param array<string, mixed> $user @return array<string, mixed> */
    public function getReport(
        array $user,
        string $examId,
        string $missingPolicy = 'exclude_attempt',
        float $groupFraction = 0.27,
        array $invalidatedStudentIds = [],
    ): array
    {
        $role = (string) ($user['role'] ?? '');
        $userId = (string) ($user['id'] ?? '');
        if (!in_array($role, ['admin', 'teacher'], true) || $userId === '') {
            throw new ApiException(403, 'Classical test reports require a teacher or admin account.');
        }
        if (trim($examId) === '') {
            throw new ApiException(422, 'An examination id is required.');
        }

        $history = $this->repository->getHistoricalExam($examId, $role, $userId);
        $exam = $history['exam'];
        if (!is_array($exam)) {
            throw new ApiException(404, 'Examination was not found for this owner.');
        }
        try {
            $invalidated = array_fill_keys($invalidatedStudentIds, true);
            $historicalAttempts = $history['attempts'];
            foreach ($historicalAttempts as &$attempt) {
                $studentId = trim((string) ($attempt['studentId'] ?? ''));
                if ($studentId !== '' && isset($invalidated[$studentId])) {
                    $attempt['integrityOutcome'] = 'invalidated';
                }
            }
            unset($attempt);
            $matrix = $this->matrixBuilder->build([$exam], $historicalAttempts);
            $matrixAttempts = [];
            $rawAttempts = [];
            foreach ($historicalAttempts as $attempt) {
                $attemptId = trim((string) ($attempt['id'] ?? ''));
                if ($attemptId !== '') {
                    $rawAttempts[hash('sha256', $attemptId)] = $attempt;
                }
            }
            foreach ($matrix['attempts'] as $attempt) {
                $states = $attempt['states'];
                $invalidated = false;
                foreach ($states as $state) {
                    if (($state['state'] ?? '') === 'invalidated') {
                        $invalidated = true;
                        break;
                    }
                }
                if (!$invalidated) {
                    $matrixAttempts[] = $attempt;
                }
            }
            $invalidatedCount = count($matrix['attempts']) - count($matrixAttempts);
            $testRows = [];
            foreach ($matrixAttempts as $attempt) {
                $row = [];
                foreach ($matrix['items'] as $item) {
                    $itemKey = hash('sha256', $item['examId'] . "\0" . $item['itemId']);
                    $state = $attempt['states'][$itemKey]['state'] ?? 'missing';
                    $row[$item['itemId']] = match ($state) {
                        'observed_correct' => 1,
                        'observed_incorrect' => 0,
                        default => null,
                    };
                }
                $testRows[] = $row;
            }
            $test = $this->testStatistics->calculate($testRows, $missingPolicy);
            $questions = $this->decodeRows($exam['questions'] ?? $exam['questionsJson'] ?? null);
            $itemsById = [];
            foreach ($matrix['items'] as $item) {
                $itemsById[$item['itemId']] = $item;
            }
            $items = [];
            foreach ($questions as $question) {
                $itemId = trim((string) ($question['id'] ?? ''));
                if ($itemId === '' || !isset($itemsById[$itemId])) {
                    continue;
                }
                $itemKey = hash('sha256', $examId . "\0" . $itemId);
                $responses = [];
                $distractorResponses = [];
                foreach ($matrixAttempts as $attempt) {
                    $state = $attempt['states'][$itemKey] ?? ['state' => 'missing'];
                    $totalScore = 0;
                    foreach ($attempt['states'] as $candidateState) {
                        if (($candidateState['state'] ?? '') === 'observed_correct') {
                            $totalScore++;
                        }
                    }
                    $observed = in_array($state['state'] ?? '', ['observed_correct', 'observed_incorrect'], true);
                    $correct = ($state['state'] ?? '') === 'observed_correct';
                    if ($observed) {
                        $responses[] = ['correct' => $correct, 'totalScore' => $totalScore];
                    }
                    $sourceAttempt = $rawAttempts[$attempt['key']] ?? [];
                    $answer = $this->findAnswer($sourceAttempt, $itemId);
                    $distractorResponses[] = [
                        'correct' => $observed ? $correct : null,
                        'totalScore' => $totalScore,
                        'option' => $this->answerValue($answer),
                    ];
                }
                $itemStats = $this->itemStatistics->calculate($responses, $groupFraction);
                $options = $this->options($question);
                if (strtolower((string) ($question['type'] ?? '')) !== 'mcq' || $options === []) {
                    foreach ($distractorResponses as &$response) {
                        $response['option'] = null;
                    }
                    unset($response);
                }
                $distractors = $this->distractorStatistics->calculate($distractorResponses, $options);
                $items[] = [
                    'itemId' => $itemId,
                    'questionText' => (string) ($question['text'] ?? ''),
                    'questionType' => (string) ($question['type'] ?? 'unknown'),
                    'topic' => $question['topic'] ?? null,
                    'validN' => $itemStats['validN'],
                    'difficulty' => $itemStats['difficulty'],
                    'difficultyConfidenceInterval95' => $this->wilsonInterval($itemStats['difficulty'], $itemStats['validN']),
                    'discrimination' => $itemStats['discrimination'],
                    'groupSize' => $itemStats['groupSize'],
                    'correctedPointBiserial' => $distractors['correctedPointBiserial'],
                    'omittedN' => $distractors['omittedN'],
                    'omissionRate' => $distractors['omissionRate'],
                    'distractors' => $distractors['options'],
                    'warning' => $itemStats['warning'],
                ];
            }
        } catch (\InvalidArgumentException $exception) {
            throw new ApiException(422, $exception->getMessage());
        }

        $warnings = $matrix['warnings'];
        if (is_string($test['warning']) && $test['warning'] !== '') {
            $warnings[] = $test['warning'];
        }
        foreach ($items as $item) {
            if (is_string($item['warning']) && $item['warning'] !== '') {
                $warnings[] = $item['itemId'] . ': ' . $item['warning'];
            }
        }
        return [
            'examId' => $examId,
            'attemptCount' => count($matrix['attempts']),
            'usableAttemptCount' => count($matrixAttempts),
            'excludedInvalidatedAttemptCount' => $invalidatedCount,
            'test' => $test,
            'items' => $items,
            'warnings' => array_values(array_unique($warnings)),
        ];
    }

    /** @return array<int, array<string, mixed>> */
    private function decodeRows(mixed $value): array
    {
        if (is_string($value)) {
            $value = json_decode($value, true);
        }
        return is_array($value) ? array_values(array_filter($value, 'is_array')) : [];
    }

    /** @param array<string, mixed> $attempt @return array<string, mixed>|null */
    private function findAnswer(array $attempt, string $itemId): ?array
    {
        $answers = $this->decodeRows($attempt['answers'] ?? $attempt['answersJson'] ?? null);
        foreach ($answers as $answer) {
            if ((string) ($answer['questionId'] ?? '') === $itemId) {
                return $answer;
            }
        }
        return null;
    }

    /** @param array<string, mixed>|null $answer */
    private function answerValue(?array $answer): ?string
    {
        if ($answer === null || !is_scalar($answer['answer'] ?? null)) {
            return null;
        }
        $value = trim((string) $answer['answer']);
        return $value === '' ? null : $value;
    }

    /** @param array<string, mixed> $question @return array<int, string> */
    private function options(array $question): array
    {
        $options = $question['options'] ?? [];
        if (!is_array($options)) {
            return [];
        }
        $values = [];
        foreach ($options as $option) {
            $value = is_scalar($option) ? (string) $option : (is_array($option) ? ($option['text'] ?? $option['label'] ?? $option['value'] ?? null) : null);
            if (is_scalar($value) && trim((string) $value) !== '') {
                $values[] = trim((string) $value);
            }
        }
        return $values;
    }

    /** @return array{lower: float, upper: float}|null */
    private function wilsonInterval(?float $proportion, int $sampleSize): ?array
    {
        if ($proportion === null || $sampleSize < 1 || !is_finite($proportion)) {
            return null;
        }
        $z = 1.959963984540054;
        $zSquared = $z * $z;
        $denominator = 1.0 + $zSquared / $sampleSize;
        $center = ($proportion + $zSquared / (2.0 * $sampleSize)) / $denominator;
        $margin = ($z / $denominator) * sqrt(
            ($proportion * (1.0 - $proportion) / $sampleSize)
            + ($zSquared / (4.0 * $sampleSize * $sampleSize)),
        );
        return ['lower' => max(0.0, $center - $margin), 'upper' => min(1.0, $center + $margin)];
    }
}
