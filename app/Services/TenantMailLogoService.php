<?php
declare(strict_types=1);
namespace App\Services;

use App\Core\DatabaseSchema;
use App\Tenancy\{TenantDesignParameters,TenantDesignParameterAssets};
use PDO;

/** Only the tenant's mail logos (light and dark mail bar) are public; other design media stay private. */
final class TenantMailLogoService
{
    /** Public variants: default = „Logo für Mail“, dark = „Logo für Mail – dunkler Balken“ (Nutzerauftrag 09.11.2026). */
    public const VARIANTS = ['' => 'main_logo_mail', 'dark' => 'main_logo_mail_dark'];

    private static function reference(PDO $pdo, int $tenant, string $key = 'main_logo_mail'): ?array
    {
        if (!in_array($key, self::VARIANTS, true)) return null;
        if ($tenant < 1 || !TenantDesignParameters::enabled()
            || !DatabaseSchema::tableExists($pdo, 'tenant_design_parameter_profiles')) return null;
        $s=$pdo->prepare('SELECT b.values_json base_values,p.values_json own_values FROM app_tenants t JOIN tenant_design_parameter_profiles b ON b.scope_id=0 LEFT JOIN tenant_design_parameter_profiles p ON p.scope_id=t.id WHERE t.id=?');
        $s->execute([$tenant]);$row=$s->fetch(PDO::FETCH_ASSOC);
        if (!$row) return null;
        $base=json_decode($row['base_values'],true,512,JSON_THROW_ON_ERROR);
        $own=json_decode($row['own_values']??'{}',true,512,JSON_THROW_ON_ERROR);
        $values=array_replace($base,$own);
        $sha=$values['asset:'.$key]??'';
        if (!is_string($sha) || !preg_match('/^[a-f0-9]{64}$/D',$sha)) return null;
        $owner=array_key_exists('asset:'.$key,$own)?$tenant:0;
        $asset=false;
        if(DatabaseSchema::tableExists($pdo,'tenant_brand_media')){
            $s=$pdo->prepare('SELECT sha256,mime_type FROM tenant_brand_media WHERE scope_id=? AND sha256=?');$s->execute([$owner,$sha]);$asset=$s->fetch(PDO::FETCH_ASSOC);
        }
        if(!$asset){$s=$pdo->prepare('SELECT sha256,mime_type FROM tenant_design_parameter_assets WHERE sha256=?');$s->execute([$sha]);$asset=$s->fetch(PDO::FETCH_ASSOC);}
        if($asset)$asset['owner']=$owner;
        if (!$asset) return null;
        return in_array($asset['mime_type'],['image/png','image/jpeg'],true) ? $asset : null;
    }

    public static function asset(PDO $pdo, int $tenant, string $variant = ''): ?array
    {
        if (!isset(self::VARIANTS[$variant])) return null;
        $reference=self::reference($pdo,$tenant,self::VARIANTS[$variant]);
        return $reference ? (new TenantDesignParameterAssets($pdo,$reference['owner']))->read($reference['sha256']) : null;
    }

    public static function forRecord(PDO $pdo, array $record): string
    {
        $tenant=(int)($record['tenant_id']??0);
        if ($tenant<=0 && (int)($record['id']??$record['offer_id']??0)>0) {
            $contacts=new \App\Tenancy\TenantCompanyContacts($pdo);
            if ($contacts->ready()) $tenant=$contacts->tenantForOffer($record);
        }
        $tenant=$tenant ?: (TenantMailTemplateStore::explicitTenant($pdo)
            ?? TenantMailTemplateStore::relatedTenant($pdo,$record)
            ?? TenantMailTemplateStore::legacyTenantId($pdo));
        return self::url($pdo,$tenant);
    }

    public static function url(PDO $pdo, int $tenant): string
    {
        if ($tenant < 1) return '';
        if (TenantDesignParameters::enabled() && DatabaseSchema::tableExists($pdo,'tenant_design_parameter_profiles')) {
            $asset=self::reference($pdo,$tenant);
            return $asset ? MailLogoService::url().'?'.http_build_query(['tenant'=>$tenant,'v'=>$asset['sha256']]) : '';
        }
        // Before design activation only the verified legacy owner uses the old public logo.
        return $tenant===TenantMailTemplateStore::legacyTenantId($pdo) ? MailLogoService::url() : '';
    }

    /** Logo for the dark system mail bar; empty when the tenant has none (no fallback to other media). */
    public static function darkBarUrl(PDO $pdo, int $tenant): string
    {
        if ($tenant < 1 || !TenantDesignParameters::enabled() || !DatabaseSchema::tableExists($pdo,'tenant_design_parameter_profiles')) return '';
        $asset=self::reference($pdo,$tenant,'main_logo_mail_dark');
        return $asset ? MailLogoService::url().'?'.http_build_query(['tenant'=>$tenant,'variant'=>'dark','v'=>$asset['sha256']]) : '';
    }
}
