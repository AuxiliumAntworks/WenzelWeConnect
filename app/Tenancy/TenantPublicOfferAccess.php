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
        return self::lookup($pdo,$token,$host,false,false);
    }
    /** Internal full row for an authenticated bearer, optionally locked for its side effects. */
    public static function offer(PDO $pdo,string $token,?string $host=null,bool $lock=false):array
    {
        if($lock&&!$pdo->inTransaction())throw new \LogicException('Public offer lock requires transaction.');
        return self::lookup($pdo,$token,$host,true,$lock)??throw new \DomainException('Angebot nicht gefunden oder Link nicht mehr aktiv.');
    }
    private static function lookup(PDO $pdo,string $token,?string $host,bool $full,bool $lock):?array
    {
        if(!self::enabled()||!preg_match('/^[a-f0-9]{48}$/D',$token))return null;
        $tenants=TenantDomain::tenants($host??(string)($_SERVER['HTTP_HOST']??''),Env::get('APP_ENV')==='local',$pdo);
        if(!in_array('wenzel',$tenants,true))return null;
        $columns=$full?'o.*':'o.id,o.tenant_id,o.offer_number,o.title,o.status,o.offer_date,o.valid_until';
        $s=$pdo->prepare("SELECT ".$columns.",c.name AS customer_name,t.name AS tenant_name
            FROM tenant_offer_public_links l
            JOIN app_tenants t ON t.id=l.tenant_id AND t.access_enabled=1 AND t.code='wenzel'
            JOIN tenant_workspace_releases r ON r.tenant_id=t.id AND r.is_ready=1
            JOIN offers o ON o.tenant_id=l.tenant_id AND o.id=l.offer_id
            JOIN customers c ON c.id=o.customer_id
            WHERE l.token_hash=? AND l.is_enabled=1 AND BINARY o.public_access_token=? AND o.public_access_enabled=1 AND o.hidden_at IS NULL".($lock?" FOR UPDATE":""));
        $s->execute([hash('sha256',$token),$token]);return $s->fetch(PDO::FETCH_ASSOC)?:null;
    }
    public static function headers():void
    {
        header('Cache-Control: private, no-store, max-age=0');header('Pragma: no-cache');header('Referrer-Policy: no-referrer');header('X-Robots-Tag: noindex, nofollow, noarchive');
    }
}
