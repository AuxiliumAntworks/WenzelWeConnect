<?php
declare(strict_types=1);
namespace App\Tenancy;

use InvalidArgumentException;

/**
 * Decision V4 (05.11.2026): the customer portal of further tenants is bound to the secure customer link
 * (tenant_offer_customer_links). After the fragment token was verified once (/angebot/access), the browser session
 * holds this short-lived grant: link id plus token hash, never the token itself. Every use re-checks the link
 * (hash, revocation, expiry, tenant domain) through TenantPublicOfferAccess.
 */
final class TenantOfferLinkGrant
{
    public const SESSION_KEY = 'tenant_offer_public_grants';
    public const LIFETIME = 1800;

    public function __construct(public readonly int $link, public readonly string $tokenHash)
    {
        if ($link < 1 || preg_match('/^[a-f0-9]{64}$/D', $tokenHash) !== 1) throw new InvalidArgumentException('Ungültige Kundenlink-Freigabe.');
    }

    /** Stores the grant after a successful token check. */
    public static function remember(int $link, string $token): void
    {
        $_SESSION[self::SESSION_KEY][(string)$link] = ['token_hash'=>hash('sha256', $token), 'until'=>time() + self::LIFETIME];
    }

    public static function forget(int $link): void
    {
        unset($_SESSION[self::SESSION_KEY][(string)$link]);
    }

    /** Current, unexpired grant of this browser session for the link; null otherwise. */
    public static function fromSession(mixed $link): ?self
    {
        $link = filter_var($link, FILTER_VALIDATE_INT);
        if (!$link || $link < 1) return null;
        $grant = $_SESSION[self::SESSION_KEY][(string)$link] ?? null;
        if (!is_array($grant) || !is_string($grant['token_hash'] ?? null) || !is_int($grant['until'] ?? null) || $grant['until'] < time()) return null;
        try { return new self($link, $grant['token_hash']); } catch (InvalidArgumentException) { return null; }
    }
}
