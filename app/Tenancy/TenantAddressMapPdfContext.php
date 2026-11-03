<?php
declare(strict_types=1);
namespace App\Tenancy;

use App\Core\DatabaseSchema;
use DomainException;
use PDO;

/** Internal capture after map/lead authorization in the caller's read transaction. */
final class TenantAddressMapPdfContext
{
    public function __construct(private readonly PDO $pdo) {}

    public function capture(int $tenant): array
    {
        if(!$this->pdo->inTransaction())throw new \LogicException('Kartenbriefpapier benötigt die Lesetransaktion.');
        if(!TenantDesignParameters::enabled())throw new DomainException('Das Mandanten-Design ist nicht freigegeben.');
        $q=$this->pdo->prepare('SELECT t.code,b.values_json base_values,p.values_json own_values
            FROM app_tenants t JOIN tenant_design_parameter_profiles b ON b.scope_id=0
            LEFT JOIN tenant_design_parameter_profiles p ON p.scope_id=t.id WHERE t.id=?');
        $q->execute([$tenant]);$profile=$q->fetch(PDO::FETCH_ASSOC);
        if(!$profile)throw new DomainException('Das Mandanten-Design für das Kartenbriefpapier fehlt.');
        $base=json_decode($profile['base_values'],true,512,JSON_THROW_ON_ERROR);
        $own=json_decode($profile['own_values']??'{}',true,512,JSON_THROW_ON_ERROR);
        if(!is_array($base)||!is_array($own))throw new DomainException('Ungültiges Mandanten-Design.');
        // Existing explicit “Grundwert / Eigene Werte” inheritance remains effective.
        $values=array_replace($base,$own);$sha=$values['asset:offer_letterhead_pdf']??null;
        if(!is_string($sha)||!preg_match('/^[a-f0-9]{64}$/D',$sha)){
            throw new DomainException('Bitte das Angebotsbriefpapier im Mandanten-Design hinterlegen.');
        }
        $asset=(new TenantDesignParameterAssets($this->pdo,$tenant))->read($sha);
        if($asset['mime_type']!=='application/pdf'||!str_starts_with($asset['contents'],'%PDF-')
            ||strlen($asset['contents'])>20*1024*1024)throw new DomainException('Ungültiges Kartenbriefpapier.');
        $settings=['font_family'=>'Montserrat','font_size_base'=>10.0,'margin_left'=>15.0,
            'margin_right'=>15.0,'margin_top'=>20.0,'margin_bottom'=>20.0];
        if($tenant===TenantLegacyOwner::id($this->pdo)){
            // Preserve the existing legacy owner (Wenzel) layout. This connects only the approved letterhead,
            // not all currently non-operative design-parameter settings.
            $keys=['pdf_font_family'=>'font_family','pdf_font_size_base'=>'font_size_base',
                'pdf_margin_left_mm'=>'margin_left','pdf_margin_right_mm'=>'margin_right',
                'pdf_margin_top_mm'=>'margin_top','pdf_margin_bottom_mm'=>'margin_bottom'];
            $columns=DatabaseSchema::columns($this->pdo,'offer_settings');
            if(isset($columns['setting_key'],$columns['setting_value'],$columns['is_active'])){
                $q=$this->pdo->prepare('SELECT setting_key,setting_value FROM offer_settings
                    WHERE is_active=1 AND setting_key IN ('.implode(',',array_fill(0,count($keys),'?')).')');
                $q->execute(array_keys($keys));
                foreach($q->fetchAll(PDO::FETCH_KEY_PAIR) as $key=>$value){
                    if($value!==null&&$value!=='')$settings[$keys[$key]]=$key==='pdf_font_family'?(string)$value:(float)$value;
                }
            }
        }else{
            // Match the established operative tenant-PDF typography, never Wenzel's live settings.
            $q=$this->pdo->prepare('SELECT b.values_json base_values,p.values_json own_values
                FROM tenant_design_profiles p JOIN tenant_design_profiles b ON b.scope_id=0 AND b.tenant_id IS NULL
                WHERE p.scope_id=? AND p.tenant_id=?');
            $q->execute([$tenant,$tenant]);$design=$q->fetch(PDO::FETCH_ASSOC);
            if(!$design)throw new DomainException('Das operative PDF-Mandantendesign fehlt.');
            $base=TenantDesignCatalog::validate(json_decode($design['base_values'],true,512,JSON_THROW_ON_ERROR),true);
            $own=TenantDesignCatalog::validate(json_decode($design['own_values'],true,512,JSON_THROW_ON_ERROR));
            $design=TenantDesignCatalog::validate(array_replace($base,$own),true);
            $settings['font_family']=$design['pdf_font_family'];$settings['font_size_base']=(float)$design['pdf_font_size_base'];
        }
        return ['tenant_id'=>$tenant,'settings'=>$settings,'letterhead'=>$asset['contents'],'letterhead_sha256'=>$sha];
    }
}
