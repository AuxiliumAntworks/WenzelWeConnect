<?php
declare(strict_types=1);
namespace App\Tenancy;

use DomainException;
use PDO;

/** Explicit, temporary authority for revealing an existing portal link in a mail template. */
final class TenantOfferMailPortalContext
{
    private static ?\WeakMap $contexts = null;

    /** Opt in only when preparing portal-link variables; never infer the actor from a recipient. */
    public static function within(PDO $pdo, int $actor, int $tenant, int $offer, string $action, callable $operation): mixed
    {
        if (!OfferReadMode::enabled() || min($actor, $tenant, $offer) <= 0
            || !in_array($action, ['pdf.send', 'link.send', 'internal.send'], true)) {
            throw new DomainException('Ungültiger Kontext für Angebots-Linkvariablen.');
        }
        self::$contexts ??= new \WeakMap();
        $previous = self::$contexts[$pdo] ?? null;
        self::$contexts[$pdo] = compact('actor', 'tenant', 'offer', 'action');
        try { return $operation(); }
        finally {
            if ($previous === null) { unset(self::$contexts[$pdo]); }
            else { self::$contexts[$pdo] = $previous; }
        }
    }

    /** Null means no explicit context. Empty means no currently usable registered link. */
    public static function url(PDO $pdo, array $offer): ?string
    {
        $context = self::$contexts[$pdo] ?? null;
        if ($context === null) { return null; }
        if (!OfferReadMode::enabled() || (int)($offer['id'] ?? 0) !== $context['offer']
            || (int)($offer['tenant_id'] ?? 0) !== $context['tenant']) {
            throw new DomainException('Angebot und Mandant passen nicht zum Mailkontext.');
        }
        return TenantOfferMailReadSnapshot::run($pdo,$context['actor'],$context['tenant'],$context['offer'],$context['action'],
            static fn():string=>self::inSnapshot($pdo,$context['actor'],$context['tenant'],$context['offer'],$context['action']));
    }

    /** Internal composition API; the outer preparation must own a fresh read-only snapshot. */
    public static function inSnapshot(PDO $pdo, int $actor, int $tenant, int $offerId, string $action): string
    {
        TenantOfferMailReadSnapshot::assertCurrent($pdo,$actor,$tenant,$offerId,$action);
        $access = new TenantOfferAccess($pdo);
        $current = $access->offer($actor, $tenant, $offerId, $action);
        $access->offer($actor, $tenant, $offerId, 'customer_link.open');
        $internal = TenantOfferUrl::internal($pdo, $offerId);
        $parts = parse_url($internal);
        $token = (string)($current['public_access_token'] ?? '');
        $host = (string)($parts['host'] ?? '');
        if (isset($parts['port'])) { $host .= ':'.$parts['port']; }
        $public = $host === '' ? null : TenantPublicOfferAccess::find($pdo, $token, $host);
        $url = '';
        if ($public && (int)$public['id'] === $offerId && (int)$public['tenant_id'] === $tenant) {
            $url = $parts['scheme'].'://'.$host.'/angebot?token='.rawurlencode($token);
        }
        return $url;
    }

}
