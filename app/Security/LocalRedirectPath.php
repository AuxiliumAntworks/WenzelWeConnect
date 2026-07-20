<?php

declare(strict_types=1);

namespace App\Security;

final class LocalRedirectPath
{
    public static function allowlisted(string $candidate, string $default): string
    {
        if ($candidate === ''
            || !str_starts_with($candidate, '/')
            || str_starts_with($candidate, '//')
            || str_contains($candidate, '\\')
            || preg_match('/[\x00-\x1F\x7F]/', $candidate)) {
            return $default;
        }

        $parts = parse_url($candidate);
        if (!is_array($parts)
            || isset($parts['scheme'])
            || isset($parts['host'])
            || isset($parts['user'])
            || isset($parts['pass'])
            || !str_starts_with((string)($parts['path'] ?? ''), '/')) {
            return $default;
        }

        return $candidate;
    }
}
