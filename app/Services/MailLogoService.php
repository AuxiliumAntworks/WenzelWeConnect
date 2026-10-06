<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;

/** Resolve standard branding to the public mail variant, retaining company-specific logos. */
final class MailLogoService
{
    public static function url(): string
    {
        $base = trim(SettingsReader::offer(Database::optionalPdo(), 'app_base_url', ApplicationUrlService::publicBase($_SERVER)));
        return rtrim($base, '/').'/asset/mail-logo';
    }

    public static function signatureUrl(string $configured): string
    {
        $configured = trim($configured);
        if ($configured === '') { return ''; }
        $parts = parse_url($configured);
        if ($parts === false) { return $configured; }
        if (isset($parts['host'])) {
            $hosts = [parse_url(self::url(), PHP_URL_HOST), parse_url(ApplicationUrlService::publicBase($_SERVER), PHP_URL_HOST)];
            if (!in_array(strtolower($parts['host']), array_map(static fn($host)=>strtolower((string)$host), $hosts), true)) {
                return $configured;
            }
        }
        $path = (string)($parts['path'] ?? '');
        if ($path === '/asset/mail-logo' && isset($parts['query'])) {
            parse_str($parts['query'], $query);
            if (isset($query['tenant'])) { return $configured; }
        }
        if (in_array($path, ['/asset/public-logo','/asset/public-logo-dark','/asset/portal-logo','/asset/mail-logo','/assets/branding/wenzel-logo-mail.png','/assets/branding/wenzel-logo-mail-v2.png'], true)) {
            return self::url();
        }
        if (in_array($path, ['/system/asset','/admin/asset'], true)) {
            parse_str((string)($parts['query'] ?? ''), $query);
            if (in_array($query['key'] ?? '', ['main_logo','main_logo_dark','main_logo_mail'], true)) { return self::url(); }
        }
        return $configured;
    }
}
