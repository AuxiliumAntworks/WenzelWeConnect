<?php

declare(strict_types=1);

namespace App\Core;

final class SecurityHeaders
{
    /**
     * Send the application-wide browser security policy before any response body.
     */
    public static function send(?array $server = null): void
    {
        if (headers_sent()) {
            return;
        }

        foreach (self::values($server ?? $_SERVER) as $name => $value) {
            header($name . ': ' . $value, true);
        }
    }

    /**
     * Kept separately from send() so the policy and proxy-aware HTTPS detection
     * can be regression-tested without relying on the CLI header implementation.
     *
     * @return array<string, string>
     */
    public static function values(array $server): array
    {
        $headers = [
            'X-Frame-Options' => 'SAMEORIGIN',
            'X-Content-Type-Options' => 'nosniff',
            'Referrer-Policy' => 'strict-origin-when-cross-origin',
            'Permissions-Policy' => 'camera=(), microphone=(), geolocation=(), payment=(), usb=(), publickey-credentials-get=(self)',
            // Inline scripts and styles are still used in the legacy admin UI.
            // Enforce safe structural restrictions now. The resource policy remains
            // report-only until inline handlers/scripts and external resources are migrated.
            'Content-Security-Policy' => "base-uri 'self'; object-src 'none'; frame-ancestors 'self'; form-action 'self'",
            'Content-Security-Policy-Report-Only' => "default-src 'self'; base-uri 'self'; object-src 'none'; frame-ancestors 'self'; form-action 'self'; script-src 'self' 'unsafe-inline'; style-src 'self' 'unsafe-inline'; img-src 'self' data: blob: https:; font-src 'self' data:; connect-src 'self' https:; frame-src 'self' https://login.microsoftonline.com; worker-src 'self' blob:",
        ];

        if (self::isHttps($server)) {
            $headers['Strict-Transport-Security'] = 'max-age=31536000';
        }

        return $headers;
    }

    public static function isHttps(array $server): bool
    {
        $https = strtolower(trim((string)($server['HTTPS'] ?? '')));
        if ($https !== '' && $https !== 'off' && $https !== '0') {
            return true;
        }

        if ((string)($server['SERVER_PORT'] ?? '') === '443') {
            return true;
        }

        // The application is commonly operated behind a TLS-terminating proxy.
        $forwardedProto = strtolower(trim(explode(',', (string)($server['HTTP_X_FORWARDED_PROTO'] ?? ''))[0]));
        return $forwardedProto === 'https';
    }
}
