<?php
declare(strict_types=1);
namespace App\Tenancy;

use App\Services\{DepartmentResponsibilityService,OfferContactRoleService,PersonNameService};
use DomainException;
use PDO;
use Throwable;

/** Global department metadata, tenant-specific leadership and order mailbox. */
final class TenantDepartmentContacts
{
    public function __construct(private readonly PDO $pdo) {}

    public function departments(int $tenant): array
    {
        $s=$this->pdo->prepare('SELECT d.id,d.name,d.sort_order,d.is_active,d.created_at,d.updated_at,s.order_mail_contact_id,COALESCE(s.revision,0) AS contact_revision FROM wenzel_contact_departments d LEFT JOIN tenant_department_contact_settings s ON s.department_id=d.id AND s.tenant_id=? ORDER BY d.sort_order,d.name');
        $s->execute([$tenant]);return $s->fetchAll(PDO::FETCH_ASSOC);
    }

    /** Every department is configured, including an intentionally empty assignment. */
    public function leaders(int $tenant): array
    {
        $result=[];foreach ($this->departments($tenant) as $d) $result[(int)$d['id']]=[];
        $s=$this->pdo->prepare('SELECT c.*,c.id AS contact_id,l.department_id FROM tenant_department_contact_leads l JOIN tenant_contact_settings s ON s.tenant_id=l.tenant_id AND s.contact_id=l.contact_id JOIN wenzel_contacts c ON c.id=s.contact_id WHERE l.tenant_id=? AND c.is_active=1 AND c.deleted_at IS NULL ORDER BY c.name,c.id');
        $s->execute([$tenant]);foreach($s->fetchAll(PDO::FETCH_ASSOC) as $row)$result[(int)$row['department_id']][]=$row;
        foreach($result as &$rows)$rows=PersonNameService::sorted($rows);unset($rows);
        return $result;
    }

    public function version(int $tenant,int $department): string
    {
        $s=$this->pdo->prepare('SELECT d.*,s.order_mail_contact_id AS tenant_mail,COALESCE(s.revision,0) AS contact_revision FROM wenzel_contact_departments d LEFT JOIN tenant_department_contact_settings s ON s.department_id=d.id AND s.tenant_id=? WHERE d.id=?');$s->execute([$tenant,$department]);
        $row=$s->fetch(PDO::FETCH_ASSOC) ?: throw new DomainException('Abteilung nicht gefunden.');
        unset($row['order_mail_contact_id']);
        $area=DepartmentResponsibilityService::assignments($this->pdo)[$department]??null;
        return hash('sha256',json_encode([$tenant,$row,$area],JSON_THROW_ON_ERROR));
    }

    public function saveLeaders(int $actor,int $tenant,int $department,int $area,array $ids,string $expected): void
    {
        $this->write($actor,$tenant,$department,$expected,function()use($tenant,$department,$area,$ids):void{
            $active=$this->pdo->prepare('SELECT is_active FROM wenzel_contact_departments WHERE id=?');$active->execute([$department]);
            if (!(int)$active->fetchColumn())throw new DomainException('Bitte eine aktive Abteilung wählen.');
            $s=$this->pdo->prepare('SELECT id FROM wenzel_contact_areas WHERE id=? AND is_active=1 FOR UPDATE');$s->execute([$area]);
            if(!$s->fetchColumn())throw new DomainException('Bitte einen aktiven Bereich wählen.');
            $clean=[];foreach($ids as $id){if($id==='')continue;if((!is_int($id)&&!is_string($id))||!ctype_digit((string)$id)||(int)$id<1)throw new DomainException('Ungültige Bereichsleitung.');$clean[(int)$id]=(int)$id;}
            foreach($clean as $id)TenantContactScope::requireContact($this->pdo,$tenant,$id,true,true);
            // Department -> area remains part of the shared department catalogue.
            $this->pdo->prepare('INSERT INTO wenzel_department_area_assignment(department_id,area_id) VALUES(?,?) ON DUPLICATE KEY UPDATE area_id=VALUES(area_id)')->execute([$department,$area]);
            $this->pdo->prepare('DELETE FROM tenant_department_contact_leads WHERE tenant_id=? AND department_id=?')->execute([$tenant,$department]);
            foreach($clean as $id)$this->pdo->prepare('INSERT INTO tenant_department_contact_leads(tenant_id,department_id,contact_id) VALUES(?,?,?)')->execute([$tenant,$department,$id]);
        },'contact.department_leaders');
    }

    public function saveMailbox(int $actor,int $tenant,int $department,int $contact,string $expected): void
    {
        $this->write($actor,$tenant,$department,$expected,function()use($tenant,$department,$contact):void{
            if($contact>0){$row=TenantContactScope::requireContact($this->pdo,$tenant,$contact,true,true);if(trim((string)$row['email'])===''||!OfferContactRoleService::isValid($this->pdo,$contact,'mailbox'))throw new DomainException('Bitte einen aktiven Auftragsmail-Ansprechpartner mit E-Mail-Adresse wählen.');}
            $this->pdo->prepare('UPDATE tenant_department_contact_settings SET order_mail_contact_id=? WHERE tenant_id=? AND department_id=?')->execute([$contact?:null,$tenant,$department]);
        },'contact.department_mailbox');
    }

    private function write(int $actor,int $tenant,int $department,string $expected,callable $change,string $action): void
    {
        $this->pdo->beginTransaction();
        try {
            (new TenantContactAuthority($this->pdo))->require($actor,$tenant,true);
            $s=$this->pdo->prepare('SELECT id FROM wenzel_contact_departments WHERE id=? FOR UPDATE');$s->execute([$department]);if(!$s->fetchColumn())throw new DomainException('Abteilung nicht gefunden.');
            if(!hash_equals($this->version($tenant,$department),$expected))throw new PermissionConflict('Die Zuordnung wurde zwischenzeitlich geändert. Bitte neu laden.');
            $before=$this->snapshot($tenant,$department);
            $this->pdo->prepare('INSERT INTO tenant_department_contact_settings(tenant_id,department_id) VALUES(?,?) ON DUPLICATE KEY UPDATE revision=revision')->execute([$tenant,$department]);
            $change();
            $this->pdo->prepare('UPDATE tenant_department_contact_settings SET revision=revision+1 WHERE tenant_id=? AND department_id=?')->execute([$tenant,$department]);
            TenantContactScope::audit($this->pdo,$actor,$tenant,$action,$department,$before,$this->snapshot($tenant,$department));
            $this->pdo->commit();
        }catch(Throwable $e){if($this->pdo->inTransaction())$this->pdo->rollBack();throw $e;}
    }

    private function snapshot(int $tenant,int $department): array
    {
        $s=$this->pdo->prepare('SELECT * FROM tenant_department_contact_settings WHERE tenant_id=? AND department_id=?');$s->execute([$tenant,$department]);$settings=$s->fetch(PDO::FETCH_ASSOC)?:null;
        $s=$this->pdo->prepare('SELECT contact_id FROM tenant_department_contact_leads WHERE tenant_id=? AND department_id=? ORDER BY contact_id');$s->execute([$tenant,$department]);
        return ['settings'=>$settings,'leaders'=>$s->fetchAll(PDO::FETCH_COLUMN),'area'=>DepartmentResponsibilityService::assignments($this->pdo)[$department]??null];
    }
}
