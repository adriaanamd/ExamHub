<?php

declare(strict_types=1);

namespace ExamHub\Assessment\Modules\Adaptive\Infrastructure;

use ExamHub\Assessment\Modules\Adaptive\Domain\AdaptiveExamCatalogRepository;
use ExamHub\SharedKernel\Database\RoutineGateway;

final class RoutineAdaptiveExamCatalogRepository implements AdaptiveExamCatalogRepository
{
    public function __construct(private RoutineGateway $gateway)
    {
    }

    public function findPublishedForStudent(string $studentId): array
    {
        return $this->gateway->call('sp_adaptive_exams_get_for_student', [$studentId]);
    }
}
