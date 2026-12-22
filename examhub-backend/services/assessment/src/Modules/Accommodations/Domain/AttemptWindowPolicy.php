<?php

declare(strict_types=1);

namespace ExamHub\Assessment\Modules\Accommodations\Domain;

use DateTimeImmutable;
use DateTimeZone;
use ExamHub\SharedKernel\Support\ApiException;
use Throwable;

final class AttemptWindowPolicy
{
    /**
     * @param array<string, mixed> $policy
     */
    public function assertWithinAllowedWindow(array $policy, string $now): void
    {
        $nowTs = self::parseUtcTimestamp($now);
        $startTs = self::parseUtcTimestamp((string) ($policy['effectiveStartDate'] ?? ''));
        $endTs = self::parseUtcTimestamp((string) ($policy['effectiveEndDate'] ?? ''));

        if ($nowTs === null || $startTs === null || $endTs === null || $nowTs < $startTs || $nowTs > $endTs) {
            throw new ApiException(409, 'Attempt is outside the allowed exam window.');
        }
    }

    /**
     * @param array<string, mixed> $attempt
     */
    public function isAttemptStillOpen(array $attempt, string $now): bool
    {
        $nowTs = self::parseUtcTimestamp($now);
        $startedAtTs = self::parseUtcTimestamp((string) ($attempt['startedAt'] ?? ''));
        $windowEndTs = self::parseUtcTimestamp((string) ($attempt['effectiveWindowEndAt'] ?? ''));
        if ($nowTs === null || $startedAtTs === null || $windowEndTs === null) {
            return false;
        }

        $allowedDurationMinutes = (int) ($attempt['allowedDurationMinutes'] ?? 0);
        $durationDeadlineTs = $startedAtTs + max(0, $allowedDurationMinutes) * 60;
        $hardDeadlineTs = min($windowEndTs, $durationDeadlineTs);

        return $nowTs <= $hardDeadlineTs;
    }

    /**
     * @param array<string, mixed> $exam
     * @param array<string, mixed>|null $accommodation
     * @return array<string, mixed>
     */
    public function mergeExamPolicy(array $exam, ?array $accommodation): array
    {
        $examStart = (string) ($exam['startDate'] ?? '');
        $examEnd = (string) ($exam['endDate'] ?? '');
        $extraTimeMinutes = (int) ($accommodation['extraTimeMinutes'] ?? 0);
        $effectiveStartDate = (string) ($accommodation['alternateStartAt'] ?? $examStart);
        $effectiveEndDate = (string) ($accommodation['alternateEndAt'] ?? $examEnd);

        return [
            'attemptLimit' => isset($accommodation['attemptLimit']) ? (int) $accommodation['attemptLimit'] : 1,
            'extraTimeMinutes' => $extraTimeMinutes,
            'effectiveStartDate' => $effectiveStartDate,
            'effectiveEndDate' => $effectiveEndDate,
            'allowedDurationMinutes' => max(0, (int) ($exam['duration'] ?? 0) + $extraTimeMinutes),
            'accessibilityPreferences' => is_array($accommodation['accessibilityPreferences'] ?? null)
                ? $accommodation['accessibilityPreferences']
                : [],
        ];
    }

    private static function parseUtcTimestamp(string $value): ?int
    {
        $trimmed = trim($value);
        if ($trimmed === '') {
            return null;
        }

        try {
            return (new DateTimeImmutable($trimmed, new DateTimeZone('UTC')))->getTimestamp();
        } catch (Throwable) {
            return null;
        }
    }
}
