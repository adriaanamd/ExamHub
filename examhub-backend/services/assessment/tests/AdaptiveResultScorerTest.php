<?php

declare(strict_types=1);

require_once __DIR__ . '/../bootstrap/autoload.php';

use ExamHub\Assessment\Modules\Adaptive\Domain\AdaptiveResultScorer;

$scorer = new AdaptiveResultScorer();
$result = $scorer->score(
    [['correct' => true], ['correct' => false], ['correct' => true]],
    0.5,
    0.25,
    10.0,
    50.0,
    true,
    false,
);
if ($result['correctCount'] !== 2 || abs($result['rawPercentage'] - (200.0 / 3.0)) > 1.0e-10
    || $result['ability'] !== 0.5 || $result['scaledScore'] !== 55.0
    || $result['scaledStandardError'] !== 5.0 || $result['precisionMet'] !== false
    || array_key_exists('grade', $result)) {
    fwrite(STDERR, "Adaptive result did not distinguish raw performance, ability, and measurement uncertainty.\n");
    exit(1);
}
$invalid = $scorer->score([], -0.2, 0.49, 1.0, 0.0, false, false);
if ($invalid['rawPercentage'] !== null || $invalid['completionStatus'] !== 'invalidated') {
    fwrite(STDERR, "Invalidated empty session was reported as a zero-percent completed exam.\n");
    exit(1);
}

fwrite(STDOUT, "Adaptive result scoring tests passed.\n");
