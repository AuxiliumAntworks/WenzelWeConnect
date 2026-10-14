<?php
declare(strict_types=1);
namespace App\Services;

/** Optional navigation only: URLs are never fetched by the server. */
final class NewsLinkService
{
    public static function normalize(mixed $value): string
    {
        if (!is_string($value)) {
            throw new \InvalidArgumentException('Bitte einen gültigen Link mit https:// oder http:// angeben.');
        }
        $url = trim($value);
        if ($url === '') return '';
        $parts = parse_url($url);
        if (strlen($url) > 2048 || preg_match('/[\x00-\x20\x7f\\\\]/', $url)
            || filter_var($url, FILTER_VALIDATE_URL) === false || !is_array($parts)
            || !in_array(strtolower($parts['scheme'] ?? ''), ['https', 'http'], true)
            || empty($parts['host']) || isset($parts['user']) || isset($parts['pass'])) {
            throw new \InvalidArgumentException('Bitte einen gültigen Link mit https:// oder http:// angeben (maximal 2048 Zeichen, ohne Zugangsdaten).');
        }
        return $url;
    }

    public static function forDisplay(mixed $value): string
    {
        try { return self::normalize($value); }
        catch (\InvalidArgumentException) { return ''; }
    }
}
