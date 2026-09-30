<?php
declare(strict_types=1);

namespace App\Core;

/** Application support policy; usable before the Composer bootstrap. */
final class PhpRuntime
{
    public const MIN_VERSION = '8.5.0';
    public const MAX_VERSION_EXCLUSIVE = '8.6.0';
    public const CONSTRAINT = '>='.self::MIN_VERSION.' <'.self::MAX_VERSION_EXCLUSIVE;

    public static function supports(string $version): bool
    {
        return version_compare($version, self::MIN_VERSION, '>=')
            && version_compare($version, self::MAX_VERSION_EXCLUSIVE, '<')
            && preg_match('/(?:dev|alpha|beta|RC)/i', $version) === 0;
    }
}
