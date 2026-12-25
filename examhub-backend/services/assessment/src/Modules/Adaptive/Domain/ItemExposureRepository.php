<?php

declare(strict_types=1);

namespace ExamHub\Assessment\Modules\Adaptive\Domain;

interface ItemExposureRepository
{
    /** @return array{reserved: bool, administrations: int, activeReservations: int, maximumExposure: int} */
    public function reserve(
        string $sessionId,
        string $constructId,
        string $itemId,
        string $revisionSha256,
        string $window,
        int $maximumExposure,
    ): array;

    public function registerEligible(
        string $sessionId,
        string $constructId,
        string $itemId,
        string $revisionSha256,
        string $window,
        int $maximumExposure,
    ): void;

    public function finalize(string $sessionId, string $itemId, string $revisionSha256, string $window, bool $administered): void;
}
