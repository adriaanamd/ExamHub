<?php

declare(strict_types=1);

namespace ExamHub\Identity\Infrastructure;

use ExamHub\Identity\Domain\AuthRepository;
use ExamHub\SharedKernel\Database\RoutineGateway;
use ExamHub\SharedKernel\Support\ApiException;
use PDOException;

final class RoutineAuthRepository implements AuthRepository
{
    public function __construct(private RoutineGateway $gateway)
    {
    }

    public function findUserBySessionHash(string $tokenHash): ?array
    {
        return $this->firstRow($this->gateway->call('sp_auth_get_user_by_session', [$tokenHash]));
    }

    public function findUserByEmail(string $email): ?array
    {
        return $this->firstRow($this->gateway->call('sp_auth_get_user_by_email', [$email]));
    }

    public function findUserById(string $userId): ?array
    {
        return $this->firstRow($this->gateway->call('sp_auth_get_user_by_id', [$userId]));
    }

    public function register(array $parameters): ?array
    {
        try {
            return $this->firstRow($this->gateway->call('sp_auth_register', $parameters));
        } catch (PDOException $exception) {
            if (str_contains($exception->getMessage(), 'EMAIL_EXISTS')) {
                throw new ApiException(409, 'Email already in use.');
            }
            throw new ApiException(500, 'Registration failed.');
        }
    }

    public function updateProfile(array $parameters): ?array
    {
        return $this->firstRow($this->gateway->call('sp_users_update_profile', $parameters));
    }

    public function createSession(array $parameters): void
    {
        $this->gateway->call('sp_session_create', $parameters);
    }

    public function revokeSession(string $tokenHash): void
    {
        $this->gateway->call('sp_session_revoke', [$tokenHash]);
    }

    /**
     * @param array<int, array<string, mixed>> $rows
     * @return array<string, mixed>|null
     */
    private function firstRow(array $rows): ?array
    {
        return is_array($rows[0] ?? null) ? $rows[0] : null;
    }
}
