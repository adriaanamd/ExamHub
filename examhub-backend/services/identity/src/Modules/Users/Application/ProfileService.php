<?php

declare(strict_types=1);

namespace ExamHub\Identity\Modules\Users\Application;

use ExamHub\Identity\Modules\Users\Domain\UserRepository;
use ExamHub\Identity\Shared\UserPayloadMapper;
use ExamHub\SharedKernel\Security\AesGcmCrypto;
use ExamHub\SharedKernel\Support\ApiException;
use ExamHub\SharedKernel\Support\ValueNormalizer;

final class ProfileService
{
    public function __construct(
        private UserRepository $repository,
        private AesGcmCrypto $crypto,
        private UserPayloadMapper $mapper,
        private ValueNormalizer $normalizer,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function getProfile(string $userId): array
    {
        $row = $this->repository->findById($userId);
        if (!is_array($row)) {
            throw new ApiException(404, 'User not found.');
        }

        return $this->mapper->mapUserRow($row);
    }

    /**
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    public function updateProfile(string $userId, array $payload): array
    {
        $existingRow = $this->repository->findById($userId);
        if (!is_array($existingRow)) {
            throw new ApiException(404, 'User not found.');
        }

        $existing = $this->mapper->mapUserRow($existingRow);
        $name = trim((string) ($payload['name'] ?? $existing['name']));
        if ($name === '') {
            throw new ApiException(422, 'name cannot be empty.');
        }

        $department = array_key_exists('department', $payload)
            ? $this->normalizer->nullableString($payload['department'])
            : ($existing['department'] ?? null);

        $phone = array_key_exists('phone', $payload)
            ? $this->normalizer->nullableString($payload['phone'])
            : ($existing['phone'] ?? null);

        $bio = array_key_exists('bio', $payload)
            ? $this->normalizer->nullableString($payload['bio'])
            : ($existing['bio'] ?? null);

        [$departmentCiphertext, $departmentIv, $departmentTag] = $this->crypto->encryptParams($department);
        [$phoneCiphertext, $phoneIv, $phoneTag] = $this->crypto->encryptParams($phone);
        [$bioCiphertext, $bioIv, $bioTag] = $this->crypto->encryptParams($bio);

        $row = $this->repository->updateProfile([
            $userId,
            $name,
            $departmentCiphertext,
            $departmentIv,
            $departmentTag,
            null,
            $phoneCiphertext,
            $phoneIv,
            $phoneTag,
            null,
            $bioCiphertext,
            $bioIv,
            $bioTag,
            null,
        ]);

        if (!is_array($row)) {
            throw new ApiException(500, 'Profile update failed.');
        }

        return $this->mapper->mapUserRow($row);
    }
}
