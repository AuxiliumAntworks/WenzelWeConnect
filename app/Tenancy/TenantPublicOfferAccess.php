<?php
declare(strict_types=1);
namespace App\Tenancy;
use App\Core\Env;
use PDO;
/** Explicit bearer-link binding; no authenticated user's active tenant is used for public access. */
final class TenantPublicOfferAccess
{
    public static function enabled():bool{return OfferReadMode::enabled()&&Env::get('TENANT_PUBLIC_OFFER_LINKS')==='1';}
    /**
     * Customer links (decision V4) are opened by customers without a login, so there is no signed-in tenant context.
     * Only the switches apply here; every use checks the link row itself (hash, expiry, revocation, document,
     * tenant access, workspace release, tenant domain). Fix 27.11.2026: before, links failed for every customer.
     */
    public static function linksEnabled():bool{return Env::get('TENANT_OFFER_READS')==='1'&&Env::get('TENANT_PUBLIC_OFFER_LINKS')==='1';}
    /** $token: the existing Wenzel bearer token (48 hex) or a verified customer link grant (decision V4). */
    public static function find(PDO $pdo,string|TenantOfferLinkGrant $token,?string $host=null):?array
    {
        return self::lookup($pdo,$token,$host,false,false);
    }
    /** Internal full row for an authenticated bearer, optionally locked for its side effects. */
    public static function offer(PDO $pdo,string|TenantOfferLinkGrant $token,?string $host=null,bool $lock=false):array
    {
        if($lock&&!$pdo->inTransaction())throw new \LogicException('Public offer lock requires transaction.');
        return self::lookup($pdo,$token,$host,true,$lock)??throw new \DomainException('Angebot nicht gefunden oder Link nicht mehr aktiv.');
    }
    private static function lookup(PDO $pdo,string|TenantOfferLinkGrant $token,?string $host,bool $full,bool $lock):?array
    {
        if($token instanceof TenantOfferLinkGrant)return self::lookupLink($pdo,$token,$host,$full,$lock);
        if(!self::enabled()||!preg_match('/^[a-f0-9]{48}$/D',$token))return null;
        $tenants=TenantDomain::tenants($host??(string)($_SERVER['HTTP_HOST']??''),Env::get('APP_ENV')==='local',$pdo);
        if(!in_array('wenzel',$tenants,true))return null;
        // W10 (26.11.2026): ohne Bindungstabelle kein Link statt Fehler 500 (Migration 564 legt sie an).
        if(!\App\Core\DatabaseSchema::cachedTableExists($pdo,'tenant_offer_public_links'))return null;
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
    /**
     * Customer link of any tenant (decision V4): hash, revocation, expiry, approved document binding, tenant access,
     * workspace release and the tenant's own domain are checked on every use; the session grant alone confers nothing.
     */
    private static function lookupLink(PDO $pdo,TenantOfferLinkGrant $grant,?string $host,bool $full,bool $lock):?array
    {
        if(!self::linksEnabled())return null;
        $columns=$full?'o.*':'o.id,o.tenant_id,o.offer_number,o.title,o.status,o.offer_date,o.valid_until';
        $s=$pdo->prepare("SELECT ".$columns.",c.name AS customer_name,t.name AS tenant_name,t.code AS public_tenant_code,l.id AS public_link_id
            FROM tenant_offer_customer_links l
            JOIN app_tenants t ON t.id=l.tenant_id AND t.access_enabled=1
            JOIN tenant_workspace_releases r ON r.tenant_id=t.id AND r.is_ready=1
            JOIN offers o ON o.tenant_id=l.tenant_id AND o.id=l.offer_id AND o.hidden_at IS NULL
            JOIN offer_documents d ON d.id=l.document_id AND d.offer_id=l.offer_id AND d.document_type='pdf' AND d.is_immutable=1 AND d.archive_event IN ('approved','prepared','sent') AND d.sha256=l.document_sha256
            JOIN customers c ON c.id=o.customer_id
            WHERE l.id=? AND l.token_hash=? AND l.revoked_at IS NULL AND l.expires_at>UTC_TIMESTAMP(6)".($lock?" FOR UPDATE":""));
        $s->execute([$grant->link,$grant->tokenHash]);$row=$s->fetch(PDO::FETCH_ASSOC);
        if(!$row)return null;
        $tenants=TenantDomain::tenants($host??(string)($_SERVER['HTTP_HOST']??''),Env::get('APP_ENV')==='local',$pdo);
        if(!in_array((string)$row['public_tenant_code'],$tenants,true))return null;
        unset($row['public_tenant_code']);
        return $row;
    }
    public static function headers():void
    {
        header('Cache-Control: private, no-store, max-age=0');header('Pragma: no-cache');header('Referrer-Policy: no-referrer');header('X-Robots-Tag: noindex, nofollow, noarchive');
    }
}
