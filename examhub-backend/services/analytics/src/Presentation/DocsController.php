<?php

declare(strict_types=1);

namespace ExamHub\Analytics\Presentation;

use ExamHub\Analytics\Application\ApiDocsVerificationService;

final class DocsController
{
    public function __construct(private ApiDocsVerificationService $verificationService)
    {
    }

    /**
     * @return array{status: int, data: array<string, mixed>}
     */
    public function verify(): array
    {
        return [
            'status' => 200,
            'data' => $this->verificationService->verifyRequiredEndpoints(),
        ];
    }
}
