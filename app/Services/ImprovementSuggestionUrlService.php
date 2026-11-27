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

    /**
     * Nutzerauftrag 25.11.2026: Die Verwaltung der Vorschläge ist nur beim Bestandsmandanten geöffnet. Der Detaillink
     * zeigt deshalb auf dessen Einstiegsdomain, auch wenn der Vorschlag in einem anderen Mandanten erfasst wurde.
     * Ohne gepflegte Domain oder lokal bleibt die bisherige Request-Domain (keine Links aus der Vorschau ins Livesystem).
     */
    public static function adminDetail(\PDO $pdo, array $server, int $suggestionId): string
    {
        $path = '/system/settings/improvement-suggestions/show?id='.$suggestionId;
        if (\App\Core\Env::get('APP_ENV') !== 'local') {
            try {
                if (\App\Core\DatabaseSchema::hasColumn($pdo, 'app_tenants', 'entry_domain')) {
                    $stmt = $pdo->prepare('SELECT entry_domain FROM app_tenants WHERE id=? LIMIT 1');
                    $stmt->execute([\App\Tenancy\TenantLegacyOwner::id($pdo)]);
                    $domain = \App\Tenancy\TenantDomain::normalize((string)($stmt->fetchColumn() ?: ''));
                    if ($domain !== null) { return 'https://'.$domain.$path; }
                }
            } catch (\Throwable $e) {
                error_log('Improvement suggestion detail link falls back to request host: '.$e->getMessage());
            }
        }
        return ApplicationUrlService::absoluteAdmin($server, $path);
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
