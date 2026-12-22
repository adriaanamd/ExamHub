<?php

declare(strict_types=1);

namespace ExamHub\Identity\Application;

use ExamHub\Identity\Domain\AuthRepository;
use ExamHub\Identity\Domain\Events\UserAuthenticated;
use ExamHub\Identity\Domain\Events\UserRegistered;
use ExamHub\Identity\Domain\UserRole;
use ExamHub\SharedKernel\Events\DomainEventDispatcher;
use ExamHub\SharedKernel\Security\AesGcmCrypto;
use ExamHub\SharedKernel\Security\JwtService;
use ExamHub\SharedKernel\Security\PasswordHasher;
use ExamHub\SharedKernel\Support\ApiException;
use ExamHub\SharedKernel\Support\Helpers;
use ExamHub\SharedKernel\Support\ValueNormalizer;

final class AuthService
{
    public function __construct(
        private TokenSettings $tokenSettings,
        private AuthRepository $repository,
        private AesGcmCrypto $crypto,
        private PasswordHasher $passwordHasher,
        private JwtService $jwtService,
        private UserPayloadMapper $mapper,
        private ValueNormalizer $normalizer,
        private ?DomainEventDispatcher $events = null,
    ) {
    }

    /**
     * @return array<string, mixed>|null
     */
    public function authenticateFromToken(?string $token): ?array
    {
        if ($token === null || $token === '') {
            return null;
        }

        $jwtPayload = $this->jwtService->verify($token);
        if (!is_array($jwtPayload)) {
            return null;
        }

        $tokenHash = hash('sha256', $token);
        $row = $this->repository->findUserBySessionHash($tokenHash);
        if (!is_array($row)) {
            return null;
        }

        $user = $this->mapper->mapUserRow($row);
        if (($jwtPayload['sub'] ?? null) !== $user['id']) {
            return null;
        }

        $this->refreshSessionActivity($tokenHash, (string) $user['id']);

        return $user;
    }

    /**
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    public function register(array $payload): array
    {
        $name = trim((string) ($payload['name'] ?? ''));
        $email = strtolower(trim((string) ($payload['email'] ?? '')));
        $password = (string) ($payload['password'] ?? '');
        $role = UserRole::fromString((string) ($payload['role'] ?? 'student'));

        if ($name === '' || $email === '' || $password === '') {
            throw new ApiException(422, 'name, email, and password are required.');
        }

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new ApiException(422, 'Invalid email format.');
        }

        $role->assertAllowedForPublicRegistration();

        $id = Helpers::uuidV4();
        $department = $this->normalizer->nullableString($payload['department'] ?? null);
        [$departmentCiphertext, $departmentIv, $departmentTag] = $this->crypto->encryptParams($department);

        $row = $this->repository->register([
            $id,
            $name,
            $email,
            $this->passwordHasher->hash($password),
            $role->value,
            $departmentCiphertext,
            $departmentIv,
            $departmentTag,
            null,
            date('Y-m-d'),
        ]);

        if (!is_array($row)) {
            throw new ApiException(500, 'Registration failed.');
        }

        $user = $this->mapper->mapUserRow($row);
        $token = $this->issueSessionToken($user);

        if ($this->events !== null) {
            $this->events->dispatch(new UserRegistered(
                userId: (string) $user['id'],
                role: (string) $user['role'],
                occurredAt: gmdate('c'),
            ));
        }

        return [
            'token' => $token,
            'user' => $user,
        ];
    }

    /**
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    public function login(array $payload): array
    {
        $email = strtolower(trim((string) ($payload['email'] ?? '')));
        $password = (string) ($payload['password'] ?? '');

        if ($email === '' || $password === '') {
            throw new ApiException(422, 'email and password are required.');
        }

        $row = $this->repository->findUserByEmail($email);
        if (!is_array($row)) {
            throw new ApiException(401, 'Invalid credentials.');
        }

        $passwordHash = (string) ($row['passwordHash'] ?? '');
        if ($passwordHash === '' || !$this->passwordHasher->verify($password, $passwordHash)) {
            throw new ApiException(401, 'Invalid credentials.');
        }

        $user = $this->mapper->mapUserRow($row);
        $token = $this->issueSessionToken($user);

        if ($this->events !== null) {
            $this->events->dispatch(new UserAuthenticated(
                userId: (string) $user['id'],
                role: (string) $user['role'],
                occurredAt: gmdate('c'),
            ));
        }

        return [
            'token' => $token,
            'user' => $user,
        ];
    }

    public function logout(?string $token): void
    {
        if ($token === null || $token === '') {
            return;
        }

        $this->repository->revokeSession(hash('sha256', $token));
    }

    /**
     * @return array<string, mixed>
     */
    public function getProfile(string $userId): array
    {
        $row = $this->repository->findUserById($userId);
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
        $existingRow = $this->repository->findUserById($userId);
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

    /**
     * @param array<string, mixed> $user
     */
    private function issueSessionToken(array $user): string
    {
        $token = $this->jwtService->issue([
            'sub' => $user['id'],
            'role' => $user['role'],
            'email' => $user['email'],
            'jti' => Helpers::uuidV4(),
        ], $this->tokenSettings->tokenTtlSeconds);

        if ($token === '') {
            throw new ApiException(500, 'Token generation failed.');
        }

        $issuedAt = gmdate('Y-m-d H:i:s');
        $expiresAt = $this->sessionExpiryTimestamp();

        $this->repository->createSession([
            Helpers::uuidV4(),
            $user['id'],
            hash('sha256', $token),
            $issuedAt,
            $expiresAt,
        ]);

        return $token;
    }

    private function refreshSessionActivity(string $tokenHash, string $userId): void
    {
        $this->repository->createSession([
            Helpers::uuidV4(),
            $userId,
            $tokenHash,
            gmdate('Y-m-d H:i:s'),
            $this->sessionExpiryTimestamp(),
        ]);
    }

    private function sessionExpiryTimestamp(): string
    {
        return gmdate('Y-m-d H:i:s', time() + $this->tokenSettings->sessionIdleTtlSeconds);
    }
}
