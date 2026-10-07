<?php
declare(strict_types=1);
namespace App\Tenancy;

use PDO;

/** Existing offer_mail semantics for new composed deliveries; historical pilot events are never rewritten. */
final class TenantOfferLeadEvent
{
    public static function reference(int $tenant,int $delivery): string {return 'offer-mail:tenant-delivery:'.$tenant.':'.$delivery;}

    public static function requireMode(PDO $pdo,int $tenant): void
    {
        if(!LeadTenantMode::enabled()&&$tenant!==(new LeadTenantOwnership($pdo))->legacyTenant())
            throw new \DomainException('Mandantenbezogene Lead-/Kalenderabläufe sind noch nicht freigeschaltet.');
    }

    public static function record(PDO $pdo,int $actor,int $tenant,int $offer,int $delivery): int
    {
        if(!$pdo->inTransaction())throw new \LogicException('Offer lead event requires transaction.');
        $s=$pdo->prepare("SELECT d.request_key,d.recipient,d.subject,d.completed_at,o.customer_id,o.customer_contact_id,o.offer_number FROM tenant_offer_deliveries d JOIN offers o ON o.tenant_id=d.tenant_id AND o.id=d.offer_id WHERE d.id=? AND d.tenant_id=? AND d.offer_id=? AND d.actor_id=? AND d.status='sent' FOR UPDATE");
        $s->execute([$delivery,$tenant,$offer,$actor]);$row=$s->fetch(PDO::FETCH_ASSOC);
        if(!$row)throw new \DomainException('Bestätigter Angebotsversand fehlt.');
        $reference=self::reference($tenant,$delivery);
        $s=$pdo->prepare("SELECT id,tenant_id,customer_id,offer_id,responsible_user_id FROM leads WHERE (source='offer_mail' AND source_reference=?) OR (source='tenant_offer_delivery' AND source_reference=?) FOR UPDATE");
        $s->execute([$reference,$tenant.':'.$delivery]);$existing=$s->fetchAll(PDO::FETCH_ASSOC);
        if(count($existing)>1)throw new PermissionConflict('Mehrere Lead-Ereignisse für denselben Versand.');
        if($existing){$lead=$existing[0];
            if((int)$lead['tenant_id']!==$tenant||(int)$lead['customer_id']!==(int)$row['customer_id']||(int)$lead['offer_id']!==$offer||(int)$lead['responsible_user_id']!==$actor)throw new PermissionConflict('Versandereignis ist widersprüchlich zugeordnet.');
            return (int)$lead['id'];
        }
        self::requireMode($pdo,$tenant);
        $s=$pdo->prepare("SELECT after_values FROM tenant_offer_workflow_audit WHERE tenant_id=? AND offer_id=? AND actor_id=? AND action_code='pdf.send.prepared' AND request_key=?");
        $s->execute([$tenant,$offer,$actor,substr(hash('sha256','pdf.send.prepared:'.$row['request_key']),0,32)]);
        $proof=json_decode((string)($s->fetchColumn()?:'{}'),true,512,JSON_THROW_ON_ERROR);
        $context=$proof['lead_event_context']??$row;
        if((int)($context['customer_id']??0)!==(int)$row['customer_id'])throw new PermissionConflict('Unternehmen wurde seit dem Versand geändert.');
        $number=(string)($context['offer_number']??'');
        $subject=$row['subject']!==''?$row['subject']:'Angebot '.$number.' versendet';
        $description='Angebot '.trim($number).' wurde per PDF-Mail versendet.';
        $metadata=json_encode(['to'=>$row['recipient'],'mail_mode'=>'pdf','offer_number'=>$context['offer_number']??null],JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR);
        $s=$pdo->prepare("INSERT INTO leads(tenant_id,customer_id,customer_contact_id,offer_id,responsible_user_id,created_by,updated_by,lead_type_code,status_code,subject,location,is_teams_meeting,description,result_text,start_at,end_at,follow_up_at,completed_at,source,source_reference,metadata_json,created_at,updated_at) VALUES(?,?,?,?,?,?,?,'mail','completed',?,NULL,0,?,'Erfolgreich versendet',COALESCE(?,NOW()),COALESCE(?,NOW()),NULL,COALESCE(?,NOW()),'offer_mail',?,?,NOW(),NOW())");
        $completed=$row['completed_at']?:null;
        $s->execute([$tenant,$row['customer_id'],($context['customer_contact_id']??null)?:null,$offer,$actor,$actor,$actor,$subject,$description,$completed,$completed,$completed,$reference,$metadata]);
        $s=$pdo->prepare("SELECT id FROM leads WHERE tenant_id=? AND source='offer_mail' AND source_reference=?");$s->execute([$tenant,$reference]);$id=(int)$s->fetchColumn();
        if($id<1)throw new \RuntimeException('Versandereignis konnte nicht verifiziert werden.');
        return $id;
    }
}
