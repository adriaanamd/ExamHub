<?php

declare(strict_types=1);

namespace ExamHub\Integrity\Modules\AdminAudit\Infrastructure;

use ExamHub\Integrity\Modules\AdminAudit\Domain\AdminLogReadRepository;
use ExamHub\SharedKernel\Database\RoutineGateway;
use ExamHub\SharedKernel\Support\ApiException;
use Throwable;

final class RoutineAdminLogReadRepository implements AdminLogReadRepository
{
    public function __construct(private ?RoutineGateway $gateway)
    {
    }

    public function readLogActivity(int $limit): array
    {
        $gateway = $this->requireGateway('Admin log visibility is unavailable.');

        try {
            return $gateway->callMulti('sp_admin_log_activity_read', [$limit]);
        } catch (Throwable $throwable) {
            throw new ApiException(500, 'Failed to fetch admin logs: ' . $throwable->getMessage());
        }
    }

    public function readViolationDashboard(int $limit): array
    {
        $gateway = $this->requireGateway('Admin violation visibility is unavailable.');

        try {
            return $gateway->callMulti('sp_admin_violation_dashboard', [$limit]);
        } catch (Throwable $throwable) {
            throw new ApiException(500, 'Failed to fetch violation dashboard: ' . $throwable->getMessage());
        }
    }

    private function requireGateway(string $message): RoutineGateway
    {
        if (!$this->gateway instanceof RoutineGateway) {
            throw new ApiException(503, $message);
        }

        return $this->gateway;
    }
}
