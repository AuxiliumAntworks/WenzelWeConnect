<?php

declare(strict_types=1);

namespace App\Auth;

use DateTimeImmutable;

final class PasswordLoginThrottle
{
    public const LOCK_THRESHOLD = 5;
    public const BASE_LOCK_SECONDS = 30;
    public const MAX_LOCK_SECONDS = 900;

    public static function isLocked(array $user, ?DateTimeImmutable $now = null): bool
    {
        $lockedUntil = trim((string)($user['locked_until'] ?? ''));
        if ($lockedUntil === '') { return false; }
        $timestamp = strtotime($lockedUntil);
        return $timestamp !== false && $timestamp > ($now ?? new DateTimeImmutable())->getTimestamp();
    }

    /** @return array{failed_login_count:int,locked_until:?string,lock_seconds:int} */
    public static function nextFailureState(int $currentFailures, ?DateTimeImmutable $now = null): array
    {
        $count = max(0, $currentFailures) + 1;
        $seconds = self::lockSecondsForFailures($count);
        return [
            'failed_login_count' => $count,
            'locked_until' => $seconds > 0
                ? ($now ?? new DateTimeImmutable())->modify('+'.$seconds.' seconds')->format('Y-m-d H:i:s')
                : null,
            'lock_seconds' => $seconds,
        ];
    }

    public static function lockSecondsForFailures(int $failedLoginCount): int
    {
        if ($failedLoginCount < self::LOCK_THRESHOLD) { return 0; }
        $exponent = min(10, $failedLoginCount - self::LOCK_THRESHOLD);
        return min(self::MAX_LOCK_SECONDS, self::BASE_LOCK_SECONDS * (2 ** $exponent));
    }
}
