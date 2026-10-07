<?php
declare(strict_types=1);
namespace App\Tenancy;
use DomainException;
use PDO;
use Throwable;

/** Repeatable baseline adoption. Never enables another tenant or changes an offer. */
final class TenantContactInstaller
{
    public function __construct(private readonly PDO $pdo) {}
    public function inspect(): array
    {
        $ambiguous=(int)$this->pdo->query('SELECT COUNT(*) FROM (SELECT contact_id FROM tenant_internal_contacts GROUP BY contact_id HAVING COUNT(*)<>1) x')->fetchColumn();
        $unmapped=(int)$this->pdo->query('SELECT COUNT(*) FROM wenzel_contacts c WHERE NOT EXISTS(SELECT 1 FROM tenant_internal_contacts m WHERE m.contact_id=c.id)')->fetchColumn();
        $missing=(int)$this->pdo->query('SELECT COUNT(*) FROM wenzel_contacts c WHERE NOT EXISTS(SELECT 1 FROM tenant_contact_settings s WHERE s.contact_id=c.id)')->fetchColumn();
        $conflicts=(int)$this->pdo->query('SELECT COUNT(*) FROM tenant_contact_settings s JOIN tenant_internal_contacts m ON m.contact_id=s.contact_id WHERE m.tenant_id<>s.tenant_id')->fetchColumn();
        return ['ambiguous'=>$ambiguous,'unmapped'=>$unmapped,'missing_profiles'=>$missing,'ownership_conflicts'=>$conflicts,'can_prepare'=>$ambiguous===0&&$conflicts===0];
    }

    public function prepare(int $actor,bool $activate=false): array
    {
        TenantContactScope::lockRollout($this->pdo);
        try {
        if(TenantContactScope::enabled($this->pdo))throw new DomainException('Bestandsübernahme vor Aktivierung ausführen.');
        $this->pdo->exec('SET TRANSACTION ISOLATION LEVEL SERIALIZABLE');$this->pdo->beginTransaction();
        try{
            if(!\App\Auth\SysadminAccess::allows($this->pdo,$actor,true))throw new DomainException('Bestandsübernahme erfordert einen aktiven globalen Sysadmin.');
            $tenant=TenantContactScope::legacyTenant($this->pdo);
            $contacts=$this->pdo->query('SELECT * FROM wenzel_contacts ORDER BY id FOR UPDATE')->fetchAll(PDO::FETCH_ASSOC);
            $departments=$this->pdo->query('SELECT * FROM wenzel_contact_departments ORDER BY id FOR UPDATE')->fetchAll(PDO::FETCH_ASSOC);
            $before=$this->inspect();if(!$before['can_prepare'])throw new DomainException('Mehrdeutige Kontaktzuordnung. Keine Bestandsübernahme.');
            foreach($contacts as $contact){
                $id=(int)$contact['id'];$s=$this->pdo->prepare('SELECT tenant_id FROM tenant_internal_contacts WHERE contact_id=?');$s->execute([$id]);$owner=$s->fetchColumn();
                if($owner===false){$owner=$tenant;$this->pdo->prepare('INSERT INTO tenant_internal_contacts(tenant_id,contact_id) VALUES(?,?)')->execute([$owner,$id]);}
                $s=$this->pdo->prepare('SELECT revision FROM tenant_contact_settings WHERE contact_id=?');$s->execute([$id]);$revision=$s->fetchColumn();if($revision!==false&&(int)$revision>0)continue;
                $signature=(string)($contact['signature_text']??'');
                if((int)$owner===$tenant){
                    $s=$this->pdo->prepare("SELECT signature_text FROM users WHERE wenzel_contact_id=? AND signature_text IS NOT NULL AND TRIM(signature_text)<>'' ORDER BY FIELD(status,'active','invited','locked','disabled'),name LIMIT 1 FOR UPDATE");$s->execute([$id]);$user=$s->fetchColumn();
                    if($user!==false)$signature=(string)$user;
                }
                $this->pdo->prepare('INSERT INTO tenant_contact_settings(contact_id,tenant_id,signature_text) VALUES(?,?,?) ON DUPLICATE KEY UPDATE signature_text=VALUES(signature_text)')->execute([$id,(int)$owner,$signature]);
            }
            $legacyConfigured=\App\Services\DepartmentAreaLeadService::configured($this->pdo);
            $legacyRows=\App\Services\OfferContactAreaService::roleRows($this->pdo,'area_lead');
            foreach($departments as $department){
                $id=(int)$department['id'];$s=$this->pdo->prepare('SELECT revision FROM tenant_department_contact_settings WHERE tenant_id=? AND department_id=?');$s->execute([$tenant,$id]);$revision=$s->fetchColumn();if($revision!==false&&(int)$revision>0)continue;
                $mail=(int)($department['order_mail_contact_id']??0);
                if($mail)TenantContactScope::requireContact($this->pdo,$tenant,$mail,false);
                $this->pdo->prepare('INSERT INTO tenant_department_contact_settings(tenant_id,department_id,order_mail_contact_id) VALUES(?,?,?) ON DUPLICATE KEY UPDATE order_mail_contact_id=VALUES(order_mail_contact_id)')->execute([$tenant,$id,$mail?:null]);
                $this->pdo->prepare('DELETE FROM tenant_department_contact_leads WHERE tenant_id=? AND department_id=?')->execute([$tenant,$id]);
                $s=$this->pdo->prepare('SELECT contact_id FROM wenzel_department_leads WHERE department_id=? ORDER BY contact_id');$s->execute([$id]);
                $leaders=$s->fetchAll(PDO::FETCH_COLUMN);
                if(!array_key_exists($id,$legacyConfigured))$leaders=array_column(array_filter($legacyRows,static fn(array $row):bool=>(int)($row['department_id']??0)===$id),'contact_id');
                foreach(array_unique($leaders) as $contact){TenantContactScope::requireContact($this->pdo,$tenant,(int)$contact,false);$this->pdo->prepare('INSERT INTO tenant_department_contact_leads(tenant_id,department_id,contact_id) VALUES(?,?,?)')->execute([$tenant,$id,(int)$contact]);}
            }
            $after=$this->inspect();TenantContactScope::audit($this->pdo,$actor,$tenant,'contact.baseline_adopted',0,$before,$after);
            if($activate)$this->pdo->prepare('UPDATE tenant_contact_rollout SET enabled=1,activated_at=NOW(),activated_by=? WHERE id=1')->execute([$actor]);
            $after['activated']=$activate;
            $this->pdo->commit();return $after;
        }catch(Throwable $e){if($this->pdo->inTransaction())$this->pdo->rollBack();throw $e;}
        } finally { TenantContactScope::unlockRollout($this->pdo); }
    }
}
