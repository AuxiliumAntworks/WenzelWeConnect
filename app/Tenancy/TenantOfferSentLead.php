<?php
declare(strict_types=1);
namespace App\Tenancy;

use PDO;

/** Tenant-bound lead event created atomically with a confirmed customer delivery. */
final class TenantOfferSentLead
{
    public function __construct(private readonly PDO $pdo) {}

    public function record(int $actor,int $tenant,int $offer,int $delivery): int
    {
        if(!$this->pdo->inTransaction())throw new \LogicException('Offer sent lead requires transaction.');
        $s=$this->pdo->prepare("SELECT d.recipient,d.subject,d.completed_at,o.customer_id,o.customer_contact_id,o.offer_number,o.title,c.name customer_name FROM tenant_offer_deliveries d JOIN offers o ON o.tenant_id=d.tenant_id AND o.id=d.offer_id JOIN customers c ON c.id=o.customer_id WHERE d.id=? AND d.tenant_id=? AND d.offer_id=? AND d.actor_id=? AND d.status='sent'");
        $s->execute([$delivery,$tenant,$offer,$actor]);$row=$s->fetch(PDO::FETCH_ASSOC);
        if(!$row)throw new \DomainException('Bestätigter Angebotsversand für das Lead-Ereignis fehlt.');
        $reference=$tenant.':'.$delivery;
        $s=$this->pdo->prepare("SELECT id,tenant_id,customer_id,offer_id,responsible_user_id FROM leads WHERE source='tenant_offer_delivery' AND source_reference=? FOR UPDATE");$s->execute([$reference]);$existing=$s->fetch(PDO::FETCH_ASSOC);
        if($existing){
            if((int)$existing['tenant_id']!==$tenant||(int)$existing['customer_id']!==(int)$row['customer_id']||(int)$existing['offer_id']!==$offer||(int)$existing['responsible_user_id']!==$actor)throw new PermissionConflict('Versandereignis ist widersprüchlich zugeordnet.');
            return (int)$existing['id'];
        }
        $number=trim((string)$row['offer_number']);$title=trim((string)$row['title']);$customer=trim((string)$row['customer_name']);$recipient=trim((string)$row['recipient']);
        $subject='Angebot '.($number!==''?$number:'ohne Angebotsnummer').' an Kunden versendet';
        $description='Das Angebot '.($number!==''?$number:'ohne Angebotsnummer').($title!==''?' – '.$title:'').' wurde an '.$recipient.' versendet.';
        $metadata=json_encode(['tenant_id'=>$tenant,'delivery_id'=>$delivery,'offer_number'=>$number,'customer'=>$customer,'recipient'=>$recipient,'customer_subject'=>(string)$row['subject']],JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR);
        $s=$this->pdo->prepare("INSERT INTO leads(tenant_id,customer_id,customer_contact_id,offer_id,responsible_user_id,created_by,updated_by,lead_type_code,status_code,subject,location,is_teams_meeting,description,result_text,start_at,end_at,follow_up_at,completed_at,source,source_reference,metadata_json,created_at,updated_at) VALUES(?,?,?,?,?,?,?,'mail','completed',?,NULL,0,?,'Erfolgreich versendet',COALESCE(?,NOW()),COALESCE(?,NOW()),NULL,COALESCE(?,NOW()),'tenant_offer_delivery',?,?,NOW(),NOW())");
        $completed=$row['completed_at']?:null;$s->execute([$tenant,$row['customer_id'],$row['customer_contact_id']?:null,$offer,$actor,$actor,$actor,$subject,$description,$completed,$completed,$completed,$reference,$metadata]);
        $s=$this->pdo->prepare("SELECT id FROM leads WHERE tenant_id=? AND source='tenant_offer_delivery' AND source_reference=?");$s->execute([$tenant,$reference]);$id=(int)$s->fetchColumn();
        if($id<1)throw new \RuntimeException('Lead-Ereignis zum Angebotsversand konnte nicht verifiziert werden.');
        return $id;
    }

    public function recordComposed(int $actor,int $tenant,int $offer,int $delivery): int
    {
        return TenantOfferLeadEvent::record($this->pdo,$actor,$tenant,$offer,$delivery);
    }

    public function history(int $tenant,int $offer): array
    {
        $s=$this->pdo->prepare("SELECT id,subject,description,completed_at,created_at FROM leads WHERE tenant_id=? AND offer_id=? AND (source='tenant_offer_delivery' OR (source='offer_mail' AND source_reference LIKE 'offer-mail:tenant-delivery:%')) ORDER BY id DESC");$s->execute([$tenant,$offer]);return $s->fetchAll(PDO::FETCH_ASSOC);
    }
}
