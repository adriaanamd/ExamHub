<?php

declare(strict_types=1);

require_once __DIR__ . '/../bootstrap/autoload.php';

use ExamHub\Integrity\Modules\Violations\Domain\ViolationOutcome;
use ExamHub\Integrity\Modules\Violations\Domain\ViolationSeverity;
use ExamHub\Integrity\Modules\Violations\Domain\ViolationType;
use ExamHub\SharedKernel\Support\ApiException;

$failures = [];

$type = ViolationType::normalize('unknown_event');
if ($type->value !== 'tab_switch') {
    $failures[] = 'Unknown violation type should normalize safely to tab_switch.';
}

$auto = ViolationType::normalize('auto_submitted');
if (!$auto->isAutoSubmitted()) {
    $failures[] = 'auto_submitted violation type should report isAutoSubmitted().';
}

try {
    ViolationSeverity::fromString('extreme');
    $failures[] = 'Invalid severity should raise ApiException.';
} catch (ApiException $e) {
    if ($e->status !== 422) {
        $failures[] = 'Invalid severity should return 422.';
    }
}

try {
    ViolationOutcome::fromString('forgiven');
    $failures[] = 'Invalid outcome should raise ApiException.';
} catch (ApiException $e) {
    if ($e->status !== 422) {
        $failures[] = 'Invalid outcome should return 422.';
    }
}

$validSeverity = ViolationSeverity::fromString('high');
$validOutcome = ViolationOutcome::fromString('score_penalized');
if ($validSeverity->value !== 'high' || $validOutcome->value !== 'score_penalized') {
    $failures[] = 'Valid severity/outcome failed to construct.';
}

if ($failures !== []) {
    fwrite(STDERR, implode("\n", $failures) . "\n");
    exit(1);
}

fwrite(STDOUT, "Integrity domain tests passed.\n");
