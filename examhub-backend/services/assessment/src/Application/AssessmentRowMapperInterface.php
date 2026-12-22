<?php

declare(strict_types=1);

namespace ExamHub\Assessment\Application;

interface AssessmentRowMapperInterface
{
    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    public function mapClassRow(array $row): array;

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    public function mapExamRow(array $row): array;

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    public function mapSubmissionRow(array $row): array;

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    public function mapAccommodationRow(array $row): array;
}
