<?php
declare(strict_types=1);
namespace App\Tenancy;
use PDO;
use DomainException;
use InvalidArgumentException;
use Throwable;

final class TenantDesignService
{
    public function __construct(private PDO $pdo){}
    public function authorize(int $actor,int $scope,bool $write=false,bool $lock=false): void
    {
        if ((new TenantAdministrationAuthority($this->pdo))->isSysadmin($actor, $lock)) {
            $s=$this->pdo->prepare('SELECT scope_id FROM tenant_design_profiles WHERE scope_id=?');
            $s->execute([$scope]);
            if ($s->fetchColumn() !== false) return;
            if ($scope > 0) {
                $s=$this->pdo->prepare("INSERT IGNORE INTO tenant_design_profiles(scope_id,tenant_id,values_json) SELECT id,id,'{}' FROM app_tenants WHERE id=?");
                $s->execute([$scope]);
                if ($s->rowCount() > 0) return;
            }
            throw new DomainException('Designprofil nicht eingerichtet.');
        }
        // Nutzerentscheidung 30.11.2026 (ZM-2c): Grundwerte (scope 0) pflegt ausschließlich der Sysadmin; Leserechte unverändert.
        if($write&&$scope===0)throw new DomainException('Grundwerte pflegt ausschließlich der Sysadmin.');
        $s=$this->pdo->prepare("SELECT p.can_write FROM tenant_design_permissions p JOIN users u ON u.id=p.user_id WHERE p.user_id=? AND p.scope_id=? AND u.status='active'".($lock?' FOR UPDATE':''));
        $s->execute([$actor,$scope]);$grant=$s->fetchColumn();
        if($grant===false || ($write && !(int)$grant))throw new DomainException('Keine Berechtigung für dieses Mandantendesign.');
    }
    public function contexts(int $actor): array
    {
        if ((new TenantAdministrationAuthority($this->pdo))->isSysadmin($actor)) {
            return $this->pdo->query("SELECT scope_id,1 can_write,'Grundwert' name FROM tenant_design_profiles WHERE scope_id=0 UNION ALL SELECT id scope_id,1 can_write,name FROM app_tenants ORDER BY scope_id")->fetchAll(PDO::FETCH_ASSOC);
        }
        $s=$this->pdo->prepare("SELECT p.scope_id,CASE WHEN p.scope_id=0 THEN 0 ELSE p.can_write END can_write,COALESCE(t.name,'Grundwert') name FROM tenant_design_permissions p JOIN users u ON u.id=p.user_id JOIN tenant_design_profiles d ON d.scope_id=p.scope_id LEFT JOIN app_tenants t ON t.id=d.tenant_id WHERE p.user_id=? AND u.status='active' ORDER BY p.scope_id=0 DESC,p.scope_id");
        $s->execute([$actor]);return $s->fetchAll(PDO::FETCH_ASSOC);
    }
    /** Explicit scopes never fall back to another tenant; default to the first granted tenant. */
    public function patternScope(int $actor, mixed $requested): int
    {
        if ($requested !== null) {
            if (!is_string($requested) || !preg_match('/^(0|[1-9][0-9]*)$/D', $requested)) {
                throw new InvalidArgumentException('Ungültiger Designbezug.');
            }
            $scope = filter_var($requested, FILTER_VALIDATE_INT);
            if ($scope === false) throw new InvalidArgumentException('Ungültiger Designbezug.');
            $this->authorize($actor, $scope);
            return $scope;
        }
        $contexts = $this->contexts($actor);
        foreach ($contexts as $context) {
            if ((int)$context['scope_id'] > 0) return (int)$context['scope_id'];
        }
        if ($contexts) return (int)$contexts[0]['scope_id'];
        throw new DomainException('Keine Berechtigung für ein Mandantendesign.');
    }
    private function raw(int $scope): array
    {
        $s=$this->pdo->prepare('SELECT values_json,revision FROM tenant_design_profiles WHERE scope_id=?');$s->execute([$scope]);$r=$s->fetch(PDO::FETCH_ASSOC);
        if(!$r)throw new DomainException('Designprofil nicht eingerichtet.');
        return ['values'=>json_decode($r['values_json'],true,512,JSON_THROW_ON_ERROR),'revision'=>(int)$r['revision']];
    }
    public function load(int $actor,int $scope): array
    {
        $this->authorize($actor,$scope);
        // Read the inherited values and both revisions from one database snapshot.
        $query=$this->pdo->prepare('SELECT b.values_json base_values,b.revision base_revision,p.values_json own_values,p.revision own_revision FROM tenant_design_profiles b JOIN tenant_design_profiles p ON p.scope_id=? WHERE b.scope_id=0');
        $query->execute([$scope]);$row=$query->fetch(PDO::FETCH_ASSOC);
        if(!$row)throw new DomainException('Designprofil nicht eingerichtet.');
        $base=['values'=>TenantDesignCatalog::validate(json_decode($row['base_values'],true,512,JSON_THROW_ON_ERROR),true),'revision'=>(int)$row['base_revision']];
        $profile=['values'=>TenantDesignCatalog::validate(json_decode($row['own_values'],true,512,JSON_THROW_ON_ERROR),$scope===0),'revision'=>(int)$row['own_revision']];
        $contexts=$this->contexts($actor);$target=array_values(array_filter($contexts,static fn($c)=>(int)$c['scope_id']===$scope))[0];
        $s=$this->pdo->prepare('SELECT id,actor_id,reason,occurred_at FROM tenant_design_history WHERE scope_id=? ORDER BY id DESC LIMIT 20');$s->execute([$scope]);
        return ['target'=>$target,'contexts'=>$contexts,'own'=>$profile['values'],'base'=>$base['values'],'effective'=>array_replace($base['values'],$profile['values']),'version'=>$profile['revision'].':'.$base['revision'],'history'=>$s->fetchAll(PDO::FETCH_ASSOC)];
    }
    public function edit(int $actor,int $scope,array $values,array $own,?string $logo=null): array
    {
        $this->authorize($actor,$scope,true);
        $keys=array_keys(TenantDesignCatalog::FIELDS);$textKeys=array_values(array_diff($keys,['logo']));
        $required=$scope===0?$textKeys:array_values(array_intersect($own,$textKeys));
        if(array_diff($required,array_keys($values))||array_diff(array_keys($values),$textKeys)||array_diff($own,$keys))throw new InvalidArgumentException('Unvollständiges Designformular.');
        $panel=$this->load($actor,$scope);$values['logo']=$logo??($panel['effective']['logo']??'');
        if($scope!==0)$values=array_intersect_key($values,array_flip($own));
        return TenantDesignCatalog::validate($values,$scope===0);
    }
    public function copy(int $actor,int $scope,int $source,array $groups): array
    {
        $this->authorize($actor,$scope,true);$from=$this->load($actor,$source);$to=$this->load($actor,$scope);
        if(!$groups || array_diff($groups,array_keys(TenantDesignCatalog::GROUPS)))throw new InvalidArgumentException('Bitte gültige Designgruppen auswählen.');
        $values=$to['own'];
        foreach(TenantDesignCatalog::FIELDS as $key=>$field)if(in_array($field[1],$groups,true))$values[$key]=$from['effective'][$key];
        return ['values'=>TenantDesignCatalog::validate($values,$scope===0),'source'=>$source,'source_version'=>$from['version']];
    }
    public function restore(int $actor,int $scope,int $history): array
    {
        $this->authorize($actor,$scope,true);$s=$this->pdo->prepare('SELECT after_values FROM tenant_design_history WHERE id=? AND scope_id=?');$s->execute([$history,$scope]);$v=$s->fetchColumn();
        if($v===false)throw new DomainException('Designstand nicht verfügbar.');
        return TenantDesignCatalog::validate(json_decode($v,true,512,JSON_THROW_ON_ERROR),$scope===0);
    }
    public function save(int $actor,int $scope,string $expected,array $values,string $reason,?array $source=null): void
    {
        $values=TenantDesignCatalog::validate($values,$scope===0);$this->pdo->beginTransaction();
        try {
            // Lock base first, then profiles in stable order, including the copy source.
            $ids=array_unique([0,$scope,$source['source']??0]);sort($ids);
            foreach($ids as $id){$s=$this->pdo->prepare('SELECT scope_id FROM tenant_design_profiles WHERE scope_id=? FOR UPDATE');$s->execute([$id]);$s->fetchColumn();}
            $this->authorize($actor,$scope,true,true);$panel=$this->load($actor,$scope);
            if(!hash_equals($panel['version'],$expected))throw new PermissionConflict('Design oder Grundwert wurde inzwischen geändert. Bitte die Vorschau neu erstellen.');
            if($source){$this->authorize($actor,$source['source'],false,true);$from=$this->load($actor,$source['source']);if($from['version']!==$source['source_version'])throw new PermissionConflict('Das Quelldesign wurde geändert. Bitte erneut kopieren.');}
            $before=$panel['own'];ksort($before);
            if($before!==$values) {
                $json=json_encode($values,JSON_THROW_ON_ERROR);
                $s=$this->pdo->prepare('UPDATE tenant_design_profiles SET values_json=?,revision=revision+1 WHERE scope_id=?');$s->execute([$json,$scope]);
                $s=$this->pdo->prepare('INSERT INTO tenant_design_history(scope_id,actor_id,before_values,after_values,reason) VALUES(?,?,?,?,?)');$s->execute([$scope,$actor,json_encode($before,JSON_THROW_ON_ERROR),$json,$reason]);
            }
            $this->pdo->commit();
        }catch(Throwable $e){if($this->pdo->inTransaction())$this->pdo->rollBack();throw $e;}
    }
}
