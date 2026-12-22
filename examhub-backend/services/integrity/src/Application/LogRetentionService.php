<?php

declare(strict_types=1);

namespace ExamHub\Integrity\Application;

use ExamHub\Integrity\Domain\LogRepository;
use Throwable;

final class LogRetentionService
{
    public function __construct(
        private ?LogRepository $repository,
        private int $retentionDays,
    ) {
    }

    public function purge(): void
    {
        if ($this->repository === null) {
            return;
        }

        try {
            $this->repository->purgeOlderThanDays(max(1, $this->retentionDays));
        } catch (Throwable) {
            // Retention purge fails open when logging DB is unavailable.
        }
    }
}
