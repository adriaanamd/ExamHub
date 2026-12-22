<?php

declare(strict_types=1);

require_once __DIR__ . '/../bootstrap/autoload.php';

use ExamHub\Assessment\Modules\Accommodations\Domain\AttemptWindowPolicy;
use ExamHub\Assessment\Modules\Classes\Domain\Classroom;
use ExamHub\Assessment\Modules\Results\Domain\Submission;
use ExamHub\SharedKernel\Support\ApiException;

$failures = [];

$class = Classroom::fromArray([
    'id' => 'c-1',
    'name' => 'Algorithms',
    'subject' => 'CS',
    'teacherId' => 't-1',
    'studentIds' => ['s-1', 's-2'],
    'code' => 'ALG101',
]);
if (!$class->isOwnedByTeacher('t-1') || !$class->hasStudent('s-1') || $class->hasStudent('s-9')) {
    $failures[] = 'Classroom domain helpers failed.';
}

$policy = new AttemptWindowPolicy();
$merged = $policy->mergeExamPolicy(
    ['startDate' => '2026-01-01 08:00:00', 'endDate' => '2026-01-01 10:00:00', 'duration' => 60],
    ['extraTimeMinutes' => 30, 'attemptLimit' => 2, 'accessibilityPreferences' => ['highContrast' => true]],
);
if (($merged['allowedDurationMinutes'] ?? 0) !== 90 || ($merged['attemptLimit'] ?? 0) !== 2) {
    $failures[] = 'AttemptWindowPolicy failed to merge accommodation extra time and attempt limit.';
}

$policy->assertWithinAllowedWindow($merged, '2026-01-01 09:00:00');
try {
    $policy->assertWithinAllowedWindow($merged, '2026-01-01 11:00:00');
    $failures[] = 'Outside window should raise 409 ApiException.';
} catch (ApiException $e) {
    if ($e->status !== 409) {
        $failures[] = 'Expected 409 for outside exam window.';
    }
}

$attempt = ['startedAt' => '2026-01-01 09:00:00', 'allowedDurationMinutes' => 30, 'effectiveWindowEndAt' => '2026-01-01 10:00:00'];
if (!$policy->isAttemptStillOpen($attempt, '2026-01-01 09:30:00')) {
    $failures[] = 'Attempt should still be open at exact deadline.';
}
if ($policy->isAttemptStillOpen($attempt, '2026-01-01 09:30:01')) {
    $failures[] = 'Attempt should be closed 1s after duration deadline.';
}

$sub = Submission::fromArray(['id' => 'sub-1', 'status' => 'in_progress']);
if (!$sub->isInProgress()) {
    $failures[] = 'Submission::isInProgress failed.';
}

if ($failures !== []) {
    fwrite(STDERR, implode("\n", $failures) . "\n");
    exit(1);
}

fwrite(STDOUT, "Assessment domain tests passed.\n");
