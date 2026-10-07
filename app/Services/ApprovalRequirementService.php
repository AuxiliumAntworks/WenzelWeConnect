<?php
declare(strict_types=1);
namespace App\Services;

use App\Auth\SysadminAccess;
use App\Core\DatabaseSchema;
use App\Tenancy\PermissionConflict;
use PDO;
use DomainException;
use InvalidArgumentException;

/** Live workflow policy; never grants data access, send rights or an approval decision. */
final class ApprovalRequirementService
{
    public const FIELDS = ['offers'=>'offer_approval_required','tenders'=>'tender_approval_required'];

    public function __construct(private readonly PDO $pdo) {}

    public function available(): bool
    {
        return DatabaseSchema::hasColumn($this->pdo,'users','offer_approval_required')
            && DatabaseSchema::hasColumn($this->pdo,'roles','offer_approval_required')
            && DatabaseSchema::tableExists($this->pdo,'workflow_approval_policy_audit');
    }

    /** Read snapshots may explicitly disable locks; existing write callers retain locking. */
    public function required(int $actor,string $module,?int $tenant=null,bool $lock=true): bool
    {
        $field=self::FIELDS[$module]??throw new InvalidArgumentException('Unbekannter Freigabebereich.');
        if(!$this->available())return true;
        $lock=$lock&&$this->pdo->inTransaction()?' FOR UPDATE':'';
        $s=$this->pdo->prepare("SELECT status,$field FROM users WHERE id=?".$lock);$s->execute([$actor]);$user=$s->fetch(PDO::FETCH_ASSOC);
        if(!$user||$user['status']!=='active')throw new DomainException('Benutzer ist nicht aktiv.');
        if($user[$field]!==null)return (bool)$user[$field];
        if($tenant&&DatabaseSchema::hasColumn($this->pdo,'tenant_roles',$field)){
            $s=$this->pdo->prepare("SELECT r.$field FROM tenant_user_roles ur JOIN tenant_roles r ON r.id=ur.role_id AND r.tenant_id=ur.tenant_id JOIN user_tenant_memberships m ON m.user_id=ur.user_id AND m.tenant_id=ur.tenant_id AND m.status='active' WHERE ur.user_id=? AND ur.tenant_id=? AND r.$field IS NOT NULL".$lock);
            $s->execute([$actor,$tenant]);$values=$s->fetchAll(PDO::FETCH_COLUMN);
            if($values)return (bool)max($values);
        }
        $s=$this->pdo->prepare("SELECT r.$field FROM user_roles ur JOIN roles r ON r.id=ur.role_id WHERE ur.user_id=? AND r.$field IS NOT NULL".$lock);
        $s->execute([$actor]);$values=$s->fetchAll(PDO::FETCH_COLUMN);
        return $values?(bool)max($values):$module==='offers';
    }

    /** Missing controls from an already open form must not overwrite policy. */
    public static function input(array $input): array
    {
        $result=[];
        foreach(self::FIELDS as $module=>$field){
            if(!array_key_exists($field,$input))continue;
            if(!is_string($input[$field])||!in_array($input[$field],['inherit','0','1'],true))throw new InvalidArgumentException('Freigabepflicht prüfen.');
            $result[$module]=$input[$field]==='inherit'?null:(int)$input[$field];
        }
        return $result;
    }

    public static function values(array $row): array
    {
        $values=[];foreach(self::FIELDS as $module=>$field)$values[$module]=isset($row[$field])?(int)$row[$field]:null;
        return $values;
    }

    public static function expected(array $input): array
    {
        if(!is_string($input['approval_policy_expected']??null))throw new InvalidArgumentException('Freigaberegel bitte neu öffnen.');
        $values=json_decode($input['approval_policy_expected'],true);
        if(!is_array($values)||array_diff(array_keys($values),array_keys(self::FIELDS)))throw new InvalidArgumentException('Ungültiger Regelstand.');
        foreach($values as $value)if(!in_array($value,[null,0,1],true))throw new InvalidArgumentException('Ungültiger Regelstand.');
        return $values;
    }

    public function saveTenantRole(int $actor,int $tenant,int $role,string $module,?int $value,?int $expected): void
    {
        $field=self::FIELDS[$module]??throw new InvalidArgumentException('Unbekannter Bereich.');
        if(!in_array($value,[null,0,1],true))throw new InvalidArgumentException('Ungültige Freigaberegel.');
        $this->pdo->beginTransaction();
        try{
            $authority=new \App\Tenancy\TenantAdministrationAuthority($this->pdo);
            $authority->requireScope($actor,$tenant,$module,3);
            if(!$authority->isSysadmin($actor,true)){
                $s=$this->pdo->prepare('SELECT role_id FROM tenant_user_roles WHERE user_id=? AND tenant_id=? AND role_id=? FOR UPDATE');$s->execute([$actor,$tenant,$role]);
                if($s->fetchColumn())throw new DomainException('Eigene Rollenstandards dürfen nicht verändert werden.');
            }
            $s=$this->pdo->prepare("SELECT $field FROM tenant_roles WHERE id=? AND tenant_id=? FOR UPDATE");$s->execute([$role,$tenant]);$row=$s->fetch(PDO::FETCH_ASSOC);
            if(!$row)throw new DomainException('Rolle gehört nicht zum Mandanten.');
            $old=$row[$field]===null?null:(int)$row[$field];
            if($old!==$expected)throw new PermissionConflict('Freigaberegel wurde inzwischen geändert.');
            if($old!==$value){
                $this->pdo->prepare("UPDATE tenant_roles SET $field=? WHERE id=? AND tenant_id=?")->execute([$value,$role,$tenant]);
                $this->pdo->prepare('INSERT INTO workflow_approval_policy_audit(actor_id,subject_type,subject_id,tenant_id,module_code,before_value,after_value) VALUES(?,?,?,?,?,?,?)')->execute([$actor,'tenant_role',$role,$tenant,$module,$old,$value]);
            }
            $this->pdo->commit();
        }catch(\Throwable $error){if($this->pdo->inTransaction())$this->pdo->rollBack();throw $error;}
    }

    /** Global role/user editors call this inside their existing write transaction. */
    public function save(int $actor,string $type,int $subject,array $values,array $expected): void
    {
        if(!$values)return;
        if(!$this->pdo->inTransaction())throw new \LogicException('Freigaberegel benötigt eine Transaktion.');
        if(!$this->available())throw new DomainException('Freigaberegeln sind noch nicht eingerichtet.');
        if(!in_array($type,['user','role'],true)||$subject<1)throw new InvalidArgumentException('Ungültiger Regelbezug.');
        $actorSysadmin=SysadminAccess::allows($this->pdo,$actor,true);
        $s=$this->pdo->prepare("SELECT u.id FROM users u WHERE u.id=? AND u.status='active' AND (EXISTS(SELECT 1 FROM user_roles ur JOIN roles r ON r.id=ur.role_id WHERE ur.user_id=u.id AND r.code IN ('sysadmin','superadmin')) OR EXISTS(SELECT 1 FROM user_roles ur JOIN role_permissions rp ON rp.role_id=ur.role_id JOIN permissions p ON p.id=rp.permission_id WHERE ur.user_id=u.id AND p.code='users.manage')) FOR UPDATE");
        $s->execute([$actor]);if(!$s->fetchColumn()&&!$actorSysadmin)throw new DomainException('Kein Recht zur Benutzer- und Rollenverwaltung.');
        $table=$type==='user'?'users':'roles';
        $s=$this->pdo->prepare("SELECT * FROM $table WHERE id=? FOR UPDATE");$s->execute([$subject]);$row=$s->fetch(PDO::FETCH_ASSOC);
        if(!$row)throw new DomainException('Benutzer oder Rolle nicht verfügbar.');
        $targetSysadmin=$type==='user'?SysadminAccess::allows($this->pdo,$subject):(strtolower((string)$row['code'])==='sysadmin'||strtolower((string)($row['name']??''))==='sysadmin');
        if($targetSysadmin&&!SysadminAccess::allows($this->pdo,$actor,true))throw new DomainException('Sysadmin-Regeln dürfen nur Sysadmins ändern.');
        foreach($values as $module=>$value){
            $field=self::FIELDS[$module]??throw new InvalidArgumentException('Unbekannter Freigabebereich.');
            if(!in_array($value,[null,0,1],true))throw new InvalidArgumentException('Ungültige Freigaberegel.');
            $old=$row[$field]===null?null:(int)$row[$field];
            if(!array_key_exists($module,$expected)||$old!==$expected[$module])throw new PermissionConflict('Freigaberegel wurde inzwischen geändert. Bitte neu laden.');
            if($old===$value)continue;
            $this->pdo->prepare("UPDATE $table SET $field=? WHERE id=?")->execute([$value,$subject]);
            $this->pdo->prepare('INSERT INTO workflow_approval_policy_audit(actor_id,subject_type,subject_id,module_code,before_value,after_value) VALUES(?,?,?,?,?,?)')->execute([$actor,$type,$subject,$module,$old,$value]);
        }
    }
}
