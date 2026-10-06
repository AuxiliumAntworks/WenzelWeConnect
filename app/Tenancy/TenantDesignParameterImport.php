<?php
declare(strict_types=1);
namespace App\Tenancy;

use PDO;
use DomainException;
use Throwable;
use App\Auth\SysadminAccess;

/** Explicit, repeat-safe Wenzel capture. Never alters the legacy values or existing operative profiles. */
final class TenantDesignParameterImport
{
    public function __construct(private readonly PDO $pdo,private readonly string $root){}
    public function capture(): array
    {
        $tenant=$this->pdo->query("SELECT id FROM app_tenants WHERE code='wenzel'")->fetchColumn();
        if(!$tenant)throw new DomainException('Wenzel ist nicht eindeutig eingerichtet.');
        $tables=[];
        foreach(['design_settings','offer_settings'] as $table){
            $tables[$table]=[];
            $keys=[];foreach(TenantDesignParameterCatalog::fields() as $key=>$definition)if($definition['table']===$table)$keys[]=$key;
            if($table==='offer_settings')$keys=[...$keys,'customer_portal_color_accept','customer_portal_color_change','customer_portal_color_reject','customer_document_letterhead_path','customer_document_following_letterhead_path'];
            $query=$this->pdo->prepare('SELECT setting_key,setting_value FROM '.$table.' WHERE is_active=1 AND setting_key IN ('.implode(',',array_fill(0,count($keys),'?')).')');$query->execute($keys);
            foreach($query->fetchAll(PDO::FETCH_ASSOC) as $r)$tables[$table][$r['setting_key']]=$r['setting_value'];
        }
        $values=[];$media=[];
        foreach(TenantDesignParameterCatalog::fields() as $key=>$f){
            if($f['type']==='asset')continue;
            $values[$key]=$tables[$f['table']][$key]??null;
            // Absent/empty legacy values retain the existing per-consumer defaults.
            if($values[$key]==='')$values[$key]=null;
        }
        foreach(TenantDesignParameterCatalog::ACTIONS as $i=>$key){
            $legacy=['customer_portal_color_accept','customer_portal_color_change','customer_portal_color_reject'][$i];
            if($values[$key]===null)$values[$key]=$tables['offer_settings'][$legacy]??TenantDesignParameterCatalog::fields()[$key]['default'];
        }
        foreach(TenantDesignParameterCatalog::SPACING as $key)if($values[$key]===null)$values[$key]=TenantDesignParameterCatalog::fields()[$key]['default'];
        $assetRows=[];
        foreach($this->pdo->query('SELECT asset_key,file_path FROM branding_assets WHERE is_active=1')->fetchAll(PDO::FETCH_ASSOC) as $r)$assetRows[$r['asset_key']]=$r['file_path'];
        $assetRows['customer_document_letterhead_pdf']=$tables['offer_settings']['customer_document_letterhead_path']??'storage/customer_document_templates/Wenzel_Briefpapier.pdf';
        $assetRows['customer_document_following_letterhead_pdf']=$tables['offer_settings']['customer_document_following_letterhead_path']??'storage/customer_document_templates/Wenzel_Briefpapier_Folgeseite.pdf';
        $fallbacks=['main_logo'=>'storage/branding/logos/wenzel-logo.svg','main_logo_dark'=>'storage/branding/logos/wenzel-logo-dark.svg','main_logo_mail'=>'public/assets/branding/wenzel-logo-mail-v2.png'];
        foreach(array_unique(array_values(TenantDesignParameterCatalog::FILES)) as $key){
            $path=(string)($assetRows[$key]??$fallbacks[$key]??'');$values['asset:'.$key]=null;
            if($path==='')continue;
            $candidate=str_starts_with($path,'/')?$path:$this->root.'/'.$path;$file=realpath($candidate);
            if(!$file||!is_file($file)){
                if(isset($assetRows[$key])&&!str_starts_with($key,'customer_document_'))throw new DomainException('Bestandsmedium fehlt: '.$key);
                continue;
            }
            $allowed=false;
            foreach(['storage/branding','storage/customer_document_templates','public/assets/branding'] as $dir){$base=realpath($this->root.'/'.$dir);if($base&&str_starts_with($file,$base.DIRECTORY_SEPARATOR))$allowed=true;}
            if(!$allowed||is_link($candidate))throw new DomainException('Ungültiger Bestandsmedienpfad: '.$key);
            $bytes=(string)file_get_contents($file);$media[$key]=['bytes'=>$bytes,'name'=>basename($file)];
            $values['asset:'.$key]=hash('sha256',$bytes);
        }
        TenantDesignParameterCatalog::validateEffective($values);
        ksort($values);
        $legacy=[];
        foreach($this->pdo->query('SELECT scope_id,values_json,revision FROM tenant_design_profiles ORDER BY scope_id')->fetchAll(PDO::FETCH_ASSOC) as $r)$legacy[(int)$r['scope_id']]=$r;
        $sha=hash('sha256',json_encode(['wenzel'=>(int)$tenant,'values'=>$values,'legacy'=>$legacy],JSON_THROW_ON_ERROR));
        return ['wenzel'=>(int)$tenant,'values'=>$values,'media'=>$media,'legacy'=>$legacy,'sha256'=>$sha];
    }
    public function apply(int $actor,string $expected): array
    {
        $this->pdo->beginTransaction();
        try{
            if(!SysadminAccess::allows($this->pdo,$actor,true))throw new DomainException('Nur aktive globale Sysadmins dürfen Wenzel-Grundwerte übernehmen.');
            $existing=$this->pdo->query('SELECT source_sha256 FROM tenant_design_parameter_import WHERE id=1 FOR UPDATE')->fetchColumn();
            if($existing!==false){$this->pdo->commit();return ['already_imported'=>true,'sha256'=>$existing];}
            // Lock only settings/profile rows, no operational offers or customer records.
            foreach(['design_settings','offer_settings'] as $table){$keys=[];foreach(TenantDesignParameterCatalog::fields() as $key=>$f)if($f['table']===$table)$keys[]=$key;
                if($table==='offer_settings')$keys=[...$keys,'customer_portal_color_accept','customer_portal_color_change','customer_portal_color_reject','customer_document_letterhead_path','customer_document_following_letterhead_path'];
                if($keys){$s=$this->pdo->prepare('SELECT setting_key FROM '.$table.' WHERE setting_key IN ('.implode(',',array_fill(0,count($keys),'?')).') ORDER BY setting_key FOR UPDATE');$s->execute($keys);$s->fetchAll();}}
            $this->pdo->query('SELECT scope_id FROM tenant_design_profiles ORDER BY scope_id FOR UPDATE')->fetchAll();
            $this->pdo->query('SELECT asset_key FROM branding_assets ORDER BY asset_key FOR UPDATE')->fetchAll();
            $snapshot=$this->capture();
            if(!hash_equals($expected,$snapshot['sha256']))throw new PermissionConflict('Die Wenzel-Ausgangswerte wurden inzwischen geändert. Vorschau erneut erstellen.');
            if((int)$this->pdo->query('SELECT COUNT(*) FROM tenant_design_parameter_profiles')->fetchColumn()>0)throw new DomainException('Neue Profile sind bereits vorhanden; kein Überschreiben durch Erstübernahme.');
            $assets=new TenantDesignParameterAssets($this->pdo);
            foreach($snapshot['media'] as $key=>$asset)$snapshot['values']['asset:'.$key]=$assets->store($key,$asset['bytes'],$asset['name']);
            $profiles=[0=>$snapshot['values'],$snapshot['wenzel']=>$snapshot['values']];
            foreach($snapshot['legacy'] as $scope=>$row){
                if($scope===0||$scope===$snapshot['wenzel'])continue;
                // Carry the corresponding existing parameters into the expanded preview. Legacy profiles remain unchanged.
                $oldBase=json_decode($snapshot['legacy'][0]['values_json']??'{}',true,512,JSON_THROW_ON_ERROR);
                $effective=array_replace($oldBase,json_decode($row['values_json'],true,512,JSON_THROW_ON_ERROR));$own=[];
                foreach($effective as $key=>$value)if(isset(TenantDesignParameterCatalog::fields()[$key]))$own[$key]=$value;
                if(!empty($effective['logo'])&&preg_match('~^data:(image/(?:png|jpeg|svg\+xml));base64,(.+)$~D',$effective['logo'],$m)){
                    $ext=['image/png'=>'png','image/jpeg'=>'jpg','image/svg+xml'=>'svg'][$m[1]];$hash=(new TenantDesignParameterAssets($this->pdo,$scope))->store('main_logo',base64_decode($m[2],true)?:'','logo.'.$ext);
                    $own['asset:main_logo']=$own['asset:main_logo_dark']=$hash;
                } elseif (array_key_exists('logo',$effective) && $effective['logo']==='') {
                    $own['asset:main_logo']=$own['asset:main_logo_dark']='';
                }
                $profiles[$scope]=$own;
            }
            foreach($profiles as $scope=>$values){
                if($scope===$snapshot['wenzel'])foreach($values as $key=>$sha)if(str_starts_with($key,'asset:')&&$sha)(new TenantDesignParameterAssets($this->pdo,$scope))->copyFrom($assets,$sha);
                TenantDesignParameterCatalog::validate($values);$json=json_encode($values,JSON_THROW_ON_ERROR);
                $this->pdo->prepare('INSERT INTO tenant_design_parameter_profiles(scope_id,values_json) VALUES(?,?)')->execute([$scope,$json]);
                $this->pdo->prepare('INSERT INTO tenant_design_parameter_history(scope_id,actor_id,before_values,after_values,reason) VALUES(?,?,\'{}\',?,?)')->execute([$scope,$actor,$json,$scope===0?'Wenzel-Ausgangswerte als Grundwert übernommen':'Ausgangsstand gesichert']);
            }
            $this->pdo->prepare('INSERT INTO tenant_design_parameter_import(id,wenzel_tenant_id,source_sha256,actor_id) VALUES(1,?,?,?)')->execute([$snapshot['wenzel'],$snapshot['sha256'],$actor]);
            $this->pdo->commit();return ['already_imported'=>false,'sha256'=>$snapshot['sha256'],'profiles'=>count($profiles)];
        }catch(Throwable $e){if($this->pdo->inTransaction())$this->pdo->rollBack();throw $e;}
    }
}
