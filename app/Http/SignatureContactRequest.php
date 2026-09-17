<?php
declare(strict_types=1);

namespace App\Http;

/** Resolve the dedicated entry point independently of its domain or mount path. */
final class SignatureContactRequest
{
    public static function basePath(array $server): string
    {
        $script = (string)($server['SCRIPT_NAME'] ?? '/index.php');
        if (!str_ends_with($script, '/index.php')) { return ''; }
        $directory = str_replace('\\', '/', dirname($script));
        return $directory === '/' || $directory === '.' ? '' : $directory;
    }

    public static function path(array $server, ?string $basePath = null): string
    {
        $path = parse_url((string)($server['REQUEST_URI'] ?? '/'), PHP_URL_PATH);
        if (!is_string($path)) { return '/invalid'; }
        $base = $basePath ?? self::basePath($server);
        if ($base !== '' && ($path === $base || str_starts_with($path, $base.'/'))) {
            $path = substr($path, strlen($base));
        }
        return $path === '' ? '/' : $path;
    }
}
