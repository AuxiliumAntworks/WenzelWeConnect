<?php
declare(strict_types=1);
namespace App\Tenancy;
use PDO;
use DomainException;
use App\Services\{OfferFormSaveService,OfferContactAssignmentService};

/** Atomic master data + contacts; no delivery or integration side effects. */
final class TenantOfferWriter
{
    public function __construct(private readonly PDO $pdo) {}
    public function version(int $tenant,int $id): string
    {
        if(!$id)return '';
        return (new TenantOfferContentSnapshot($this->pdo))->fingerprint($tenant,$id);
    }
    /**
     * @param \Closure(int,array):void|null $mailDraft Paket C-II-d d4 (decision D6, 25.11.2026): "Angebot aus Mail" for a new
     *        offer. Saves like the existing mail draft (no PDF template choice, no common block initialisation) and creates the
     *        template blocks via the callback inside this transaction, right after the master data.
     */
    public function save(int $actor,int $tenant,int $id,string $expected,string $request,array $input,bool $canManageSales,?\Closure $mailDraft=null): int
    {
        if($mailDraft!==null&&$id)throw new \LogicException('Mail drafts only create new offers.');
        if(!preg_match('/^[a-f0-9]{32}$/D',$request))throw new \InvalidArgumentException('Ungültiger Formularschlüssel.');
        if($this->pdo->inTransaction())throw new \LogicException('Workflow owns its transaction');
        foreach(['booking_fallback_text','contact_pdf_roles_json'] as $column)if(!\App\Core\DatabaseSchema::hasColumn($this->pdo,'offers',$column))throw new \RuntimeException('Angebotsschema muss vor dem Mandantenbetrieb vollständig installiert werden.');
        $this->pdo->exec('SET TRANSACTION ISOLATION LEVEL SERIALIZABLE');$this->pdo->beginTransaction();
        try {
            $access=new TenantOfferAccess($this->pdo);
            if(!$id)$access->requireAction($actor,$tenant,'create');
            $offer=$id?$access->editable($actor,$tenant,$id,true):[];
            $s=$this->pdo->prepare('SELECT offer_id,actor_id,action_code FROM tenant_offer_workflow_audit WHERE tenant_id=? AND request_key=?');$s->execute([$tenant,$request]);
            if($s->fetch())throw new PermissionConflict('Dieses Formular wurde bereits verarbeitet. Bitte das Angebot neu öffnen.');
            if(!hash_equals($this->version($tenant,$id),$expected))throw new PermissionConflict('Angebot wurde inzwischen geändert. Bitte neu laden.');
            $customer=(int)($input['customer_id']??0);$access->customer($tenant,$customer);
            $resources=new TenantOfferResources($this->pdo);
            $resources->require($tenant,'company',(int)($input['offer_company_id']??0));
            if((int)($input['template_id']??0)>0)$resources->require($tenant,'template',(int)$input['template_id']);
            if(!empty($input['mail_message_id']))throw new DomainException('Ursprungsmails benötigen eine mandantenbezogene Verbindung.');
            foreach((array)($input['wenzel_contacts']??[]) as $contacts)foreach((array)$contacts as $contact)if((int)$contact>0)$access->contact($tenant,(int)$contact);
            foreach(['wenzel_processor_contact_id','wenzel_sales_contact_id'] as $field)if((int)($input[$field]??0)>0)$access->contact($tenant,(int)$input[$field]);
            foreach(array_merge((array)($input['customer_contact_ids']??[]),(array)($input['customer_contact_email_ids']??[])) as $contact){
                $s=$this->pdo->prepare('SELECT id FROM customer_contacts WHERE id=? AND customer_id=?');$s->execute([(int)$contact,$customer]);
                if(!$s->fetchColumn())throw new DomainException('Kundenkontakt gehört nicht zum gewählten Kunden.');
            }
            // W13 (26.11.2026): Besitzerwechsel nur für Superadmins wie bisher; OfferFormSaveService prüft aktive Mitgliedschaft im Mandanten.
            if(isset($input['owner_user_id']) && (int)$input['owner_user_id']!==(int)($offer['created_by']??$actor) && (!$id || !\current_user_is_superadmin()))throw new DomainException('Der Ersteller bleibt unverändert.');
            // Status/freigabe/versand are independent actions, never mass-assigned by edit.
            $input['status']=$offer['status']??'draft';
            $before=$offer;
            $saved=$mailDraft!==null
                ? (new OfferFormSaveService())->save($this->pdo,$id,$offer,$input,$actor,$tenant)
                : (new OfferFormSaveService())->saveWithCreationTemplate($this->pdo,$id,$offer,$input,$actor,$tenant);
            $newId=(int)$saved['id'];
            if($mailDraft!==null)$mailDraft($newId,$saved);
            (new OfferContactAssignmentService())->save($this->pdo,$newId,$customer,$saved,$input,$canManageSales,$tenant);
            $s=$this->pdo->prepare('SELECT contact_id FROM offer_contact_assignments WHERE offer_id=?');$s->execute([$newId]);
            foreach($s->fetchAll(PDO::FETCH_COLUMN) as $contact)$access->contact($tenant,(int)$contact);
            $this->pdo->prepare('DELETE FROM tenant_offer_assignments WHERE tenant_id=? AND offer_id=?')->execute([$tenant,$newId]);
            if(\App\Core\DatabaseSchema::hasColumn($this->pdo,'users','wenzel_contact_id')){
                $s=$this->pdo->prepare("INSERT INTO tenant_offer_assignments(tenant_id,offer_id,user_id) SELECT DISTINCT m.tenant_id,a.offer_id,u.id FROM offer_contact_assignments a JOIN users u ON u.wenzel_contact_id=a.contact_id AND u.status='active' JOIN user_tenant_memberships m ON m.user_id=u.id AND m.tenant_id=? AND m.status='active' WHERE a.offer_id=? AND a.assignment_role='sales'");$s->execute([$tenant,$newId]);
            }
            if(!$id)$this->pdo->prepare('INSERT INTO tenant_offer_creators(tenant_id,offer_id,user_id) VALUES(?,?,?)')->execute([$tenant,$newId,$actor]);
            $s=$this->pdo->prepare('INSERT INTO tenant_offer_workflow_audit(tenant_id,offer_id,actor_id,action_code,request_key,before_values,after_values) VALUES(?,?,?,?,?,?,?)');
            $s->execute([$tenant,$newId,$actor,$id?'edit':'create',$request,json_encode($before,JSON_THROW_ON_ERROR),json_encode(['version'=>$this->version($tenant,$newId)],JSON_THROW_ON_ERROR)]);
            if(!$this->pdo->inTransaction())throw new \LogicException('Unexpected implicit commit');
            $this->pdo->commit();return $newId;
        }catch(\Throwable $e){if($this->pdo->inTransaction())$this->pdo->rollBack();throw $e;}
    }
}
