<?php
declare(strict_types=1);
namespace App\Tenancy;

use App\Core\Env;
use PDO;

/** URL construction is not an access grant; the target rechecks actor/object rights. */
final class TenantOfferUrl
{
    public static function internal(PDO $pdo, int $offerId): string
    {
        if ($offerId <= 0) { return ''; }
        $s=$pdo->prepare('SELECT o.tenant_id,t.entry_domain FROM offers o
            JOIN customers c ON c.id=o.customer_id JOIN customer_tenant_relations cr ON cr.customer_id=c.id AND cr.tenant_id=o.tenant_id
            JOIN app_tenants t ON t.id=o.tenant_id AND t.access_enabled=1
            JOIN tenant_workspace_releases r ON r.tenant_id=t.id AND r.is_ready=1
            WHERE o.id=? AND o.hidden_at IS NULL');
        $s->execute([$offerId]);$offer=$s->fetch(PDO::FETCH_ASSOC);
        if (!$offer || !$offer['entry_domain']) { return ''; }
        try { $domain=TenantDomain::normalize($offer['entry_domain']); }
        catch (\InvalidArgumentException) { return ''; }
        if (!$domain) { return ''; }
        // Synthetic IDs must never lead from a local preview into the live system.
        $base=Env::get('APP_ENV')==='local'?'http://127.0.0.1:8088':'https://'.$domain;
        return $base.'/system/offers/show?'.http_build_query(['id'=>$offerId,'tenant'=>(int)$offer['tenant_id']]);
    }
}
