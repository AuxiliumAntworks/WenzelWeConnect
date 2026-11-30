<?php
declare(strict_types=1);
namespace App\Tenancy;

use PDO;
use DomainException;
use InvalidArgumentException;
use Throwable;
use App\Auth\SysadminAccess;
use App\Core\Env;

/** Separate from operative design profiles: editing these pages does not switch runtime consumers. */
final class TenantDesignParameters
{
    public function __construct(private readonly PDO $pdo){}
    public static function enabled(): bool {return Env::get('TENANT_DESIGN_PARAMETERS')==='1';}
    /** Effective design values of a tenant (own value before base value, scope 0); null if the profiles are missing. */
    public static function effectiveValues(PDO $pdo,int $tenant): ?array
    {
        if($tenant<1||!\App\Core\DatabaseSchema::cachedTableExists($pdo,'tenant_design_parameter_profiles'))return null;
        $s=$pdo->prepare('SELECT b.values_json base_values,p.values_json own_values FROM tenant_design_parameter_profiles b LEFT JOIN tenant_design_parameter_profiles p ON p.scope_id=? WHERE b.scope_id=0');
        $s->execute([$tenant]);$row=$s->fetch(PDO::FETCH_ASSOC);
        if(!$row)return null;
        return array_replace((array)json_decode((string)$row['base_values'],true,512,JSON_THROW_ON_ERROR),(array)json_decode((string)($row['own_values']??'{}'),true,512,JSON_THROW_ON_ERROR));
    }
    public function authorize(int $actor,int $scope,bool $write=false,bool $lock=false): void
    {
        if($scope<0)throw new DomainException('Ungültiges Designprofil.');
        if($scope>0){$s=$this->pdo->prepare('SELECT id FROM app_tenants WHERE id=?'.($lock?' FOR UPDATE':''));$s->execute([$scope]);if(!$s->fetchColumn())throw new DomainException('Mandant nicht gefunden.');}
        if(SysadminAccess::allows($this->pdo,$actor,$lock))return;
        // Nutzerentscheidung 30.11.2026 (ZM-2c): Grundwerte (scope 0) pflegt ausschließlich der Sysadmin; Leserechte unverändert.
        if($write&&$scope===0)throw new DomainException('Grundwerte pflegt ausschließlich der Sysadmin.');
        $s=$this->pdo->prepare("SELECT p.can_write FROM tenant_design_permissions p JOIN users u ON u.id=p.user_id AND u.status='active' WHERE p.user_id=? AND p.scope_id=?".($lock?' FOR UPDATE':''));
        $s->execute([$actor,$scope]);$grant=$s->fetchColumn();
        if($grant===false||($write&&!(int)$grant))throw new DomainException('Keine Berechtigung für dieses Mandantendesign.');
    }
    public function contexts(int $actor): array
    {
        if(SysadminAccess::allows($this->pdo,$actor))return $this->pdo->query("SELECT 0 scope_id,'Grundwert' name,1 can_write UNION ALL SELECT id,name,1 FROM app_tenants ORDER BY scope_id")->fetchAll(PDO::FETCH_ASSOC);
        $s=$this->pdo->prepare("SELECT p.scope_id,COALESCE(t.name,'Grundwert') name,CASE WHEN p.scope_id=0 THEN 0 ELSE p.can_write END can_write FROM tenant_design_permissions p JOIN users u ON u.id=p.user_id AND u.status='active' LEFT JOIN app_tenants t ON t.id=p.scope_id WHERE p.user_id=? AND (p.scope_id=0 OR t.id IS NOT NULL) ORDER BY p.scope_id");$s->execute([$actor]);return $s->fetchAll(PDO::FETCH_ASSOC);
    }
    public function scope(int $actor,mixed $requested): int
    {
        if($requested===null){foreach($this->contexts($actor) as $c)if((int)$c['scope_id']>0)return (int)$c['scope_id'];$requested='0';}
        if(!is_scalar($requested)||!preg_match('/^(0|[1-9][0-9]{0,9})$/D',(string)$requested)||(float)$requested>4294967295)throw new InvalidArgumentException('Ungültiges Designprofil.');
        $scope=(int)$requested;$this->authorize($actor,$scope);return $scope;
    }
    public function load(int $actor,int $scope): array
    {
        $this->authorize($actor,$scope);
        $s=$this->pdo->prepare('SELECT b.values_json base_values,b.revision base_revision,p.values_json own_values,p.revision own_revision FROM tenant_design_parameter_profiles b LEFT JOIN tenant_design_parameter_profiles p ON p.scope_id=? WHERE b.scope_id=0');$s->execute([$scope]);$row=$s->fetch(PDO::FETCH_ASSOC);
        if(!$row)throw new DomainException('Wenzel-Grundwerte sind noch nicht übernommen.');
        $base=json_decode($row['base_values'],true,512,JSON_THROW_ON_ERROR);$own=json_decode($row['own_values']??'{}',true,512,JSON_THROW_ON_ERROR);
        $s=$this->pdo->prepare('SELECT id,actor_id,reason,occurred_at FROM tenant_design_parameter_history WHERE scope_id=? ORDER BY id DESC LIMIT 20');$s->execute([$scope]);
        $canWrite=false;foreach($this->contexts($actor) as $c)if((int)$c['scope_id']===$scope)$canWrite=(bool)$c['can_write'];
        return ['scope'=>$scope,'base'=>$base,'own'=>$own,'effective'=>array_replace($base,$own),'version'=>(int)($row['own_revision']??0).':'.(int)$row['base_revision'],'can_write'=>$canWrite,'history'=>$s->fetchAll(PDO::FETCH_ASSOC)];
    }
    public function save(int $actor,int $scope,string $expected,string $page,array $post,array $files=[],?array $copy=null,?int $restore=null,?callable $globalSave=null): void
    {
        $keys=TenantDesignParameterCatalog::keys($page);
        if(!$keys)throw new InvalidArgumentException('Unbekannter Designbereich.');
        if($this->pdo->inTransaction())throw new DomainException('Design benötigt eine eigene Transaktion.');
        $this->pdo->beginTransaction();
        try{
            $ids=array_unique([0,$scope,$copy['scope']??0]);sort($ids,SORT_NUMERIC);
            foreach($ids as $id){$s=$this->pdo->prepare('SELECT scope_id FROM tenant_design_parameter_profiles WHERE scope_id=? FOR UPDATE');$s->execute([$id]);$s->fetchColumn();}
            $this->authorize($actor,$scope,true,true);
            $panel=$this->load($actor,$scope);
            if(!hash_equals($panel['version'],$expected))throw new PermissionConflict('Design oder Grundwert wurde inzwischen geändert. Bitte neu laden.');
            $values=$panel['own'];$source=null;$reason='Designwerte gespeichert: '.$page;
            if($copy){
                $this->authorize($actor,(int)$copy['scope'],false,true);$from=$this->load($actor,(int)$copy['scope']);
                if(!hash_equals($from['version'],(string)$copy['version']))throw new PermissionConflict('Die Kopiervorlage wurde inzwischen geändert. Bitte neu laden.');
                $source=$from['effective'];$reason='Bereich kopiert von Profil '.(int)$copy['scope'].': '.$page;
            }elseif($restore!==null){
                $s=$this->pdo->prepare('SELECT after_values FROM tenant_design_parameter_history WHERE id=? AND scope_id=?');$s->execute([$restore,$scope]);$raw=$s->fetchColumn();
                if($raw===false)throw new DomainException('Designstand nicht gefunden.');
                $source=json_decode($raw,true,512,JSON_THROW_ON_ERROR);$reason='Bereich wiederhergestellt aus Stand '.$restore.': '.$page;
            }
            if(!isset($post['own'])||!is_array($post['own']))$post['own']=[];
            if(array_diff(array_keys($post['own']),$keys))throw new DomainException('Fremder Designbereich im Formular.');
            if($source===null){
                if(!is_array($post['present']??null)||array_diff($post['present'],$keys))throw new DomainException('Designfelder fehlen oder gehören zu einem anderen Bereich.');
                $keys=array_values(array_unique($post['present']));
            }
            foreach($keys as $key){
                if($source!==null){
                    if($copy&&str_starts_with($key,'asset:')&&empty($post['copy_media']))continue;
                    if(array_key_exists($key,$source)){
                        $values[$key]=$source[$key];
                        if($copy&&str_starts_with($key,'asset:')&&$source[$key]) (new TenantDesignParameterAssets($this->pdo,$scope))->copyFrom(new TenantDesignParameterAssets($this->pdo,(int)$copy['scope']),$source[$key]);
                    }else unset($values[$key]);
                    continue;
                }
                if($scope>0&&!isset($post['own'][$key])){unset($values[$key]);continue;}
                $field=TenantDesignParameterCatalog::fields()[$key];
                if($field['type']==='asset'){
                    $assetKey=substr($key,6);$input=array_search($assetKey,TenantDesignParameterCatalog::FILES,true);$file=$files[$input]??[];
                    if(($file['error']??UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_NO_FILE)$values[$key]=(new TenantDesignParameterAssets($this->pdo,$scope))->upload($assetKey,$file);
                    elseif(isset($post['clear_media'][$assetKey]))$values[$key]='';
                    else $values[$key]=$panel['effective'][$key]??null;
                    continue;
                }
                $input=$key==='toast_duration_ms'?'toast_duration_seconds':$key;
                if($field['type']==='bool')$value=isset($post[$input])?'1':'0';
                elseif(!array_key_exists($input,$post)){
                    // A non-rendered legacy setting must not be erased by a page save.
                    continue;
                }elseif(!is_scalar($post[$input]))throw new InvalidArgumentException('Ungültiger Feldwert.');
                else $value=trim((string)$post[$input]);
                if($key==='toast_duration_ms')$value=(string)round((float)str_replace(',','.',$value)*1000);
                elseif(in_array($field['type'],['number','spacing'],true))$value=str_replace(',','.',$value);
                if(in_array($key,['customer_portal_footer_text','customer_document_meta_rows'],true))$value=TenantDesignParameterText::plain($value);
                if($key==='pdf_footer_left_template')$value=\App\Services\PdfFooterTemplateService::normalize($value);
                $values[$key]=$value;
            }
            $values=TenantDesignParameterCatalog::validate($values);
            TenantDesignParameterCatalog::validateEffective(array_replace($panel['base'],$values));
            foreach($values as $key=>$value)if(str_starts_with($key,'asset:')&&$value){$media=new TenantDesignParameterAssets($this->pdo,$scope);$media->read($value);$media->copyFrom($media,$value);}
            $before=$panel['own'];ksort($before);
            if($before!==$values){
                $json=json_encode($values,JSON_THROW_ON_ERROR);
                $s=$this->pdo->prepare('INSERT INTO tenant_design_parameter_profiles(scope_id,values_json,revision) VALUES(?,?,1) ON DUPLICATE KEY UPDATE values_json=VALUES(values_json),revision=revision+1,updated_at=NOW()');$s->execute([$scope,$json]);
                $s=$this->pdo->prepare('INSERT INTO tenant_design_parameter_history(scope_id,actor_id,before_values,after_values,reason) VALUES(?,?,?,?,?)');$s->execute([$scope,$actor,json_encode($before,JSON_THROW_ON_ERROR),$json,$reason]);
            }
            if($globalSave!==null)$globalSave();
            $this->pdo->commit();
        }catch(Throwable $e){
            if($this->pdo->inTransaction())$this->pdo->rollBack();
            if($e instanceof \PDOException && in_array((int)($e->errorInfo[1]??0),[1205,1213],true))throw new PermissionConflict('Das Design wird gerade parallel geändert. Bitte neu laden.');
            throw $e;
        }
    }
}
