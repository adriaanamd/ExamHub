<?php

declare(strict_types=1);

namespace ExamHub\Assessment\Modules\Adaptive\Infrastructure;

use ExamHub\Assessment\Modules\Adaptive\Domain\ItemExposureRepository;
use ExamHub\SharedKernel\Database\RoutineGateway;

final class RoutineItemExposureRepository implements ItemExposureRepository
{
    public function __construct(private RoutineGateway $gateway)
    {
    }

    public function reserve(
        string $sessionId,
        string $constructId,
        string $itemId,
        string $revisionSha256,
        string $window,
        int $maximumExposure,
    ): array {
        $row = $this->gateway->call('sp_adaptive_item_exposure_reserve', [
            $sessionId, $constructId, $itemId, $revisionSha256, $window, $maximumExposure,
        ])[0] ?? [];
        return [
            'reserved' => (int) ($row['reserved'] ?? 0) === 1,
            'administrations' => (int) ($row['administrations'] ?? 0),
            'activeReservations' => (int) ($row['active_reservations'] ?? 0),
            'maximumExposure' => (int) ($row['maximum_exposure'] ?? $maximumExposure),
        ];
    }

    public function registerEligible(
        string $sessionId,
        string $constructId,
        string $itemId,
        string $revisionSha256,
        string $window,
        int $maximumExposure,
    ): void {
        $this->gateway->call('sp_adaptive_item_exposure_register_eligible', [
            $sessionId, $constructId, $itemId, $revisionSha256, $window, $maximumExposure,
        ]);
    }

    public function finalize(string $sessionId, string $itemId, string $revisionSha256, string $window, bool $administered): void
    {
        $this->gateway->call('sp_adaptive_item_exposure_finalize', [
            $sessionId, $itemId, $revisionSha256, $window, $administered ? 1 : 0,
        ]);
    }
}
