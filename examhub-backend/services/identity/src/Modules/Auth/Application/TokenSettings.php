<?php

declare(strict_types=1);

namespace ExamHub\Identity\Modules\Auth\Application;

final readonly class TokenSettings
{
    public function __construct(
        public int $tokenTtlSeconds,
        public int $sessionIdleTtlSeconds,
    ) {
    }
}
