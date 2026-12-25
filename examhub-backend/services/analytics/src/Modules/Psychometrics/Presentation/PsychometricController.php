<?php

declare(strict_types=1);

namespace ExamHub\Analytics\Modules\Psychometrics\Presentation;

use ExamHub\Analytics\Modules\Psychometrics\Application\PsychometricService;
use ExamHub\SharedKernel\Http\Request;

final class PsychometricController
{
    public function __construct(private PsychometricService $service)
    {
    }

    /** @param array<string, mixed> $user @return array{status: int, data: array<string, mixed>|array<int, array<string, mixed>>} */
    public function listConstructs(array $user): array
    {
        return ['status' => 200, 'data' => $this->service->listConstructs($user)];
    }

    /** @param array<string, mixed> $user @return array{status: int, data: array<string, mixed>} */
    public function createConstruct(Request $request, array $user): array
    {
        return ['status' => 201, 'data' => $this->service->createConstruct($user, $request->body)];
    }

    /** @param array<string, string> $params @param array<string, mixed> $user @return array{status: int, data: array<string, mixed>} */
    public function enqueueCalibration(Request $request, array $params, array $user): array
    {
        return ['status' => 202, 'data' => $this->service->enqueueCalibration($user, (string) ($params['id'] ?? ''), $request->body)];
    }

    /** @param array<string, string> $params @param array<string, mixed> $user @return array{status: int, data: array<string, mixed>} */
    public function getCalibration(array $params, array $user): array
    {
        return ['status' => 200, 'data' => $this->service->getCalibration($user, (string) ($params['id'] ?? ''))];
    }

    /** @param array<string, string> $params @param array<string, mixed> $user @return array{status: int, data: array<int, array<string, mixed>>} */
    public function listItems(array $params, array $user): array
    {
        return ['status' => 200, 'data' => $this->service->listItems($user, (string) ($params['id'] ?? ''))];
    }
}
