<?php

declare(strict_types=1);

namespace ExamHub\Analytics\Bootstrap;

final class HealthController
{
    /**
     * @return array{status: int, data: array<string, mixed>}
     */
    public function health(): array
    {
        return [
            'status' => 200,
            'data' => [
                'status' => 'ok',
                'service' => 'analytics-service',
            ],
        ];
    }
}
