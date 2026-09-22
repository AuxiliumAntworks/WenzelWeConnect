<?php
declare(strict_types=1);

namespace App\Http;

/** Canonical public prefix; technical asset and PHP directory names stay stable. */
final class SystemUrl
{
    public static function canonical(string $uri): string
    {
        if (!preg_match('~^/(?:admin|system)(?=/|\?|#|$)~', $uri)
            || preg_match('/[\x00-\x20\x7f\\\\]/', $uri)) {
            return $uri;
        }
        $uri = preg_replace('~^/admin(?=/|\?|#|$)~', '/system', $uri) ?? $uri;
        $length = strcspn($uri, '?#');
        $path = substr($uri, 0, $length);
        if (str_ends_with($path, '/index.php')) { $path = substr($path, 0, -9); }
        return $path.substr($uri, $length);
    }

    public static function redirectLegacyRequest(array $server): void
    {
        $uri = (string)($server['REQUEST_URI'] ?? '/');
        $target = self::canonical($uri);
        if ($target !== $uri) {
            // Keep POST bodies, query strings and OAuth state; do not cache credentials/URLs.
            header('Cache-Control: no-store');
            header('Location: '.$target, true, 307);
            exit;
        }
    }
}
