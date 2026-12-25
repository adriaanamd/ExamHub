<?php

declare(strict_types=1);

require_once __DIR__ . '/../bootstrap/autoload.php';

use ExamHub\Assessment\Modules\Adaptive\Domain\AdaptiveExamConfiguration;

$config = new AdaptiveExamConfiguration(
    'exam-1', 'construct-1', 'max_information', 'eap', 10, 30, 0.3, 3600,
    ['Algebra' => ['minimum' => 3, 'maximum' => 12]], ['q-mandatory'], ['q-excluded'], 40,
);
if ($config->abilityEstimator !== 'eap' || $config->minimumLength !== 10
    || $config->resultReleasePolicy !== 'teacher_approval') {
    fwrite(STDERR, "Adaptive configuration defaults mismatch.\n");
    exit(1);
}
try {
    new AdaptiveExamConfiguration(
        'exam-1', 'construct-1', 'max_information', 'eap', 10, 30, 0.3, 3600,
        [], ['q1'], ['q1'], 40,
    );
    fwrite(STDERR, "Conflicting mandatory/excluded items were accepted.\n");
    exit(1);
} catch (InvalidArgumentException) {
}
try {
    new AdaptiveExamConfiguration(
        'exam-1', 'construct-1', 'max_information', 'eap', 1, 2, 0.3, 3600,
        [], [], [], 40, resultReleasePolicy: 'unknown',
    );
    fwrite(STDERR, "Unsupported adaptive result release policy was accepted.\n");
    exit(1);
} catch (InvalidArgumentException) {
}
fwrite(STDOUT, "Adaptive exam configuration tests passed.\n");
