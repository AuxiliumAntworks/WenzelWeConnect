<?php
declare(strict_types=1);
namespace App\Tenancy;

use App\Auth\SysadminAccess;
use DomainException;
use PDO;
use Throwable;

/** Copies current and historical references in short per-profile transactions, without deleting legacy evidence. */
final class TenantBrandMediaBackfill
{
    public function __construct(private readonly PDO $pdo) {}
    public function run(int $actor,bool $apply=false): array
    {
        if(!SysadminAccess::allows($this->pdo,$actor))throw new DomainException('Aktiver globaler Sysadmin erforderlich.');
        if(!(new TenantDesignParameterAssets($this->pdo))->available())throw new DomainException('Migration 386 fehlt.');
        $scopes=$this->pdo->query('SELECT scope_id FROM tenant_design_parameter_profiles UNION SELECT scope_id FROM tenant_design_parameter_history ORDER BY scope_id')->fetchAll(PDO::FETCH_COLUMN);
        $count=0;$missing=0;
        $legacyAssignment=$this->legacyAssignment($actor,$apply);
        foreach($scopes as $scope){
            $scope=(int)$scope;
            $this->pdo->beginTransaction();
            try{
                // Same profile lock as the design writer: no lost concurrent upload/history.
                $s=$this->pdo->prepare('SELECT values_json FROM tenant_design_parameter_profiles WHERE scope_id=? FOR UPDATE');$s->execute([$scope]);$rows=$s->fetchAll(PDO::FETCH_COLUMN);
                if(!SysadminAccess::allows($this->pdo,$actor,true))throw new DomainException('Sysadmin-Berechtigung entzogen.');
                $s=$this->pdo->prepare('SELECT before_values,after_values FROM tenant_design_parameter_history WHERE scope_id=?');$s->execute([$scope]);
                while($row=$s->fetch(PDO::FETCH_ASSOC)){$rows[]=$row['before_values'];$rows[]=$row['after_values'];}
                $hashes=[];foreach($rows as $json)foreach(json_decode($json,true,512,JSON_THROW_ON_ERROR) as $key=>$sha)if(str_starts_with($key,'asset:')&&is_string($sha)&&preg_match('/^[a-f0-9]{64}$/D',$sha))$hashes[$sha]=true;
                $media=new TenantDesignParameterAssets($this->pdo,$scope);
                foreach(array_keys($hashes) as $sha){
                    $s=$this->pdo->prepare('SELECT sha256 FROM tenant_brand_media WHERE scope_id=? AND sha256=?');$s->execute([$scope,$sha]);
                    if($s->fetchColumn())continue;
                    ++$missing;$media->read($sha);
                    if($apply){$media->copyFrom($media,$sha);++$count;}
                }
                $this->pdo->commit();
            }catch(Throwable $e){if($this->pdo->inTransaction())$this->pdo->rollBack();throw $e;}
        }
        return ['mode'=>$apply?'apply':'read-only','profiles'=>count($scopes),'missing_before'=>$missing,'copied'=>$count,'legacy_assignment'=>$legacyAssignment];
    }
    /** Existing shared branding belongs to Wenzel, as explicitly decided on 06.10.2026. */
    private function legacyAssignment(int $actor,bool $apply): array
    {
        $legacy=(int)$this->pdo->query('SELECT wenzel_tenant_id FROM tenant_design_parameter_import WHERE id=1')->fetchColumn();
        if($legacy<1)return ['status'=>'no_legacy_import','changed'=>false];
        $this->pdo->beginTransaction();
        try{
            $s=$this->pdo->prepare('SELECT scope_id,values_json FROM tenant_design_parameter_profiles WHERE scope_id IN (0,?) ORDER BY scope_id FOR UPDATE');$s->execute([$legacy]);$profiles=[];
            foreach($s->fetchAll(PDO::FETCH_ASSOC) as $row)$profiles[(int)$row['scope_id']]=json_decode($row['values_json'],true,512,JSON_THROW_ON_ERROR);
            if(!SysadminAccess::allows($this->pdo,$actor,true))throw new DomainException('Sysadmin-Berechtigung entzogen.');
            // A marker prevents future deliberately uploaded shared defaults being reclassified on retries.
            $s=$this->pdo->query('SELECT id FROM tenant_brand_media_legacy_assignment WHERE id=1 FOR UPDATE');
            if($s->fetchColumn()){$this->pdo->commit();return ['status'=>'already_assigned','changed'=>false];}
            if(!isset($profiles[0],$profiles[$legacy]))throw new DomainException('Wenzel-/Grundwertprofil fehlt; keine automatische Dateizuordnung.');
            $base=$profiles[0];$own=$profiles[$legacy];$assets=0;
            foreach($base as $key=>$sha){
                if(!str_starts_with($key,'asset:')||!is_string($sha)||!preg_match('/^[a-f0-9]{64}$/D',$sha))continue;
                ++$assets;
                if($apply)(new TenantDesignParameterAssets($this->pdo,$legacy))->copyFrom(new TenantDesignParameterAssets($this->pdo,0),$sha);
                if(!array_key_exists($key,$own))$own[$key]=$sha;
                $base[$key]='';
            }
            if($apply){
                foreach([0=>$base,$legacy=>$own] as $scope=>$values){
                    if($values===$profiles[$scope])continue;
                    $json=json_encode($values,JSON_THROW_ON_ERROR);
                    $this->pdo->prepare('UPDATE tenant_design_parameter_profiles SET values_json=?,revision=revision+1,updated_at=NOW() WHERE scope_id=?')->execute([$json,$scope]);
                    $this->pdo->prepare('INSERT INTO tenant_design_parameter_history(scope_id,actor_id,before_values,after_values,reason) VALUES(?,?,?,?,?)')->execute([$scope,$actor,json_encode($profiles[$scope],JSON_THROW_ON_ERROR),$json,'Altbestand Markenmedien ausschließlich Wenzel zugeordnet (Nutzerentscheid 06.10.2026)']);
                }
                $this->pdo->prepare('INSERT INTO tenant_brand_media_legacy_assignment(id,legacy_tenant_id,actor_id) VALUES(1,?,?)')->execute([$legacy,$actor]);
            }
            $this->pdo->commit();return ['status'=>$apply?'assigned':'preview','legacy_tenant_id'=>$legacy,'assets'=>$assets,'changed'=>$apply&&$assets>0];
        }catch(Throwable $e){if($this->pdo->inTransaction())$this->pdo->rollBack();throw $e;}
    }

}
