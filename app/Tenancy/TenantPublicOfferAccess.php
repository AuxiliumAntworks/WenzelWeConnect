<?php
declare(strict_types=1);
namespace App\Tenancy;
use App\Core\Env;
use PDO;
/** Explicit bearer-link binding; no authenticated user's active tenant is used for public access. */
final class TenantPublicOfferAccess
{
    public static function enabled():bool{return OfferReadMode::enabled()&&Env::get('TENANT_PUBLIC_OFFER_LINKS')==='1';}
    public static function find(PDO $pdo,string $token,?string $host=null):?array
    {
        if(!self::enabled()||!preg_match('/^[a-f0-9]{48}$/D',$token))return null;
        $tenant=TenantDomain::tenant($host??(string)($_SERVER['HTTP_HOST']??''),Env::get('APP_ENV')==='local',$pdo);
        if($tenant!=='wenzel')return null;
        $s=$pdo->prepare("SELECT o.id,o.tenant_id,o.offer_number,o.title,o.status,o.offer_date,o.valid_until,c.name AS customer_name,t.name AS tenant_name
            FROM tenant_offer_public_links l
            JOIN app_tenants t ON t.id=l.tenant_id AND t.access_enabled=1 AND t.code='wenzel'
            JOIN tenant_workspace_releases r ON r.tenant_id=t.id AND r.is_ready=1
            JOIN offers o ON o.tenant_id=l.tenant_id AND o.id=l.offer_id
            JOIN customers c ON c.id=o.customer_id JOIN customer_tenant_relations cr ON cr.customer_id=c.id AND cr.tenant_id=o.tenant_id
            WHERE l.token_hash=? AND l.is_enabled=1 AND BINARY o.public_access_token=? AND o.public_access_enabled=1 AND o.hidden_at IS NULL");
        $s->execute([hash('sha256',$token),$token]);return $s->fetch(PDO::FETCH_ASSOC)?:null;
    }
    public static function headers():void
    {
        header('Cache-Control: private, no-store, max-age=0');header('Pragma: no-cache');header('Referrer-Policy: no-referrer');header('X-Robots-Tag: noindex, nofollow, noarchive');
    }
}
