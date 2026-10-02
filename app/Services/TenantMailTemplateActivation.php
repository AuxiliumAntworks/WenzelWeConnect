<?php
declare(strict_types=1);
namespace App\Services;
use App\Auth\SysadminAccess;
use PDO;
use DomainException;
use Throwable;

/** Import exactly once; existing offer_settings remain the rollback evidence. */
final class TenantMailTemplateActivation
{
    public function __construct(private readonly PDO $pdo) {}
    public function inspect(): array
    {
        $row=$this->pdo->query("SELECT t.id,t.name FROM app_tenants t JOIN tenant_operation_primary p ON p.tenant_id=t.id AND p.id=1 WHERE t.code='wenzel'")->fetch(PDO::FETCH_ASSOC);
        if(!$row)throw new DomainException('Der primäre Wenzel-Mandant ist nicht eindeutig bestätigt.');
        $binding=TenantMailTemplateStore::binding($this->pdo);
        if($binding&&(int)$binding['legacy_tenant_id']!==(int)$row['id'])throw new DomainException('Bestehende Vorlagenbindung weicht vom primären Mandanten ab.');
        return ['tenant'=>(int)$row['id'],'name'=>$row['name'],'active'=>(bool)($binding['is_active']??false),'template_fields'=>count(TenantMailTemplateStore::catalog())];
    }
    public function activate(int $actor): array
    {
        $this->pdo->beginTransaction();
        try{
            if(!SysadminAccess::allows($this->pdo,$actor,true))throw new DomainException('Aktiver globaler Sysadmin erforderlich.');
            $this->pdo->query('SELECT id FROM tenant_operation_primary WHERE id=1 FOR UPDATE')->fetchColumn();
            $preview=$this->inspect();$tenant=$preview['tenant'];
            $this->pdo->prepare('INSERT IGNORE INTO mail_template_binding(id,legacy_tenant_id) VALUES(1,?)')->execute([$tenant]);
            $this->pdo->query('SELECT id FROM mail_template_binding WHERE id=1 FOR UPDATE')->fetchColumn();
            if(TenantMailTemplateStore::active($this->pdo)){$this->pdo->commit();return $preview+['changed'=>false];}
            if(TenantMailTemplateStore::set($this->pdo,$tenant)['revision']!==0 || TenantMailTemplateStore::set($this->pdo,0)['revision']!==0)throw new DomainException('Vorlagenziel ist bereits befüllt; kein Überschreiben möglich.');
            $source=[];
            foreach($this->pdo->query('SELECT setting_key,setting_value FROM offer_settings WHERE is_active=1 FOR UPDATE')->fetchAll(PDO::FETCH_ASSOC) as $r)if(TenantMailTemplateStore::contains($r['setting_key']))$source[$r['setting_key']]=$r['setting_value'];
            $base=[];$own=[];
            foreach(TenantMailTemplateStore::catalog() as $key=>$field){
                $base[$key]=TenantMailTemplateStore::default($key);
                // Null retains the original, consumer-specific fallback until the next explicit edit.
                $own[$key]=isset($source[$key])&&$source[$key]!==''?$source[$key]:null;
            }
            foreach([0=>$base,$tenant=>$own] as $id=>$values){
                $json=json_encode($values,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);
                $this->pdo->prepare('INSERT INTO tenant_mail_templates(tenant_id,values_json,updated_by) VALUES(?,?,?)')->execute([$id,$json,$actor]);
                $this->pdo->prepare("INSERT INTO tenant_mail_template_audit(tenant_id,actor_id,before_values,after_values) VALUES(?,?,'{}',?)")->execute([$id,$actor,$json]);
            }
            $this->pdo->exec('UPDATE mail_template_binding SET is_active=1,imported_at=NOW(6) WHERE id=1');
            $this->pdo->commit();return $this->inspect()+['changed'=>true];
        }catch(Throwable $error){if($this->pdo->inTransaction())$this->pdo->rollBack();throw $error;}
    }
}
