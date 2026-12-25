<?php

declare(strict_types=1);

namespace ExamHub\Assessment\Modules\Adaptive\Application;

use ExamHub\Assessment\Modules\Adaptive\Domain\AdaptiveSessionStartRepository;
use ExamHub\SharedKernel\Support\ApiException;

final class AdaptiveSessionStartService
{
    public function __construct(private AdaptiveSessionStartRepository $repository)
    {
    }

    /** @param array<string, mixed> $user @return array<string, mixed> */
    public function start(array $user, string $examId): array
    {
        if (($user['role'] ?? '') !== 'student' || trim($examId) === '') {
            throw new ApiException(422, 'Adaptive session start requires a student and exam id.');
        }
        $row = $this->repository->start(self::uuid(), $examId, (string) $user['id']);
        if ($row === null) {
            throw new ApiException(409, 'Adaptive exam is unavailable for this student or outside the accommodated exam window.');
        }
        return $row;
    }

    private static function uuid(): string
    {
        $bytes = random_bytes(16);
        $bytes[6] = chr((ord($bytes[6]) & 0x0f) | 0x40);
        $bytes[8] = chr((ord($bytes[8]) & 0x3f) | 0x80);
        $hex = bin2hex($bytes);
        return sprintf('%s-%s-%s-%s-%s', substr($hex, 0, 8), substr($hex, 8, 4), substr($hex, 12, 4), substr($hex, 16, 4), substr($hex, 20));
    }
}
