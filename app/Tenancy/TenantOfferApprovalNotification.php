<?php
declare(strict_types=1);
namespace App\Tenancy;

use App\Core\{DatabaseSchema,Env};
use App\Services\{MailMessage,MailTransport,PhpMailTransport,SmtpMailTransport,UserNotificationPreferenceService};
use PDO;

/** Durable tenant-bound notifications planned inside, and delivered after, the approval transaction. */
final class TenantOfferApprovalNotification
{
    public function __construct(private readonly PDO $pdo,private readonly ?MailTransport $transport=null) {}

    public function plan(int $actor,int $tenant,int $offer,string $action,string $outcome,string $request): void
    {
        if(!$this->pdo->inTransaction())throw new \LogicException('Approval notification plan requires transaction.');
        $event=$action==='request'&&$outcome==='requested'?'requested':($action==='approve'&&$outcome==='approved'?'granted':'');
        if($event==='')return;
        if($event==='requested'){$this->planContacts($actor,$tenant,$offer,$request);return;}
        $seen=[];
        foreach($this->recipientIds($tenant,$offer,$event) as $user){
            $data=$this->messageData($tenant,$offer,$user,$event);$message=$this->message($data);
            $recipientKey=filter_var($data['recipient'],FILTER_VALIDATE_EMAIL)?strtolower(trim((string)$data['recipient'])):'user:'.$user;if(isset($seen[$recipientKey]))continue;$seen[$recipientKey]=true;
            $s=$this->pdo->prepare("INSERT IGNORE INTO tenant_offer_approval_notifications(tenant_id,offer_id,actor_id,recipient_user_id,workflow_request_key,event_type,status,recipient,subject,body_sha256) VALUES(?,?,?,?,?,?,'pending',?,?,?)");
            $s->execute([$tenant,$offer,$actor,$user,$request,$event,(string)$data['recipient'],(string)$message->subject,hash('sha256',$message->body)]);
        }
    }

    public function dispatchRequest(int $tenant,int $offer,string $request): string
    {
        $s=$this->pdo->prepare('SELECT id FROM tenant_offer_approval_notifications WHERE tenant_id=? AND offer_id=? AND workflow_request_key=? ORDER BY id');$s->execute([$tenant,$offer,$request]);$ids=array_map('intval',$s->fetchAll(PDO::FETCH_COLUMN));
        if(!$ids)return 'none';$statuses=[];
        foreach($ids as $id)try{$statuses[]=$this->dispatch($tenant,$offer,$id);}catch(\Throwable $error){$statuses[]='failed';error_log('Tenant offer approval notification failed before transport: '.$tenant.'/'.$offer.' '.get_class($error));}
        $unique=array_values(array_unique($statuses));
        if(count($unique)===1)return $unique[0];
        if(in_array('uncertain',$unique,true))return 'uncertain';
        if(in_array('failed',$unique,true))return 'partial';
        if(in_array('blocked',$unique,true)&&count($unique)>1)return 'partial';
        return in_array('sent',$unique,true)?'partial':$unique[0];
    }

    public function history(int $tenant,int $offer): array
    {
        $contacts=DatabaseSchema::hasColumn($this->pdo,'tenant_offer_approval_notifications','recipient_contact_id');
        $name=$contacts ? "CASE WHEN n.recipient_contact_id IS NOT NULL THEN wc.name ELSE u.name END" : 'u.name';
        $join=$contacts ? ' LEFT JOIN wenzel_contacts wc ON wc.id=n.recipient_contact_id ' : ' ';
        $s=$this->pdo->prepare('SELECT n.id,n.event_type,n.status,n.recipient,n.subject,n.error_message,n.started_at,n.completed_at,n.created_at,'. $name .' recipient_name FROM tenant_offer_approval_notifications n LEFT JOIN users u ON u.id=n.recipient_user_id'. $join .'WHERE n.tenant_id=? AND n.offer_id=? ORDER BY n.id DESC');$s->execute([$tenant,$offer]);return $s->fetchAll(PDO::FETCH_ASSOC);
    }

    public function dispatchPending(int $limit=50): array
    {
        $limit=max(1,min(200,$limit));$rows=$this->pdo->query("SELECT id,tenant_id,offer_id FROM tenant_offer_approval_notifications WHERE status='pending' ORDER BY id LIMIT ".$limit)->fetchAll(PDO::FETCH_ASSOC);$result=['selected'=>count($rows),'sent'=>0,'skipped'=>0,'blocked'=>0,'failed'=>0,'uncertain'=>0,'busy'=>0];
        foreach($rows as $row){$status=$this->dispatch((int)$row['tenant_id'],(int)$row['offer_id'],(int)$row['id']);$key=array_key_exists($status,$result)?$status:'busy';$result[$key]++;}
        return $result;
    }

    private function dispatch(int $tenant,int $offer,int $id): string
    {
        if($this->pdo->inTransaction())throw new \LogicException('Approval notification delivery owns transaction.');
        $this->pdo->exec('SET TRANSACTION ISOLATION LEVEL SERIALIZABLE');$this->pdo->beginTransaction();
        try{
            $s=$this->pdo->prepare("SELECT * FROM tenant_offer_approval_notifications WHERE id=? AND tenant_id=? AND offer_id=? FOR UPDATE");$s->execute([$id,$tenant,$offer]);$row=$s->fetch(PDO::FETCH_ASSOC);
            if(!$row)throw new \DomainException('Freigabebenachrichtigung nicht vorhanden.');
            if($row['status']!=='pending'){$this->pdo->commit();return (string)$row['status'];}
            $contact=(int)($row['recipient_contact_id']??0);
            $validTarget=($row['recipient_contact_id']??null)===null
                ? (int)$row['recipient_user_id']>0 && ($row['approval_entry_id']??null)===null
                : $contact>0 && $row['recipient_user_id']===null && (int)($row['approval_entry_id']??0)>0 && $row['event_type']==='requested';
            if(!$validTarget)throw new \DomainException('Ungültiger Empfängerbezug der Freigabebenachrichtigung.');
            $data=$contact>0 ? $this->contactMessageData($tenant,$offer,$contact) : $this->messageData($tenant,$offer,(int)$row['recipient_user_id'],(string)$row['event_type']);
            if($contact>0 && !filter_var($data['recipient'],FILTER_VALIDATE_EMAIL))return $this->finishInTransaction($id,'skipped','Kontakt hat keine gültige E-Mail-Adresse.');
            if($contact>0 && !$this->eligibleContact($tenant,$offer,$row,$data))return $this->finishInTransaction($id,'skipped','Kontakt ist nicht mehr dieser offenen Freigabe zugeordnet, aktiv oder für diese Benachrichtigung freigegeben.');
            if($contact===0 && !$this->eligible($tenant,$offer,(int)$row['recipient_user_id'],(string)$row['event_type'],$data))return $this->finishInTransaction($id,'skipped','Empfänger ist nicht mehr aktiv, berechtigt oder hat diese Benachrichtigung deaktiviert.');
            $message=$this->message($data);
            if(!hash_equals((string)$row['recipient'],(string)$data['recipient'])||!hash_equals((string)$row['subject'],$message->subject)||!hash_equals((string)$row['body_sha256'],hash('sha256',$message->body)))return $this->finishInTransaction($id,'failed','Benachrichtigungsinhalt hat sich seit der Freigabe geändert.');
            if($this->transport===null&&Env::get('APP_ENV')==='local')return $this->finishInTransaction($id,'blocked','Externer Versand ist in der lokalen Testinstallation gesperrt.');
            try{$prepared=TenantMailDelivery::prepare($this->pdo,$tenant,$message);}catch(\Throwable $error){return $this->finishInTransaction($id,'failed',mb_substr($error->getMessage(),0,1000));}
            $this->pdo->prepare("UPDATE tenant_offer_approval_notifications SET status='sending',started_at=NOW(6),error_message=NULL WHERE id=?")->execute([$id]);$this->pdo->commit();
        }catch(\Throwable $error){
            if($this->pdo->inTransaction())$this->pdo->rollBack();
            try{$this->pdo->prepare("UPDATE tenant_offer_approval_notifications SET status='failed',error_message=?,completed_at=NOW(6) WHERE id=? AND tenant_id=? AND status='pending'")->execute([mb_substr($error->getMessage(),0,1000),$id,$tenant]);}catch(\Throwable){}
            return 'failed';
        }
        try{
            $transport=$this->transport??($prepared['transport']==='smtp'?new SmtpMailTransport(settings:$prepared['smtp']):new PhpMailTransport());
            if(!$transport->send($prepared['message']))throw new \RuntimeException('Transport hat die Benachrichtigung nicht bestätigt.');
            $this->pdo->prepare("UPDATE tenant_offer_approval_notifications SET status='sent',completed_at=NOW(6),error_message=NULL WHERE id=? AND tenant_id=? AND status='sending'")->execute([$id,$tenant]);return 'sent';
        }catch(\Throwable $error){try{$this->pdo->prepare("UPDATE tenant_offer_approval_notifications SET status='uncertain',error_message=? WHERE id=? AND tenant_id=? AND status='sending'")->execute([mb_substr($error->getMessage(),0,1000),$id,$tenant]);}catch(\Throwable){}error_log('Tenant offer approval notification needs review: '.$tenant.'/'.$offer.' '.get_class($error));return 'uncertain';}
    }

    private function finishInTransaction(int $id,string $status,string $error): string
    {
        $this->pdo->prepare('UPDATE tenant_offer_approval_notifications SET status=?,error_message=?,completed_at=NOW(6) WHERE id=?')->execute([$status,$error,$id]);$this->pdo->commit();return $status;
    }

    /** New requests address the explicitly selected contact, never a substituted user mailbox. */
    private function planContacts(int $actor,int $tenant,int $offer,string $request): void
    {
        if(!DatabaseSchema::hasColumn($this->pdo,'tenant_offer_approval_notifications','recipient_contact_id')){
            throw new \DomainException('Die Schemaerweiterung für kontaktbezogene Freigabebenachrichtigungen fehlt.');
        }
        $s=$this->pdo->prepare("SELECT a.id,a.approver_contact_id FROM offer_approvals a JOIN offers o ON o.id=a.offer_id WHERE o.tenant_id=? AND o.id=? AND o.approval_status='requested' AND a.status='pending' ORDER BY a.approver_contact_id");
        $s->execute([$tenant,$offer]);$rows=$s->fetchAll(PDO::FETCH_ASSOC);$seen=[];
        foreach($rows as $row){
            $contact=(int)$row['approver_contact_id'];$data=$this->contactMessageData($tenant,$offer,$contact);$message=$this->message($data);
            $key=filter_var($data['recipient'],FILTER_VALIDATE_EMAIL)?strtolower(trim((string)$data['recipient'])):'contact:'.$contact;
            if(isset($seen[$key]))continue;$seen[$key]=true;
            // Duplicate planning is harmless; other SQL errors must roll back the workflow.
            $insert=$this->pdo->prepare("INSERT INTO tenant_offer_approval_notifications(tenant_id,offer_id,actor_id,recipient_user_id,recipient_contact_id,approval_entry_id,workflow_request_key,event_type,status,recipient,subject,body_sha256) VALUES(?,?,?,NULL,?,?,?,'requested','pending',?,?,?) ON DUPLICATE KEY UPDATE id=id");
            $insert->execute([$tenant,$offer,$actor,$contact,(int)$row['id'],$request,(string)$data['recipient'],$message->subject,hash('sha256',$message->body)]);
        }
    }

    private function contactMessageData(int $tenant,int $offer,int $contact): array
    {
        $s=$this->pdo->prepare('SELECT o.offer_number,o.title,o.approval_mode,o.approval_note,o.approval_decided_by,c.name customer_name,wc.name recipient_name,TRIM(COALESCE(wc.email,\'\')) recipient,wc.is_active contact_active,tc.contact_id tenant_contact_id FROM offers o JOIN customers c ON c.id=o.customer_id JOIN wenzel_contacts wc ON wc.id=? LEFT JOIN tenant_internal_contacts tc ON tc.tenant_id=o.tenant_id AND tc.contact_id=wc.id WHERE o.tenant_id=? AND o.id=?');
        $s->execute([$contact,$tenant,$offer]);$data=$s->fetch(PDO::FETCH_ASSOC);
        if(!$data)throw new \DomainException('Kontakt der Freigabebenachrichtigung ist nicht mehr verfügbar.');
        $data['event']='requested';$data['url']=str_replace('/system/offers/show?','/system/offers/approval?',TenantOfferUrl::internal($this->pdo,$offer));
        if($data['url']==='')throw new \DomainException('Für die Freigabebenachrichtigung ist keine aktive Mandantendomain verfügbar.');
        return $data;
    }

    private function eligibleContact(int $tenant,int $offer,array $row,array $data): bool
    {
        if($row['event_type']!=='requested'||!(int)$data['contact_active']||!(int)$data['tenant_contact_id']||!filter_var($data['recipient'],FILTER_VALIDATE_EMAIL))return false;
        // Bind to the concrete approval row: a later round with the same contacts must
        // never revive an old pending message, even when its text is identical.
        $s=$this->pdo->prepare("SELECT 1 FROM offers o JOIN offer_approvals a ON a.offer_id=o.id WHERE o.tenant_id=? AND o.id=? AND o.approval_status='requested' AND a.id=? AND a.approver_contact_id=? AND a.status='pending'");
        $s->execute([$tenant,$offer,(int)$row['approval_entry_id'],(int)$row['recipient_contact_id']]);
        return (bool)$s->fetchColumn() && UserNotificationPreferenceService::allowsEmail($this->pdo,(string)$data['recipient'],'offer_approval_requested',(int)$row['recipient_contact_id']);
    }

    private function recipientIds(int $tenant,int $offer,string $event): array
    {
        if($event==='requested'){
            $s=$this->pdo->prepare("SELECT DISTINCT u.id FROM offer_approvals a JOIN users u ON u.wenzel_contact_id=a.approver_contact_id JOIN user_tenant_memberships m ON m.user_id=u.id AND m.tenant_id=? WHERE a.offer_id=? AND a.status='pending' ORDER BY u.id");$s->execute([$tenant,$offer]);
        }else{
            $s=$this->pdo->prepare('SELECT DISTINCT candidates.user_id FROM (SELECT approval_requested_by user_id FROM offers WHERE tenant_id=? AND id=? UNION SELECT user_id FROM tenant_offer_assignments WHERE tenant_id=? AND offer_id=?) candidates JOIN user_tenant_memberships m ON m.user_id=candidates.user_id AND m.tenant_id=? WHERE candidates.user_id IS NOT NULL ORDER BY candidates.user_id');$s->execute([$tenant,$offer,$tenant,$offer,$tenant]);
        }
        return array_map('intval',$s->fetchAll(PDO::FETCH_COLUMN));
    }

    private function eligible(int $tenant,int $offer,int $user,string $event,array $data): bool
    {
        if(($data['membership_status']??'')!=='active'||($data['user_status']??'')!=='active'||!filter_var($data['recipient']??'',FILTER_VALIDATE_EMAIL))return false;
        if(DatabaseSchema::tableExists($this->pdo,'user_preferences')&&!UserNotificationPreferenceService::enabled($this->pdo,$user,$event==='requested'?'offer_approval_requested':'offer_approval_granted'))return false;
        $permission=new OfferObjectPermission($this->pdo);
        if($event==='requested'){
            $s=$this->pdo->prepare("SELECT 1 FROM offer_approvals a JOIN users u ON u.wenzel_contact_id=a.approver_contact_id WHERE a.offer_id=? AND a.status='pending' AND u.id=?");$s->execute([$offer,$user]);
            return (bool)$s->fetchColumn()&&($permission->permits($user,$tenant,$offer,'action.offers.approval.approve')||$permission->permits($user,$tenant,$offer,'action.offers.approval.reject'));
        }
        $s=$this->pdo->prepare("SELECT 1 FROM offers o WHERE o.tenant_id=? AND o.id=? AND o.approval_status='approved' AND (o.approval_requested_by=? OR EXISTS(SELECT 1 FROM tenant_offer_assignments a WHERE a.tenant_id=o.tenant_id AND a.offer_id=o.id AND a.user_id=?))");$s->execute([$tenant,$offer,$user,$user]);
        return (bool)$s->fetchColumn()&&$permission->permits($user,$tenant,$offer,'action.offers.view');
    }

    private function messageData(int $tenant,int $offer,int $recipient,string $event): array
    {
        $s=$this->pdo->prepare('SELECT o.offer_number,o.title,o.approval_mode,o.approval_note,o.approval_decided_by,c.name customer_name,u.name recipient_name,u.email recipient,u.status user_status,m.status membership_status,d.name decided_by_name FROM offers o JOIN customers c ON c.id=o.customer_id JOIN users u ON u.id=? JOIN user_tenant_memberships m ON m.user_id=u.id AND m.tenant_id=o.tenant_id LEFT JOIN users d ON d.id=o.approval_decided_by WHERE o.tenant_id=? AND o.id=?');$s->execute([$recipient,$tenant,$offer]);$data=$s->fetch(PDO::FETCH_ASSOC);if(!$data)throw new \DomainException('Benachrichtigungskontext ist nicht mehr verfügbar.');$data['event']=$event;$data['url']=str_replace('/system/offers/show?','/system/offers/approval?',TenantOfferUrl::internal($this->pdo,$offer));if($data['url']==='')throw new \DomainException('Für die Freigabebenachrichtigung ist keine aktive Mandantendomain verfügbar.');return $data;
    }

    private function message(array $data): MailMessage
    {
        $number=trim((string)$data['offer_number']);$title=trim((string)$data['title']);$customer=trim((string)$data['customer_name']);$note=trim((string)$data['approval_note']);$name=trim((string)$data['recipient_name']);$url=(string)$data['url'];
        if($data['event']==='requested'){
            $subject='Freigabe erforderlich: Angebot '.$number;$rule=$data['approval_mode']==='any'?'1 von X – eine Zustimmung genügt':'X von X – alle ausgewählten Prüfer';
            $body="Hallo".($name!==''?' '.$name:'').",\n\nfür das Angebot $number ist Ihre Freigabe erforderlich.\n\nKunde: $customer\nAngebot: $title\nFreigaberegel: $rule\n\nNachricht:\n".($note!==''?$note:'—')."\n\nFreigabe prüfen:\n$url";
        }else{
            $subject='Freigabe erteilt: Angebot '.$number;$decider=trim((string)$data['decided_by_name']);
            $body="Hallo".($name!==''?' '.$name:'').",\n\ndas Angebot $number wurde freigegeben und kann an den Kunden versendet werden.\n\nKunde: $customer\nAngebot: $title\nFreigegeben von: ".($decider!==''?$decider:'—')."\n\nFreigabekommentar:\n".($note!==''?$note:'—')."\n\nAngebot und Freigabe öffnen:\n$url";
        }
        return new MailMessage((string)$data['recipient'],$subject,$body,'','','');
    }
}
