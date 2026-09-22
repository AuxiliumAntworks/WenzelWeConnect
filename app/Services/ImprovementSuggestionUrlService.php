<?php
declare(strict_types=1);
namespace App\Services;

final class ImprovementSuggestionUrlService
{
    public static function page(string $url, string $requestHost): string
    {
        $url = self::referrer($url);
        if ($url === '') { return ''; }
        $host = strtolower((string)parse_url($url, PHP_URL_HOST));
        $requestHost = strtolower(explode(':', $requestHost, 2)[0]);
        return $requestHost !== '' && hash_equals($requestHost, $host) ? $url : '';
    }

    public static function referrer(string $url): string
    {
        $url = trim($url);
        if ($url === '' || !filter_var($url, FILTER_VALIDATE_URL)) { return ''; }
        return in_array(strtolower((string)parse_url($url, PHP_URL_SCHEME)), ['http','https'], true) ? $url : '';
    }

    public static function returnUrl(string $candidate, array $flags = []): string
    {
        $candidate = \App\Http\SystemUrl::canonical(trim($candidate));
        if (!preg_match('~^/system(?:[/?#]|$)~', $candidate) || preg_match('/[\x00-\x20\x7f\\\\]/', $candidate)) { $candidate = '/system'; }
        $fragment = '';
        if (($pos = strpos($candidate, '#')) !== false) { $fragment = substr($candidate, $pos); $candidate = substr($candidate, 0, $pos); }
        return $candidate.($flags ? (str_contains($candidate, '?') ? '&' : '?').http_build_query($flags) : '').$fragment;
    }
}
