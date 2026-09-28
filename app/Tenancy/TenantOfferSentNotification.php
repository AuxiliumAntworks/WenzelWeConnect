<?php
declare(strict_types=1);
namespace App\Tenancy;

use App\Core\{DatabaseSchema,Env};
use App\Services\{MailMessage,MailTransport,PhpMailTransport,SmtpMailTransport,UserNotificationPreferenceService};
use PDO;

/** Durable tenant-bound sales notices after a confirmed customer delivery. */
final class TenantOfferSentNotification
{
    public function __construct(private readonly PDO $pdo,private readonly ?MailTransport $transport=null) {}

    public function plan(int $actor,int $tenant,int $offer,int $delivery): void
    {
        if(!$this->pdo->inTransaction())throw new \LogicException('Offer sent notification plan requires transaction.');
        $seen=[];
        foreach($this->recipientIds($tenant,$offer) as $user){
            $data=$this->messageData($tenant,$offer,$delivery,$user);$message=$this->message($data);$key=filter_var($data['recipient'],FILTER_VALIDATE_EMAIL)?strtolower(trim((string)$data['recipient'])):'user:'.$user;
            if(isset($seen[$key]))continue;$seen[$key]=true;
            $s=$this->pdo->prepare("INSERT INTO tenant_offer_sent_notifications(tenant_id,offer_id,delivery_id,actor_id,recipient_user_id,status,recipient,subject,body_sha256) VALUES(?,?,?,?,?,'pending',?,?,?) ON DUPLICATE KEY UPDATE id=id");
            $s->execute([$tenant,$offer,$delivery,$actor,$user,(string)$data['recipient'],$message->subject,hash('sha256',$message->body)]);
        }
    }

    public function dispatchDelivery(int $tenant,int $offer,int $delivery): string
    {
        $s=$this->pdo->prepare('SELECT id FROM tenant_offer_sent_notifications WHERE tenant_id=? AND offer_id=? AND delivery_id=? ORDER BY id');$s->execute([$tenant,$offer,$delivery]);$ids=array_map('intval',$s->fetchAll(PDO::FETCH_COLUMN));
        if(!$ids)return 'none';$statuses=[];
        foreach($ids as $id)try{$statuses[]=$this->dispatch($tenant,$offer,$id);}catch(\Throwable $error){$statuses[]='failed';error_log('Tenant offer sent notification failed before transport: '.$tenant.'/'.$offer.' '.get_class($error));}
        $unique=array_values(array_unique($statuses));if(count($unique)===1)return $unique[0];if(in_array('uncertain',$unique,true))return 'uncertain';if(in_array('failed',$unique,true)||in_array('blocked',$unique,true))return 'partial';return in_array('sent',$unique,true)?'partial':$unique[0];
    }

    public function dispatchPending(int $limit=50): array
    {
        $limit=max(1,min(200,$limit));$rows=$this->pdo->query("SELECT id,tenant_id,offer_id FROM tenant_offer_sent_notifications WHERE status='pending' ORDER BY id LIMIT ".$limit)->fetchAll(PDO::FETCH_ASSOC);$result=['selected'=>count($rows),'sent'=>0,'skipped'=>0,'blocked'=>0,'failed'=>0,'uncertain'=>0,'busy'=>0];
        foreach($rows as $row){$status=$this->dispatch((int)$row['tenant_id'],(int)$row['offer_id'],(int)$row['id']);$result[array_key_exists($status,$result)?$status:'busy']++;}return $result;
    }

    public function history(int $tenant,int $offer): array
    {
        $s=$this->pdo->prepare('SELECT n.id,n.delivery_id,n.status,n.recipient,n.subject,n.error_message,n.started_at,n.completed_at,n.created_at,u.name recipient_name FROM tenant_offer_sent_notifications n LEFT JOIN users u ON u.id=n.recipient_user_id WHERE n.tenant_id=? AND n.offer_id=? ORDER BY n.id DESC');$s->execute([$tenant,$offer]);return $s->fetchAll(PDO::FETCH_ASSOC);
    }

    private function dispatch(int $tenant,int $offer,int $id): string
    {
        if($this->pdo->inTransaction())throw new \LogicException('Offer sent notification delivery owns transaction.');
        $this->pdo->exec('SET TRANSACTION ISOLATION LEVEL SERIALIZABLE');$this->pdo->beginTransaction();
        try{
            $s=$this->pdo->prepare('SELECT * FROM tenant_offer_sent_notifications WHERE id=? AND tenant_id=? AND offer_id=? FOR UPDATE');$s->execute([$id,$tenant,$offer]);$row=$s->fetch(PDO::FETCH_ASSOC);
            if(!$row)throw new \DomainException('Außendienstinformation nicht vorhanden.');if($row['status']!=='pending'){$this->pdo->commit();return (string)$row['status'];}
            $data=$this->messageData($tenant,$offer,(int)$row['delivery_id'],(int)$row['recipient_user_id']);
            if(!$this->eligible($tenant,$offer,(int)$row['delivery_id'],(int)$row['recipient_user_id'],$data))return $this->finish($id,'skipped','Empfänger ist nicht mehr aktiv, zugeordnet oder berechtigt, hat die Benachrichtigung deaktiviert oder erhielt bereits die Kundenmail.');
            $message=$this->message($data);
            if(!hash_equals((string)$row['recipient'],(string)$data['recipient'])||!hash_equals((string)$row['subject'],$message->subject)||!hash_equals((string)$row['body_sha256'],hash('sha256',$message->body)))return $this->finish($id,'failed','Benachrichtigungsinhalt hat sich seit dem Kundenversand geändert.');
            if($this->transport===null&&Env::get('APP_ENV')==='local')return $this->finish($id,'blocked','Externer Versand ist in der lokalen Testinstallation gesperrt.');
            try{$prepared=TenantMailDelivery::prepare($this->pdo,$tenant,$message);}catch(\Throwable $error){return $this->finish($id,'failed',mb_substr($error->getMessage(),0,1000));}
            $this->pdo->prepare("UPDATE tenant_offer_sent_notifications SET status='sending',started_at=NOW(6),error_message=NULL WHERE id=?")->execute([$id]);$this->pdo->commit();
        }catch(\Throwable $error){if($this->pdo->inTransaction())$this->pdo->rollBack();try{$this->pdo->prepare("UPDATE tenant_offer_sent_notifications SET status='failed',error_message=?,completed_at=NOW(6) WHERE id=? AND tenant_id=? AND status='pending'")->execute([mb_substr($error->getMessage(),0,1000),$id,$tenant]);}catch(\Throwable){}return 'failed';}
        try{
            $transport=$this->transport??($prepared['transport']==='smtp'?new SmtpMailTransport(settings:$prepared['smtp']):new PhpMailTransport());if(!$transport->send($prepared['message']))throw new \RuntimeException('Transport hat die Außendienstinformation nicht bestätigt.');
            $this->pdo->prepare("UPDATE tenant_offer_sent_notifications SET status='sent',completed_at=NOW(6),error_message=NULL WHERE id=? AND tenant_id=? AND status='sending'")->execute([$id,$tenant]);return 'sent';
        }catch(\Throwable $error){try{$this->pdo->prepare("UPDATE tenant_offer_sent_notifications SET status='uncertain',error_message=? WHERE id=? AND tenant_id=? AND status='sending'")->execute([mb_substr($error->getMessage(),0,1000),$id,$tenant]);}catch(\Throwable){}error_log('Tenant offer sent notification needs review: '.$tenant.'/'.$offer.' '.get_class($error));return 'uncertain';}
    }

    private function finish(int $id,string $status,string $error): string
    {
        $this->pdo->prepare('UPDATE tenant_offer_sent_notifications SET status=?,error_message=?,completed_at=NOW(6) WHERE id=?')->execute([$status,$error,$id]);$this->pdo->commit();return $status;
    }

    private function recipientIds(int $tenant,int $offer): array
    {
        $s=$this->pdo->prepare("SELECT DISTINCT a.user_id FROM tenant_offer_assignments a JOIN users u ON u.id=a.user_id AND u.status='active' JOIN user_tenant_memberships m ON m.user_id=a.user_id AND m.tenant_id=a.tenant_id AND m.status='active' WHERE a.tenant_id=? AND a.offer_id=? ORDER BY a.user_id");$s->execute([$tenant,$offer]);return array_map('intval',$s->fetchAll(PDO::FETCH_COLUMN));
    }

    private function eligible(int $tenant,int $offer,int $delivery,int $user,array $data): bool
    {
        if(($data['user_status']??'')!=='active'||($data['membership_status']??'')!=='active'||!filter_var($data['recipient']??'',FILTER_VALIDATE_EMAIL)||strtolower(trim((string)$data['recipient']))===strtolower(trim((string)$data['customer_recipient'])))return false;
        if(DatabaseSchema::tableExists($this->pdo,'user_preferences')&&!UserNotificationPreferenceService::enabled($this->pdo,$user,'offer_sent'))return false;
        $s=$this->pdo->prepare("SELECT 1 FROM tenant_offer_assignments a JOIN tenant_offer_deliveries d ON d.tenant_id=a.tenant_id AND d.offer_id=a.offer_id WHERE a.tenant_id=? AND a.offer_id=? AND a.user_id=? AND d.id=? AND d.status='sent'");$s->execute([$tenant,$offer,$user,$delivery]);
        return (bool)$s->fetchColumn()&&(new OfferObjectPermission($this->pdo))->permits($user,$tenant,$offer,'action.offers.view');
    }

    private function messageData(int $tenant,int $offer,int $delivery,int $user): array
    {
        $s=$this->pdo->prepare("SELECT o.offer_number,o.title,c.name customer_name,d.recipient customer_recipient,d.subject customer_subject,u.name recipient_name,u.email recipient,u.status user_status,m.status membership_status,a.name actor_name FROM tenant_offer_deliveries d JOIN offers o ON o.tenant_id=d.tenant_id AND o.id=d.offer_id JOIN customers c ON c.id=o.customer_id JOIN users u ON u.id=? JOIN user_tenant_memberships m ON m.user_id=u.id AND m.tenant_id=o.tenant_id JOIN users a ON a.id=d.actor_id WHERE d.id=? AND d.tenant_id=? AND d.offer_id=? AND d.status='sent'");$s->execute([$user,$delivery,$tenant,$offer]);$data=$s->fetch(PDO::FETCH_ASSOC);
        if(!$data)throw new \DomainException('Kontext der Außendienstinformation ist nicht mehr verfügbar.');$data['url']=TenantOfferUrl::internal($this->pdo,$offer);if($data['url']==='')throw new \DomainException('Für die Außendienstinformation ist keine aktive Mandantendomain verfügbar.');return $data;
    }

    private function message(array $data): MailMessage
    {
        $number=trim((string)$data['offer_number']);$title=trim((string)$data['title']);$customer=trim((string)$data['customer_name']);$recipient=trim((string)$data['customer_recipient']);$name=trim((string)$data['recipient_name']);$actor=trim((string)$data['actor_name']);$url=(string)$data['url'];
        $subject='Angebot versendet: '.$number.($customer!==''?' · '.$customer:'');
        $body="Hallo".($name!==''?' '.$name:'').",\n\ndas Angebot $number".($title!==''?' – '.$title:'')." wurde an den Kunden versendet.\n\nKunde: $customer\nEmpfänger: $recipient\nVersendet von: ".($actor!==''?$actor:'—')."\n\nAngebot öffnen:\n$url";
        return new MailMessage((string)$data['recipient'],$subject,$body,'','','');
    }
}
