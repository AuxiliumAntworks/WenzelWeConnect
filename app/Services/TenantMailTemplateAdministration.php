<?php
declare(strict_types=1);
namespace App\Services;

use App\Auth\SysadminAccess;
use App\Tenancy\PermissionConflict;
use PDO;
use DomainException;
use InvalidArgumentException;
use Throwable;

final class TenantMailTemplateAdministration
{
    public function __construct(private readonly PDO $pdo) {}

    public function authorize(int $actor,int $tenant,bool $lock=false): void
    {
        if(SysadminAccess::allows($this->pdo,$actor,$lock)) {
            if($tenant===0)return;
            $s=$this->pdo->prepare('SELECT id FROM app_tenants WHERE id=?'.($lock?' FOR UPDATE':''));$s->execute([$tenant]);
            if($s->fetchColumn())return;
        } elseif($tenant>0) {
            $s=$this->pdo->prepare("SELECT u.id FROM users u
                JOIN user_tenant_memberships m ON m.user_id=u.id AND m.tenant_id=? AND m.status='active'
                JOIN app_tenants t ON t.id=m.tenant_id AND t.access_enabled=1
                JOIN user_roles ur ON ur.user_id=u.id JOIN roles r ON r.id=ur.role_id
                LEFT JOIN role_permissions rp ON rp.role_id=r.id LEFT JOIN permissions p ON p.id=rp.permission_id
                WHERE u.id=? AND u.status='active' AND (p.code='settings.mail' OR LOWER(r.code)='superadmin' OR LOWER(r.name)='superadmin')".($lock?' FOR UPDATE':''));
            $s->execute([$tenant,$actor]);if($s->fetchColumn())return;
        }
        throw new DomainException('Keine Berechtigung für die Mailvorlagen dieses Mandanten.');
    }

    public function contexts(int $actor): array
    {
        $rows=$this->pdo->query('SELECT id,name FROM app_tenants ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);$result=[];
        if(SysadminAccess::allows($this->pdo,$actor))$result[]=['id'=>0,'name'=>'Grundwert'];
        foreach($rows as $row){try{$this->authorize($actor,(int)$row['id']);$result[]=$row;}catch(DomainException){}}
        return $result;
    }

    public function load(int $actor,int $tenant): array
    {
        $this->authorize($actor,$tenant);
        $own=TenantMailTemplateStore::set($this->pdo,$tenant);$base=TenantMailTemplateStore::set($this->pdo,0);
        $groups=MailTemplateSettingsService::fields();
        foreach($groups as &$group)foreach($group['fields'] as $key=>&$field){
            $field['base_value']=$base['values'][$key]??TenantMailTemplateStore::default($key);
            $field['inheritable']=TenantMailTemplateStore::inheritable($key);
            if(!$field['inheritable'])$field['base_value']='';
            $field['own']=array_key_exists($key,$own['values'])||!$field['inheritable'];
            $field['value']=$field['own']?($own['values'][$key]??(string)$field['default']):$field['base_value'];
        }unset($field,$group);
        return ['groups'=>$groups,'revision'=>$own['revision'],'base_revision'=>$base['revision']];
    }

    public function save(int $actor,int $tenant,int $expected,int $baseExpected,array $input): void
    {
        $sources=$input['sources']??[];
        // Forms opened before the 27.11.2026 upload do not know the tender approval template:
        // keep an existing own value, otherwise leave the key inherited (no lost input, no forced value).
        foreach([TenderApprovalMessage::SUBJECT_KEY,TenderApprovalMessage::BODY_KEY] as $added){
            if(array_key_exists($added,$input))continue;
            $current=TenantMailTemplateStore::set($this->pdo,$tenant)['values'];
            $input[$added]=array_key_exists($added,$current)?(string)$current[$added]:TenantMailTemplateStore::default($added);
            if(is_array($sources)&&$tenant>0)$sources[$added]=array_key_exists($added,$current)?'own':'base';
            if($tenant===0&&!array_key_exists($added,$current))$input['__unset'][]=$added;
        }
        $unset=$input['__unset']??[];unset($input['__unset']);
        if(is_array($sources)&&$tenant>0)foreach(TenantMailTemplateStore::catalog() as $key=>$meta)if(TenantMailTemplateStore::inheritable($key)&&($sources[$key]??null)==='base')$input[$key]=TenantMailTemplateStore::default($key);
        if($tenant===0)foreach(TenantMailTemplateStore::catalog() as $key=>$meta)if(!TenantMailTemplateStore::inheritable($key)&&!array_key_exists($key,$input))$input[$key]='';
        $values=MailTemplateSettingsService::validatedValues($input);
        foreach($unset as $key)unset($values[$key]);
        if(!is_array($sources))throw new InvalidArgumentException('Ungültige Vorlagenquelle.');
        foreach($values as $key=>$value)if(!TenantMailTemplateStore::inheritable($key)&&$tenant===0){if($value!=='')throw new InvalidArgumentException('Empfängeradressen werden ausschließlich je Mandant gespeichert.');unset($values[$key]);}
        if($tenant>0)foreach($values as $key=>$value){
            if(!TenantMailTemplateStore::inheritable($key))continue;
            if(!in_array($sources[$key]??null,['own','base'],true))throw new InvalidArgumentException('Vorlagenquelle fehlt. Bitte das Formular neu laden.');
            if($sources[$key]==='base')unset($values[$key]);
        }
        $this->pdo->beginTransaction();
        try{
            // One lock order for base/tenant edits and activation. Protect new sets too.
            $this->pdo->query('SELECT id FROM mail_template_binding WHERE id=1 FOR UPDATE')->fetchColumn();
            if(!TenantMailTemplateStore::active($this->pdo))throw new PermissionConflict('Mandantenvorlagen sind noch nicht aktiviert.');
            $this->authorize($actor,$tenant,true);
            $own=TenantMailTemplateStore::set($this->pdo,$tenant,true);$base=TenantMailTemplateStore::set($this->pdo,0,true);
            if($own['revision']!==$expected || $base['revision']!==$baseExpected)throw new PermissionConflict('Die Vorlagen wurden inzwischen geändert. Ihre Eingaben wurden nicht überschrieben. Bitte den aktuellen Stand in einem weiteren Tab vergleichen.');
            (new MailFooterCatalog($this->pdo))->validateSelections($values);
            foreach($own['values'] as $key=>$value)if((MailFooterService::isSelection($key)||str_starts_with($key,'cooperation_mail_')||$key==='public_request_document_order_internal_to')&&!array_key_exists($key,$input))$values[$key]=$value;
            $json=json_encode($values,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);
            $s=$this->pdo->prepare('INSERT INTO tenant_mail_templates(tenant_id,values_json,revision,updated_by) VALUES(?,?,1,?) ON DUPLICATE KEY UPDATE values_json=VALUES(values_json),revision=revision+1,updated_by=VALUES(updated_by),updated_at=NOW(6)');$s->execute([$tenant,$json,$actor]);
            $s=$this->pdo->prepare('INSERT INTO tenant_mail_template_audit(tenant_id,actor_id,before_values,after_values) VALUES(?,?,?,?)');$s->execute([$tenant,$actor,json_encode($own['values'],JSON_THROW_ON_ERROR),$json]);
            $this->pdo->commit();
        }catch(Throwable $e){if($this->pdo->inTransaction())$this->pdo->rollBack();throw $e;}
    }
}
