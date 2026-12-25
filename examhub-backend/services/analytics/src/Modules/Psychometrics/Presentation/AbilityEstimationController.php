<?php

declare(strict_types=1);

namespace ExamHub\Analytics\Modules\Psychometrics\Presentation;

use ExamHub\Analytics\Modules\Psychometrics\Application\AbilityEstimationService;
use ExamHub\SharedKernel\Http\Request;
use ExamHub\SharedKernel\Support\ApiException;

final class AbilityEstimationController
{
    public function __construct(private AbilityEstimationService $service)
    {
    }

    /** @return array{status: int, data: array<string, mixed>} */
    public function estimate(Request $request): array
    {
        try {
            return ['status' => 200, 'data' => $this->service->estimate($request->body)];
        } catch (\InvalidArgumentException $exception) {
            throw new ApiException(422, $exception->getMessage());
        }
    }
}
