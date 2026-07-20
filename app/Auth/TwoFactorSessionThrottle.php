<?php

declare(strict_types=1);

namespace App\Auth;

use DateTimeImmutable;

final class TwoFactorSessionThrottle
{
    public const ATTEMPT_LIMIT = 8;
    public const ACCOUNT_LOCK_THRESHOLD = 8;
    public const BASE_LOCK_SECONDS = 30;
    public const MAX_LOCK_SECONDS = 900;

    public static function nextAttempt(int $currentAttempts): int
    {
        return min(self::ATTEMPT_LIMIT, max(0, $currentAttempts) + 1);
    }

    public static function isExhausted(int $attempts): bool
    {
        return $attempts >= self::ATTEMPT_LIMIT;
    }

    public static function isAccountLocked(array $user, ?DateTimeImmutable $now = null): bool
    {
        $lockedUntil = trim((string)($user['two_factor_locked_until'] ?? ''));
        if ($lockedUntil === '') { return false; }
        $timestamp = strtotime($lockedUntil);
        return $timestamp !== false && $timestamp > ($now ?? new DateTimeImmutable())->getTimestamp();
    }

    /** @return array{two_factor_failed_count:int,two_factor_locked_until:?string,lock_seconds:int} */
    public static function nextAccountFailureState(int $currentFailures, ?DateTimeImmutable $now = null): array
    {
        $count = max(0, $currentFailures) + 1;
        $seconds = self::accountLockSecondsForFailures($count);
        return [
            'two_factor_failed_count' => $count,
            'two_factor_locked_until' => $seconds > 0
                ? ($now ?? new DateTimeImmutable())->modify('+'.$seconds.' seconds')->format('Y-m-d H:i:s')
                : null,
            'lock_seconds' => $seconds,
        ];
    }

    public static function accountLockSecondsForFailures(int $failedCount): int
    {
        if ($failedCount < self::ACCOUNT_LOCK_THRESHOLD) { return 0; }
        $exponent = min(10, $failedCount - self::ACCOUNT_LOCK_THRESHOLD);
        return min(self::MAX_LOCK_SECONDS, self::BASE_LOCK_SECONDS * (2 ** $exponent));
    }
}
