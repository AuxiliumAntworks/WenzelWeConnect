<?php

declare(strict_types=1);

namespace App\Auth;

use DateTimeImmutable;

final class PasswordLoginThrottle
{
    public const LOCK_THRESHOLD = 5;
    public const BASE_LOCK_SECONDS = 30;
    public const MAX_LOCK_SECONDS = 900;

    public static function networkKey(string $ipAddress): ?string
    {
        $packed = @inet_pton(trim($ipAddress));
        if ($packed === false) { return null; }

        // NAT-freundlicher Soft-Lock: IPv4-/24 bzw. IPv6-/64 statt einer
        // globalen IP-Sperre. Gespeichert wird nur ein nicht umkehrbarer Hash.
        $network = strlen($packed) === 4
            ? substr($packed, 0, 3)."\0"
            : substr($packed, 0, 8).str_repeat("\0", 8);
        return hash('sha256', $network);
    }

    public static function isLocked(array $user, ?string $networkKey = null, ?DateTimeImmutable $now = null): bool
    {
        $lockedUntil = trim((string)($user['locked_until'] ?? ''));
        if ($lockedUntil === '') { return false; }
        $timestamp = strtotime($lockedUntil);
        if ($timestamp === false || $timestamp <= ($now ?? new DateTimeImmutable())->getTimestamp()) { return false; }

        $lockedNetwork = trim((string)($user['failed_login_network_key'] ?? ''));
        // Bereits vorhandene Sperren ohne Netzwerkmerkmal bleiben bis zu ihrem
        // Ablauf wirksam. Neue Sperren gelten nur für das verursachende Netz.
        return $lockedNetwork === '' || ($networkKey !== null && hash_equals($lockedNetwork, $networkKey));
    }

    /** @return array{failed_login_count:int,locked_until:?string,lock_seconds:int,failed_login_network_key:?string} */
    public static function nextFailureState(
        int $currentFailures,
        ?DateTimeImmutable $now = null,
        ?string $networkKey = null,
        ?string $currentNetworkKey = null
    ): array
    {
        $sameNetwork = ($networkKey === null && $currentNetworkKey === null)
            || ($networkKey !== null
                && $currentNetworkKey !== null
                && hash_equals($currentNetworkKey, $networkKey));
        $count = ($sameNetwork ? max(0, $currentFailures) : 0) + 1;
        $seconds = self::lockSecondsForFailures($count);
        return [
            'failed_login_count' => $count,
            'locked_until' => $seconds > 0
                ? ($now ?? new DateTimeImmutable())->modify('+'.$seconds.' seconds')->format('Y-m-d H:i:s')
                : null,
            'lock_seconds' => $seconds,
            'failed_login_network_key' => $networkKey,
        ];
    }

    public static function lockSecondsForFailures(int $failedLoginCount): int
    {
        if ($failedLoginCount < self::LOCK_THRESHOLD) { return 0; }
        $exponent = min(10, $failedLoginCount - self::LOCK_THRESHOLD);
        return min(self::MAX_LOCK_SECONDS, self::BASE_LOCK_SECONDS * (2 ** $exponent));
    }
}
