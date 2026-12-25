<?php

declare(strict_types=1);

namespace ExamHub\Analytics\Modules\Psychometrics\Application;

interface InvalidatedStudentLookup
{
    /** @param array<string, mixed> $user @return array<int, string> */
    public function findForExam(array $user, string $examId, string $correlationId): array;
}
