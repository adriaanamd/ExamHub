<?php

declare(strict_types=1);

namespace ExamHub\Assessment\Modules\Adaptive\Infrastructure;

use ExamHub\Assessment\Modules\Adaptive\Domain\AdaptiveSessionStartRepository;
use ExamHub\SharedKernel\Database\RoutineGateway;

final class RoutineAdaptiveSessionStartRepository implements AdaptiveSessionStartRepository
{
    public function __construct(private RoutineGateway $gateway)
    {
    }

    public function start(string $sessionId, string $examId, string $studentId): ?array
    {
        $row = $this->gateway->call('sp_adaptive_session_start_for_student', [$sessionId, $examId, $studentId])[0] ?? null;
        return is_array($row) ? $row : null;
    }
}
