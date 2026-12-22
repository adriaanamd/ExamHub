<?php

declare(strict_types=1);

namespace ExamHub\Contracts\Auth;

interface TokenSessionVerifier
{
    /**
     * Validate a bearer JWT and its active persisted session.
     *
     * @return array<string, mixed>|null
     */
    public function verify(string $token, string $correlationId = ''): ?array;
}
