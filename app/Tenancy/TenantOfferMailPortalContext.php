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
        // A caller's older transaction must not carry revoked rights into a new preview.
        if ($pdo->inTransaction()) { throw new \LogicException('Link preparation owns its read snapshot.'); }
        $pdo->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ, READ ONLY');
        $pdo->beginTransaction();
        try {
            $access = new TenantOfferAccess($pdo);
            $current = $access->offer($context['actor'], $context['tenant'], $context['offer'], $context['action']);
            $access->offer($context['actor'], $context['tenant'], $context['offer'], 'customer_link.open');
            $internal = TenantOfferUrl::internal($pdo, $context['offer']);
            $parts = parse_url($internal);
            $token = (string)($current['public_access_token'] ?? '');
            $host = (string)($parts['host'] ?? '');
            if (isset($parts['port'])) { $host .= ':'.$parts['port']; }
            $public = $host === '' ? null : TenantPublicOfferAccess::find($pdo, $token, $host);
            $url = '';
            if ($public && (int)$public['id'] === $context['offer'] && (int)$public['tenant_id'] === $context['tenant']) {
                $url = $parts['scheme'].'://'.$host.'/angebot?token='.rawurlencode($token);
            }
            $pdo->commit();
            return $url;
        } catch (\Throwable $error) {
            if ($pdo->inTransaction()) { $pdo->rollBack(); }
            throw $error;
        }
    }
}
