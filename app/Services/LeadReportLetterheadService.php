<?php
declare(strict_types=1);
namespace App\Services;

use App\Core\DatabaseSchema;
use App\Tenancy\{LeadRecordAccess,LeadRequestContext,LeadTenantOwnership,TenantDesignParameterAssets};
use PDO;
use RuntimeException;

/** Resolve existing report media from the record tenant, retaining the report layout. */
final class LeadReportLetterheadService
{
    public static function load(PDO $pdo,int $leadId,?LeadRecordAccess $access=null): array
    {
        $access??=LeadRequestContext::access($pdo);
        $legacy=static fn():array=>[
            'path'=>OfferSettingStore::get($pdo,'report_pdf_use_letterhead','1')==='1'?StoredAssetService::branding($pdo,'report_letterhead_pdf'):null,
            'bytes'=>null,'author'=>'Wenzel WeConnect / WeLead',
        ];
        if(!$access)return $legacy();
        $access->requireRecord($leadId,false,true);
        $s=$pdo->prepare('SELECT name FROM app_tenants WHERE id=?');$s->execute([$access->tenant]);
        $name=trim((string)$s->fetchColumn());
        if($name==='')throw new RuntimeException('Mandant des Leadberichts fehlt.');
        $author=$access->tenant===(new LeadTenantOwnership($pdo))->legacyTenant()?'Wenzel WeConnect / WeLead':$name.' WeConnect / WeLead';
        $row=false;
        if(DatabaseSchema::tableExists($pdo,'tenant_design_parameter_profiles')){
            $s=$pdo->prepare('SELECT b.values_json base_values,p.values_json own_values FROM tenant_design_parameter_profiles b LEFT JOIN tenant_design_parameter_profiles p ON p.scope_id=? WHERE b.scope_id=0');
            $s->execute([$access->tenant]);$row=$s->fetch(PDO::FETCH_ASSOC);
        }
        if(!$row){
            if($access->tenant===(new LeadTenantOwnership($pdo))->legacyTenant())return $legacy();
            throw new RuntimeException('Das Berichtsbriefpapier dieses Mandanten ist noch nicht eingerichtet.');
        }
        // Respect the existing “Grundwert verwenden / Eigene Werte” inheritance.
        $values=array_replace(json_decode($row['base_values'],true,512,JSON_THROW_ON_ERROR),json_decode($row['own_values']??'{}',true,512,JSON_THROW_ON_ERROR));
        $sha=(string)($values['asset:report_letterhead_pdf']??'');
        if((string)($values['report_pdf_use_letterhead']??'1')!=='1' || $sha==='')return ['path'=>null,'bytes'=>null,'author'=>$author];
        if(!preg_match('/^[a-f0-9]{64}$/D',$sha))throw new RuntimeException('Ungültiges Berichtsbriefpapier.');
        $asset=(new TenantDesignParameterAssets($pdo))->read($sha);
        if($asset['mime_type']!=='application/pdf')throw new RuntimeException('Das Berichtsbriefpapier ist keine PDF-Datei.');
        return ['path'=>null,'bytes'=>$asset['contents'],'author'=>$author];
    }

    public static function with(PDO $pdo,int $leadId,callable $render,?LeadRecordAccess $access=null): mixed
    {
        $media=self::load($pdo,$leadId,$access);$temporary=null;
        try{
            if($media['bytes']!==null){
                $temporary=tempnam(sys_get_temp_dir(),'weconnect-lead-letterhead-');
                if($temporary===false || file_put_contents($temporary,$media['bytes'])!==strlen($media['bytes']))throw new RuntimeException('Berichtsbriefpapier konnte nicht bereitgestellt werden.');
                $media['path']=$temporary;
            }
            return $render($media['path'],$media['author']);
        }finally{if(is_string($temporary))@unlink($temporary);}
    }
}
