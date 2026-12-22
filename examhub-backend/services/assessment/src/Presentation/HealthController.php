<?php

declare(strict_types=1);

namespace ExamHub\Assessment\Presentation;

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
                'service' => 'assessment-service',
            ],
        ];
    }
}
