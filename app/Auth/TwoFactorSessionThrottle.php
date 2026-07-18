<?php

declare(strict_types=1);

namespace App\Auth;

final class TwoFactorSessionThrottle
{
    public const ATTEMPT_LIMIT = 8;

    public static function nextAttempt(int $currentAttempts): int
    {
        return min(self::ATTEMPT_LIMIT, max(0, $currentAttempts) + 1);
    }

    public static function isExhausted(int $attempts): bool
    {
        return $attempts >= self::ATTEMPT_LIMIT;
    }
}
