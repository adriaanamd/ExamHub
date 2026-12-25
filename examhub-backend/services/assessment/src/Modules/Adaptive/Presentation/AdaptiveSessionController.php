<?php

declare(strict_types=1);

namespace ExamHub\Assessment\Modules\Adaptive\Presentation;

use ExamHub\Assessment\Modules\Adaptive\Application\AdaptiveResponseService;
use ExamHub\Assessment\Modules\Adaptive\Application\AdaptiveSessionProgressService;
use ExamHub\SharedKernel\Http\Request;
use ExamHub\SharedKernel\Support\ApiException;

final class AdaptiveSessionController
{
    public function __construct(
        private AdaptiveSessionProgressService $progressService,
        private AdaptiveResponseService $responseService,
    ) {
    }

    /** @param array<string, string> $params @param array<string, mixed> $user @return array{status: int, data: array<string, mixed>} */
    public function nextItem(array $params, array $user): array
    {
        try {
            return ['status' => 200, 'data' => $this->progressService->next(
                (string) ($user['id'] ?? ''),
                (string) ($params['id'] ?? ''),
            )];
        } catch (ApiException $exception) {
            throw $exception;
        } catch (\RuntimeException $exception) {
            $status = str_contains(strtolower($exception->getMessage()), 'not found') ? 404 : 409;
            throw new ApiException($status, $exception->getMessage());
        } catch (\InvalidArgumentException $exception) {
            throw new ApiException(422, $exception->getMessage());
        }
    }

    /** @param array<string, string> $params @param array<string, mixed> $user @return array{status: int, data: array<string, mixed>} */
    public function submitResponse(Request $request, array $params, array $user): array
    {
        $itemId = trim((string) ($request->body['itemId'] ?? ''));
        if (!array_key_exists('response', $request->body)) {
            throw new ApiException(422, 'An adaptive response is required.');
        }
        try {
            $stored = $this->responseService->submit(
                (string) ($user['id'] ?? ''),
                (string) ($params['id'] ?? ''),
                $itemId,
                $request->body['response'],
                (string) ($request->header('idempotency-key') ?? ''),
            );
        } catch (ApiException $exception) {
            throw $exception;
        } catch (\RuntimeException $exception) {
            $status = str_contains(strtolower($exception->getMessage()), 'not found') ? 404 : 409;
            throw new ApiException($status, $exception->getMessage());
        } catch (\InvalidArgumentException $exception) {
            throw new ApiException(422, $exception->getMessage());
        }

        return [
            'status' => 202,
            'data' => [
                'status' => ($stored['status'] ?? '') === 'duplicate' ? 'duplicate' : 'accepted',
                'itemId' => (string) ($stored['response']['itemId'] ?? $itemId),
            ],
        ];
    }
}
