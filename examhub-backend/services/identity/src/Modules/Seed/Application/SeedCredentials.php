<?php

declare(strict_types=1);

namespace ExamHub\Identity\Modules\Seed\Application;

final readonly class SeedCredentials
{
    public function __construct(
        public string $adminName,
        public string $adminEmail,
        public string $adminPassword,
        public ?string $adminDepartment,
        public string $teacherName,
        public string $teacherEmail,
        public string $teacherPassword,
        public ?string $teacherDepartment,
        public string $studentName,
        public string $studentEmail,
        public string $studentPassword,
        public ?string $studentDepartment,
    ) {
    }
}
