<?php

declare(strict_types=1);

require_once __DIR__ . '/../bootstrap/autoload.php';

use ExamHub\Assessment\Modules\Adaptive\Domain\AdaptiveStoppingPolicy;

$policy = new AdaptiveStoppingPolicy(5, 20, 0.3);
$precision = $policy->evaluate(7, 0.25, true, 1_000, 5_000, false);
if (!$precision['stop'] || $precision['reason'] !== 'precision' || !$precision['valid']) {
    fwrite(STDERR, "Precision stopping did not require and respect uncertainty plus coverage.\n");
    exit(1);
}
$maximum = $policy->evaluate(20, 0.8, true, 1_000, 5_000, false);
if (!$maximum['stop'] || $maximum['reason'] !== 'maximum_length' || $maximum['precisionMet']) {
    fwrite(STDERR, "Maximum length was incorrectly represented as precision success.\n");
    exit(1);
}
$time = $policy->evaluate(3, 1.0, false, 5_000, 5_000, false);
if (!$time['stop'] || $time['reason'] !== 'time_limit' || $time['valid']) {
    fwrite(STDERR, "Time termination did not retain its reason and flag unmet content coverage.\n");
    exit(1);
}
$exhaustion = $policy->evaluate(5, 0.7, true, 1_000, 5_000, true);
if (!$exhaustion['stop'] || $exhaustion['reason'] !== 'item_bank_exhausted' || $exhaustion['valid']) {
    fwrite(STDERR, "Default exhaustion handling did not invalidate a session that missed precision.\n");
    exit(1);
}
$classification = new AdaptiveStoppingPolicy(5, 20, 0.3, 'invalidate', 0.0, 1.96);
$classified = $classification->evaluate(6, 0.5, true, 1_000, 5_000, false, 1.1);
if (!$classified['stop'] || $classified['reason'] !== 'classification' || $classified['classification'] !== 'pass') {
    fwrite(STDERR, "Classification stopping did not require a separated uncertainty interval.\n");
    exit(1);
}

fwrite(STDOUT, "Adaptive stopping policy tests passed.\n");
