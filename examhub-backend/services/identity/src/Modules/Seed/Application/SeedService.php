<?php

declare(strict_types=1);

namespace ExamHub\Identity\Modules\Seed\Application;

use ExamHub\Identity\Modules\Seed\Domain\SeedRepository;
use ExamHub\SharedKernel\Security\AesGcmCrypto;
use ExamHub\SharedKernel\Security\PasswordHasher;
use ExamHub\SharedKernel\Support\ApiException;

final class SeedService
{
    private const ADMIN_ID = '11111111-1111-4111-8111-111111111111';
    private const TEACHER_ID = '22222222-2222-4222-8222-222222222222';
    private const STUDENT_ID = '33333333-3333-4333-8333-333333333333';

    public function __construct(
        private SeedCredentials $credentials,
        private SeedRepository $repository,
        private AesGcmCrypto $crypto,
        private PasswordHasher $passwordHasher,
    ) {
    }

    public function bootstrap(): void
    {
        if ($this->repository->hasAnyUsers()) {
            return;
        }

        if (!$this->hasSeedCredentialsConfigured()) {
            throw new ApiException(
                500,
                'Seed credentials are missing. Configure SEED_ADMIN_*, SEED_TEACHER_*, and SEED_STUDENT_* in environment.',
            );
        }

        $this->seedCoreAccounts();
    }

    public function reseedData(): void
    {
        if (!$this->hasSeedCredentialsConfigured()) {
            throw new ApiException(
                500,
                'Reseed is blocked because seed credentials are missing in environment.',
            );
        }

        $this->repository->resetAllData();
        $this->bootstrap();
    }

    private function seedCoreAccounts(): void
    {
        [$adminDepartmentCiphertext, $adminDepartmentIv, $adminDepartmentTag] = $this->crypto->encryptParams($this->credentials->adminDepartment);
        [$teacherDepartmentCiphertext, $teacherDepartmentIv, $teacherDepartmentTag] = $this->crypto->encryptParams($this->credentials->teacherDepartment);
        [$studentDepartmentCiphertext, $studentDepartmentIv, $studentDepartmentTag] = $this->crypto->encryptParams($this->credentials->studentDepartment);

        $this->repository->seedCoreAccounts([
            self::ADMIN_ID,
            $this->credentials->adminName,
            strtolower($this->credentials->adminEmail),
            $this->passwordHasher->hash($this->credentials->adminPassword),
            $adminDepartmentCiphertext,
            $adminDepartmentIv,
            $adminDepartmentTag,
            null,
            self::TEACHER_ID,
            $this->credentials->teacherName,
            strtolower($this->credentials->teacherEmail),
            $this->passwordHasher->hash($this->credentials->teacherPassword),
            $teacherDepartmentCiphertext,
            $teacherDepartmentIv,
            $teacherDepartmentTag,
            null,
            self::STUDENT_ID,
            $this->credentials->studentName,
            strtolower($this->credentials->studentEmail),
            $this->passwordHasher->hash($this->credentials->studentPassword),
            $studentDepartmentCiphertext,
            $studentDepartmentIv,
            $studentDepartmentTag,
            null,
            date('Y-m-d'),
        ]);
    }

    private function hasSeedCredentialsConfigured(): bool
    {
        return
            trim($this->credentials->adminEmail) !== '' &&
            trim($this->credentials->adminPassword) !== '' &&
            trim($this->credentials->teacherEmail) !== '' &&
            trim($this->credentials->teacherPassword) !== '' &&
            trim($this->credentials->studentEmail) !== '' &&
            trim($this->credentials->studentPassword) !== '';
    }
}
