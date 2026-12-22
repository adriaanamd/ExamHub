<?php

declare(strict_types=1);

namespace ExamHub\Identity\Modules\Users\Infrastructure;

use ExamHub\Identity\Modules\Users\Domain\UserRepository;
use ExamHub\SharedKernel\Database\RoutineGateway;
use ExamHub\SharedKernel\Support\ApiException;
use PDOException;

final class RoutineUserRepository implements UserRepository
{
    public function __construct(private RoutineGateway $gateway)
    {
    }

    public function findAll(): array
    {
        return $this->gateway->call('sp_users_get_all');
    }

    public function findById(string $userId): ?array
    {
        $row = $this->gateway->call('sp_auth_get_user_by_id', [$userId])[0] ?? null;
        return is_array($row) ? $row : null;
    }

    public function create(array $parameters): array
    {
        try {
            return $this->gateway->call('sp_users_create', $parameters);
        } catch (PDOException $exception) {
            throw $this->translateWriteException($exception, 'User creation failed.');
        }
    }

    public function update(array $parameters): array
    {
        try {
            return $this->gateway->call('sp_users_update_admin', $parameters);
        } catch (PDOException $exception) {
            throw $this->translateWriteException($exception, 'User update failed.');
        }
    }

    public function updateProfile(array $parameters): ?array
    {
        $row = $this->gateway->call('sp_users_update_profile', $parameters)[0] ?? null;
        return is_array($row) ? $row : null;
    }

    public function delete(string $userId): void
    {
        $this->gateway->call('sp_users_delete', [$userId]);
    }

    private function translateWriteException(PDOException $exception, string $fallbackMessage): ApiException
    {
        $message = strtolower($exception->getMessage());
        $code = (string) $exception->getCode();

        if (
            str_contains($message, 'email_exists') ||
            str_contains($message, 'uq_users_email') ||
            ($code === '23000' && str_contains($message, 'duplicate entry'))
        ) {
            return new ApiException(409, 'Email already in use.');
        }

        return new ApiException(500, $fallbackMessage);
    }
}
