<?php
declare(strict_types=1);
namespace App\Tenancy;

use App\Services\{MailMessage,MailDeliveryService,TenderPortalService,TenderReminderService,UserNotificationPreferenceService};
use DateTimeImmutable;
use PDO;

/** Durable per-recipient claims: uncertain transport results never retry automatically. */
final class TenantTenderReminderWorker
{
    public function __construct(private PDO $pdo,private $deliver=null) {}

    public function run(string $kind,?DateTimeImmutable $now=null,bool $preview=false,?int $tenant=null): array
    {
        if(!in_array($kind,['portal','deadline'],true))throw new \InvalidArgumentException('Ungültiger Erinnerungstyp.');
        $now??=new DateTimeImmutable('now',new \DateTimeZone('Europe/Vienna'));
        $now=$now->setTimezone(new \DateTimeZone('Europe/Vienna'));
        $result=['sent'=>0,'failed'=>0,'skipped'=>0,'due'=>0,'preview'=>$preview];
        if(!$preview&&\App\Core\Env::get('TENANT_TENDER_REMINDERS')!=='1')return $result+['disabled'=>true];
        if($kind==='deadline'&&(int)$now->format('N')>=6)return $result+['weekend'=>true];
        $query=$kind==='portal'
            ? "SELECT p.id,p.tenant_id FROM tender_portals p WHERE p.tenant_id IS NOT NULL AND p.is_active=1 AND p.next_login_due IS NOT NULL"
            : 'SELECT t.id,t.tenant_id FROM tenders t WHERE t.tenant_id IS NOT NULL AND t.submission_deadline IS NOT NULL AND '.TenantTenderTrash::activeSql($this->pdo);
        if($tenant!==null)$query.=' AND '.($kind==='portal'?'p':'t').'.tenant_id='.(int)$tenant;
        $query.=' ORDER BY '.($kind==='portal'?'p':'t').'.id';
        // Include later objects even when earlier ones are already delivered or not due.
        $objects=$this->pdo->query($query)->fetchAll(PDO::FETCH_ASSOC);
        foreach($objects as $object){
            try{$items=$this->candidates($kind,(int)$object['tenant_id'],(int)$object['id'],$now);}catch(\DomainException){$result['skipped']++;continue;}
            foreach($items as $item){
                if($this->exists($item)){$result['skipped']++;continue;}
                $result['due']++;
                if($preview)continue;
                $this->send($kind,$item,$now,$result);
            }
            if(!$preview&&$kind==='deadline')$this->completeRules($items,$now);
        }
        return $result;
    }

    private function candidates(string $kind,int $tenant,int $id,DateTimeImmutable $now): array
    {
        $s=$this->pdo->prepare('SELECT code,entry_domain FROM app_tenants WHERE id=? AND access_enabled=1');$s->execute([$tenant]);$domain=$s->fetch(PDO::FETCH_ASSOC);
        if(!$domain||!TenantDomain::normalize((string)$domain['entry_domain']))return [];
        $base='https://'.$domain['entry_domain'];$items=[];
        if($kind==='portal'){
            $s=$this->pdo->prepare('SELECT p.*,c.name AS customer_name FROM tender_portals p JOIN customers c ON c.id=p.customer_id WHERE p.id=? AND p.tenant_id=?');$s->execute([$id,$tenant]);$row=$s->fetch(PDO::FETCH_ASSOC);
            if(!$row||!$row['is_active']||!$row['login_interval_days']||!$row['next_login_due']||$row['next_login_due']>$now->format('Y-m-d')||$row['mail_sent_for']===$row['next_login_due'])return [];
            $users=[(int)$row['responsible_user_id']];$due=$row['next_login_due'];
            $subject='Portal-Login fällig: '.$row['name'];
            $body="Bitte den Portal-Login durchführen und anschließend in WeConnect bestätigen.\n\nPortal: ".$row['name']."\nKunde: ".$row['customer_name']."\nFällig: ".$due."\n".$base.'/system/tenders/portals?tenant='.$tenant.'&id='.$id.'#portal-editor';
            foreach($users as $user)$items[]=$this->item($tenant,$kind,$id,$due,$user,$subject,$body,$row['revision']);
        }else{
            $s=$this->pdo->prepare('SELECT t.*,c.name AS customer_name,pc.email AS processor_email,sc.email AS sales_email FROM tenders t JOIN customers c ON c.id=t.customer_id LEFT JOIN wenzel_contacts pc ON pc.id=t.processor_contact_id LEFT JOIN wenzel_contacts sc ON sc.id=t.sales_contact_id WHERE t.id=? AND t.tenant_id=? AND '.TenantTenderTrash::activeSql($this->pdo));$s->execute([$id,$tenant]);$row=$s->fetch(PDO::FETCH_ASSOC);
            if(!$row)return [];
            $s=$this->pdo->prepare("SELECT * FROM tender_general_reminders WHERE tender_id=? AND status_code='active'");$s->execute([$id]);$rules=$s->fetchAll(PDO::FETCH_ASSOC);
            if(!$rules){
                $configured=$this->pdo->prepare("SELECT EXISTS(SELECT 1 FROM tender_general_reminders WHERE tender_id=?) OR EXISTS(SELECT 1 FROM tenant_tender_write_audit WHERE tenant_id=? AND tender_id=? AND operation='reminder')");$configured->execute([$id,$tenant,$id]);
                if($configured->fetchColumn())return [];
            }
            if(!$rules&&\App\Core\DatabaseSchema::tableExists($this->pdo,'tender_reminders')){
                $history=$this->pdo->prepare("SELECT id FROM tender_reminders WHERE tender_id=? AND reminder_type='deadline' AND status='sent' LIMIT 1");$history->execute([$id]);if($history->fetchColumn())return [];
            }
            if(!$rules)$rules=[['id'=>0,'title'=>'Standard-Reminder','reminder_kind'=>'deadline_before','offset_value'=>(int)($row['reminder_days_before']??3),'offset_unit'=>'days','recipient_mode'=>'processor','last_sent_at'=>null]];
            $final=['done','submitted','won','lost','cancelled'];
            if(\App\Core\DatabaseSchema::hasColumn($this->pdo,'tender_statuses','is_final'))$final=array_unique([...$final,...$this->pdo->query('SELECT code FROM tender_statuses WHERE is_final=1')->fetchAll(PDO::FETCH_COLUMN)]);
            foreach($rules as $rule){
                if($rule['last_sent_at']!==null)continue;
                if($rule['reminder_kind']==='annual_followup'?in_array($row['status_code'],['cancelled','not_offered'],true):in_array($row['status_code'],$final,true))continue;
                $due=TenderReminderService::generalReminderDueAt($row,$rule,new \DateTimeZone('Europe/Vienna'));if(!$due||$due>$now)continue;
                $contacts=[];
                if(in_array($rule['recipient_mode'],['owner','processor','all_responsible'],true))$contacts[]=(int)$row['processor_contact_id'];
                if(in_array($rule['recipient_mode'],['sales','all_responsible'],true))$contacts[]=(int)$row['sales_contact_id'];
                foreach(array_unique(array_filter($contacts)) as $contact){
                    // Reuse the system's explicit contact-to-user association, then recheck tenant access.
                    $users=UserNotificationPreferenceService::usersForContact($this->pdo,$contact);
                    foreach($users as $user){if(!UserNotificationPreferenceService::active($user))continue;
                    $title=$rule['title']?:TenderReminderService::generalReminderKindLabel($rule['reminder_kind']);
                    $items[]=$this->item($tenant,'deadline',$id,$rule['id'].':'.$due->format('Y-m-d H:i:s'),(int)$user['id'],'Reminder Ausschreibung: '.$title.' · '.$row['title'],"Kunde: ".$row['customer_name']."\nAusschreibung: ".$row['title']."\nAbgabefrist: ".$row['submission_deadline']."\n".$base.'/system/tenders/show?tenant='.$tenant.'&id='.$id.'#tender-general-reminders',$rule['id']);
                    }
                }
            }
        }
        return array_values(array_filter($items));
    }

    private function item(int $tenant,string $kind,int $object,string $cycle,int $user,string $subject,string $body,mixed $revision): ?array
    {
        try{(new TenantTenderPortalAccess($user,$tenant))->require($this->pdo);}catch(\DomainException){return null;}
        $s=$this->pdo->prepare("SELECT email FROM users WHERE id=? AND status='active'");$s->execute([$user]);$email=$s->fetchColumn();
        if(!$email||!filter_var($email,FILTER_VALIDATE_EMAIL)||!UserNotificationPreferenceService::enabled($this->pdo,$user,$kind==='portal'?'tender_portal_login':'tender_reminder'))return null;
        return ['tenant'=>$tenant,'kind'=>$kind,'object'=>$object,'cycle'=>hash('sha256',$cycle),'user'=>$user,'email'=>$email,'subject'=>str_replace(["\r","\n"],' ',$subject),'body'=>$body,'revision'=>$revision];
    }

    private function completeRules(array $items,DateTimeImmutable $now): void
    {
        $groups=[];foreach($items as $item)$groups[$item['cycle']][]=$item;
        foreach($groups as $group){
            $first=$group[0];if(!(int)$first['revision'])continue;
            $this->pdo->exec('SET TRANSACTION ISOLATION LEVEL SERIALIZABLE');$this->pdo->beginTransaction();
            try{
                $current=$this->candidates('deadline',$first['tenant'],$first['object'],$now);
                $currentGroup=array_values(array_filter($current,static fn($item)=>$item['cycle']===$first['cycle']));
                if($currentGroup!==$group){$this->pdo->rollBack();continue;}
                $all=true;
                foreach($group as $item){$s=$this->pdo->prepare('SELECT status FROM tenant_tender_reminder_deliveries WHERE tenant_id=? AND kind=? AND object_id=? AND cycle_hash=? AND recipient_user_id=?');$s->execute([$item['tenant'],$item['kind'],$item['object'],$item['cycle'],$item['user']]);if($s->fetchColumn()!=='sent')$all=false;}
                if($all){$s=$this->pdo->prepare('UPDATE tender_general_reminders SET last_sent_at=?,sent_count=sent_count+1 WHERE id=? AND tender_id=? AND last_sent_at IS NULL');$s->execute([$now->format('Y-m-d H:i:s'),$first['revision'],$first['object']]);}
                $this->pdo->commit();
            }catch(\Throwable $e){if($this->pdo->inTransaction())$this->pdo->rollBack();throw $e;}
        }
    }

    private function exists(array $item): bool
    {
        $s=$this->pdo->prepare('SELECT id FROM tenant_tender_reminder_deliveries WHERE tenant_id=? AND kind=? AND object_id=? AND cycle_hash=? AND recipient_user_id=?');
        $s->execute([$item['tenant'],$item['kind'],$item['object'],$item['cycle'],$item['user']]);return (bool)$s->fetchColumn();
    }

    private function send(string $kind,array $item,DateTimeImmutable $now,array &$result): void
    {
        $id=0;
        try{
            $message=new MailMessage($item['email'],$item['subject'],$item['body'],'','','',tenantId:$item['tenant']);
            if(!$this->deliver)TenantMailDelivery::prepare($this->pdo,$item['tenant'],$message);
            $s=$this->pdo->prepare("INSERT IGNORE INTO tenant_tender_reminder_deliveries(tenant_id,kind,object_id,cycle_hash,recipient_user_id,status,created_at) VALUES(?,?,?,?,?,'sending',?)");
            $s->execute([$item['tenant'],$kind,$item['object'],$item['cycle'],$item['user'],$now->format('Y-m-d H:i:s')]);
            if(!$s->rowCount()){$result['skipped']++;return;}
            $claim=$this->pdo->prepare('SELECT id FROM tenant_tender_reminder_deliveries WHERE tenant_id=? AND kind=? AND object_id=? AND cycle_hash=? AND recipient_user_id=?');
            $claim->execute([$item['tenant'],$kind,$item['object'],$item['cycle'],$item['user']]);$id=(int)$claim->fetchColumn();
            if(!$id)throw new \RuntimeException('Versandreservierung fehlt.');
            $this->pdo->exec('SET TRANSACTION ISOLATION LEVEL SERIALIZABLE');$this->pdo->beginTransaction();
            $current=$this->candidates($kind,$item['tenant'],$item['object'],$now);
            if(\App\Core\Env::get('TENANT_TENDER_REMINDERS')!=='1'||!in_array($item,$current,true)){
                // No transport attempted; permit a later re-enabled recipient for this same cycle.
                $this->pdo->prepare('DELETE FROM tenant_tender_reminder_deliveries WHERE id=? AND status=?')->execute([$id,'sending']);$this->pdo->commit();$result['skipped']++;return;
            }
            $sent=$this->deliver?($this->deliver)($item['tenant'],$message):MailDeliveryService::forTenant($this->pdo,$item['tenant'],$message);
            if(!$sent)throw new \RuntimeException('Transport nicht bestätigt.');
            $this->pdo->prepare("UPDATE tenant_tender_reminder_deliveries SET status='sent',completed_at=? WHERE id=?")->execute([$now->format('Y-m-d H:i:s'),$id]);
            if($kind==='portal')$this->pdo->prepare('UPDATE tender_portals SET mail_sent_for=next_login_due,mail_sent_at=?,mail_error=NULL WHERE id=? AND tenant_id=? AND revision=?')->execute([$now->format('Y-m-d H:i:s'),$item['object'],$item['tenant'],$item['revision']]);
            $this->pdo->commit();$result['sent']++;
        }catch(\Throwable $e){
            if($this->pdo->inTransaction())$this->pdo->rollBack();
            if($id)$this->pdo->prepare("UPDATE tenant_tender_reminder_deliveries SET status='uncertain' WHERE id=?")->execute([$id]);
            if($kind==='portal'&&$id)$this->pdo->prepare('UPDATE tender_portals SET mail_error=? WHERE id=? AND tenant_id=?')->execute(['Versandergebnis unklar. Vor erneutem Versand das Mailprotokoll prüfen.',$item['object'],$item['tenant']]);
            error_log('Tenant tender reminder failure: '.($id?:'preflight').' '.get_class($e));
            $result['failed']++;
        }
    }
}
