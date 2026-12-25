<?php

declare(strict_types=1);

require_once __DIR__ . '/../bootstrap/autoload.php';

use ExamHub\Assessment\Modules\Adaptive\Domain\ContentQuotaFeasibility;

$checker = new ContentQuotaFeasibility();
$items = [
    ['itemId' => 'a1', 'topic' => 'Algebra', 'eligible' => true],
    ['itemId' => 'a2', 'topic' => 'Algebra', 'eligible' => true],
    ['itemId' => 'g1', 'topic' => 'Geometry', 'eligible' => true],
    ['itemId' => 'x', 'topic' => 'Geometry', 'eligible' => false],
];
$feasible = $checker->check($items, ['Algebra' => ['minimum' => 1, 'maximum' => 2]], ['a1'], [], 2, 3);
if (!$feasible['feasible']) {
    fwrite(STDERR, "Feasible adaptive blueprint was rejected.\n");
    exit(1);
}
$impossible = $checker->check($items, ['Chemistry' => ['minimum' => 1, 'maximum' => 2]], ['a1'], [], 2, 3);
if ($impossible['feasible'] || !in_array('topic_minimum_unreachable:Chemistry', $impossible['reasons'], true)) {
    fwrite(STDERR, "Unreachable topic requirement was silently accepted.\n");
    exit(1);
}
fwrite(STDOUT, "Content quota feasibility tests passed.\n");
