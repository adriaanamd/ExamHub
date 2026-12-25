<?php

declare(strict_types=1);

namespace ExamHub\Assessment\Modules\Adaptive\Domain;

interface AdaptiveExamCatalogRepository
{
    /** @return array<int, array<string, mixed>> Safe published exam metadata for one enrolled student. */
    public function findPublishedForStudent(string $studentId): array;
}
