<?php

declare(strict_types=1);

namespace ExamHub\Identity\Modules\Users\Application;

use ExamHub\Identity\Modules\Users\Domain\UserRepository;
use ExamHub\Identity\Shared\UserPayloadMapper;
use ExamHub\Identity\Shared\UserRole;
use ExamHub\SharedKernel\Security\AesGcmCrypto;
use ExamHub\SharedKernel\Security\PasswordHasher;
use ExamHub\SharedKernel\Support\ApiException;
use ExamHub\SharedKernel\Support\Helpers;
use ExamHub\SharedKernel\Support\ValueNormalizer;

final class UserService
{
    public function __construct(
        private UserRepository $repository,
        private AesGcmCrypto $crypto,
        private PasswordHasher $passwordHasher,
        private UserPayloadMapper $mapper,
        private ValueNormalizer $normalizer,
    ) {
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function getUsers(): array
    {
        $rows = $this->repository->findAll();
        return array_map(fn (array $row): array => $this->mapper->mapUserRow($row), $rows);
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findUserSummaryById(string $userId): ?array
    {
        $row = $this->repository->findById($userId);
        if (!is_array($row)) {
            return null;
        }

        return $this->mapper->mapUserRow($row);
    }

    /**
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    public function createUser(array $payload): array
    {
        $name = trim((string) ($payload['name'] ?? ''));
        $email = strtolower(trim((string) ($payload['email'] ?? '')));
        $role = UserRole::fromString((string) ($payload['role'] ?? 'student'));
        $password = (string) ($payload['password'] ?? $this->generateDefaultPassword());
        $joinedAt = $this->normalizer->normalizeDate((string) ($payload['joinedAt'] ?? date('Y-m-d')), false);

        if ($name === '' || $email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new ApiException(422, 'Valid name and email are required.');
        }

        [$departmentCiphertext, $departmentIv, $departmentTag] = $this->crypto->encryptParams(
            $this->normalizer->nullableString($payload['department'] ?? null),
        );
        [$phoneCiphertext, $phoneIv, $phoneTag] = $this->crypto->encryptParams(
            $this->normalizer->nullableString($payload['phone'] ?? null),
        );
        [$bioCiphertext, $bioIv, $bioTag] = $this->crypto->encryptParams(
            $this->normalizer->nullableString($payload['bio'] ?? null),
        );

        $rows = $this->repository->create([
            Helpers::uuidV4(),
            $name,
            $email,
            $this->passwordHasher->hash($password),
            $role->value,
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
            $joinedAt,
        ]);

        $row = $rows[0] ?? null;
        if (!is_array($row)) {
            throw new ApiException(500, 'User creation failed.');
        }

        return $this->mapper->mapUserRow($row);
    }

    /**
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    public function updateUser(string $userId, array $payload): array
    {
        $existingRow = $this->repository->findById($userId);
        if (!is_array($existingRow)) {
            throw new ApiException(404, 'User not found.');
        }

        $existing = $this->mapper->mapUserRow($existingRow);
        $name = trim((string) ($payload['name'] ?? $existing['name']));
        $email = strtolower(trim((string) ($payload['email'] ?? $existing['email'])));
        $role = UserRole::fromString((string) ($payload['role'] ?? $existing['role']));

        if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new ApiException(422, 'Valid name and email are required.');
        }

        $passwordHash = (string) ($existingRow['passwordHash'] ?? '');
        if (array_key_exists('password', $payload) && trim((string) $payload['password']) !== '') {
            $passwordHash = $this->passwordHasher->hash((string) $payload['password']);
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

        $joinedAt = $this->normalizer->normalizeDate((string) ($payload['joinedAt'] ?? $existing['joinedAt']), false);
        [$departmentCiphertext, $departmentIv, $departmentTag] = $this->crypto->encryptParams($department);
        [$phoneCiphertext, $phoneIv, $phoneTag] = $this->crypto->encryptParams($phone);
        [$bioCiphertext, $bioIv, $bioTag] = $this->crypto->encryptParams($bio);

        $rows = $this->repository->update([
            $userId,
            $name,
            $email,
            $passwordHash,
            $role->value,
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
            $joinedAt,
        ]);

        $row = $rows[0] ?? null;
        if (!is_array($row)) {
            throw new ApiException(500, 'User update failed.');
        }

        return $this->mapper->mapUserRow($row);
    }

    public function deleteUser(string $userId): void
    {
        $this->repository->delete($userId);
    }

    private function generateDefaultPassword(): string
    {
        return 'Temp' . substr(bin2hex(random_bytes(6)), 0, 8) . '!1a';
    }
}
