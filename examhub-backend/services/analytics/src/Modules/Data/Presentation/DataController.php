<?php

declare(strict_types=1);

namespace ExamHub\Analytics\Modules\Data\Presentation;

use ExamHub\Analytics\Modules\Data\Application\DataService;

final class DataController
{
    public function __construct(private DataService $dataService)
    {
    }

    /**
     * @param array<string, mixed> $authUser
     * @return array{status: int, data: array<string, mixed>}
     */
    public function getAllData(array $authUser): array
    {
        return ['status' => 200, 'data' => $this->dataService->getAllData($authUser)];
    }

    /**
     * @param array<string, mixed> $authUser
     * @return array{status: int, data: array<string, mixed>}
     */
    public function getSummary(array $authUser): array
    {
        return ['status' => 200, 'data' => $this->dataService->getSummary($authUser)];
    }
}
