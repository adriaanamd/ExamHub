<?php

declare(strict_types=1);

namespace ExamHub\Identity\Modules\Seed\Presentation;

use ExamHub\Identity\Modules\Seed\Application\SeedService;
use ExamHub\SharedKernel\Http\Request;
use ExamHub\SharedKernel\Support\ApiException;

final class ReseedController
{
    private const RESEED_CONFIRMATION_PHRASE = 'RESET TO SEED DATA';

    public function __construct(private SeedService $seedService)
    {
    }

    /**
     * @return array{status: int, data: array<string, mixed>}
     */
    public function reseedData(Request $request): array
    {
        $this->assertReseedConfirmationPhrase($request->body['confirmationText'] ?? null);
        $this->seedService->reseedData();

        return [
            'status' => 200,
            'data' => [
                'success' => true,
                'message' => 'Database reseeded successfully.',
            ],
        ];
    }

    private function assertReseedConfirmationPhrase(mixed $confirmationText): void
    {
        if (!is_string($confirmationText) || trim($confirmationText) === '') {
            throw new ApiException(
                422,
                sprintf('Type "%s" to confirm reseeding.', self::RESEED_CONFIRMATION_PHRASE),
            );
        }

        if (trim($confirmationText) !== self::RESEED_CONFIRMATION_PHRASE) {
            throw new ApiException(
                422,
                sprintf(
                    'Confirmation text mismatch. Type "%s" exactly to continue.',
                    self::RESEED_CONFIRMATION_PHRASE,
                ),
            );
        }
    }
}
