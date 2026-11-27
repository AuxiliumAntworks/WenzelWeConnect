<?php
declare(strict_types=1);
namespace App\Tenancy;

use App\Core\{DatabaseSchema,Env};
use App\Services\{MailMessage,MailMimeBuilder,MailTransport,TenderApprovalMessage,UserNotificationPreferenceService};
use PDO;
use Throwable;

/**
 * Nutzerauftrag 27.11.2026: Freigabeanforderung einer Ausschreibung benachrichtigt alle
 * ausgewählten Prüfer über die Systemadresse des Mandanten. Der Plan entsteht in der
 * Freigabetransaktion, der Versand danach. Ein Versuch, der einen Transport erreicht
 * haben kann, wird nie wiederholt. Bestehende Runden erhalten keinen Plan.
 */
final class TenantTenderApprovalNotification
{
    private const TABLE = 'tenant_tender_approval_notifications';
    public const LABELS = ['pending'=>'Ausstehend','sending'=>'Wird gesendet','sent'=>'Gesendet','skipped'=>'Übersprungen','failed'=>'Fehlgeschlagen','uncertain'=>'Versand unklar','blocked'=>'Gesperrt'];

    public function __construct(private readonly PDO $pdo,private readonly string $root,private readonly ?MailTransport $transport=null) {}

    public function ready(): bool { return DatabaseSchema::tableExists($this->pdo,self::TABLE); }

    /** Called by TenantTenderApproval::request() inside its transaction, after inserting the decisions. */
    public function plan(int $actor,int $tenant,int $tender,int $approval,string $mode): void
    {
        if(!$this->pdo->inTransaction())throw new \LogicException('Benachrichtigungsplanung benötigt die Freigabetransaktion.');
        // Code may be uploaded before the migration runs: the approval itself must keep working.
        if(!$this->ready())return;
        $s=$this->pdo->prepare('SELECT d.user_id,u.name,u.email FROM tenant_tender_approval_decisions d JOIN users u ON u.id=d.user_id WHERE d.approval_id=? ORDER BY d.user_id');$s->execute([$approval]);$people=$s->fetchAll(PDO::FETCH_ASSOC);
        if(!$people)return;
        $context=null;$error='';
        try{$context=$this->context($actor,$tenant,$tender);}catch(Throwable $e){$error=mb_substr($e->getMessage(),0,1000);}
        $insert=$this->pdo->prepare('INSERT INTO '.self::TABLE.'(tenant_id,tender_id,approval_id,recipient_user_id,actor_id,recipient,subject,body,body_sha256,status,reason,completed_at) VALUES(?,?,?,?,?,?,?,?,?,?,?,IF(?=\'pending\',NULL,NOW(6)))');
        foreach($people as $person){
            $to=trim((string)$person['email']);$subject='';$body='';$status='pending';$reason=null;
            if($context===null){$status='failed';$reason=$error!==''?$error:'Benachrichtigung konnte nicht vorbereitet werden.';}
            elseif(!filter_var($to,FILTER_VALIDATE_EMAIL)){$status='skipped';$reason='Prüfer hat keine gültige E-Mail-Adresse.';}
            else{
                try{
                    $content=TenderApprovalMessage::render($tenant,TenderApprovalMessage::values($context['tender'],$context['customer'],$person,$context['requester'],$mode,$context['url'],$this->pdo),$this->pdo);
                    $subject=$content['subject'];$body=$content['body'];
                }catch(Throwable $e){$status='failed';$reason=mb_substr('Mailvorlage konnte nicht aufbereitet werden: '.$e->getMessage(),0,1000);}
            }
            $insert->execute([$tenant,$tender,$approval,(int)$person['user_id'],$actor,mb_substr($to,0,255),$subject,$body,hash('sha256',$subject."\n".$body),$status,$reason,$status]);
        }
    }

    /** Explicit post-commit caller. Returns status per notification id. */
    public function dispatchRound(int $tenant,int $tender,int $approval): array
    {
        if($this->pdo->inTransaction())throw new \LogicException('Benachrichtigungsversand benötigt eine eigene Transaktion.');
        if(!$this->ready())return [];
        $s=$this->pdo->prepare("SELECT id FROM ".self::TABLE." WHERE tenant_id=? AND tender_id=? AND approval_id=? AND status='pending' ORDER BY recipient_user_id");$s->execute([$tenant,$tender,$approval]);
        $result=[];
        foreach(array_map('intval',$s->fetchAll(PDO::FETCH_COLUMN)) as $id){
            try{$result[$id]=$this->dispatch($tenant,$tender,$approval,$id);}
            catch(Throwable $e){$result[$id]='failed';error_log('Tenant tender approval notification failed before transport: '.$tenant.'/'.$tender.' '.get_class($e));}
        }
        return $result;
    }

    /** @return array<int,array{status:string,label:string,reason:string,completed_at:?string}> keyed by recipient user id */
    public function forRound(int $tenant,int $tender,int $approval): array
    {
        if(!$this->ready())return [];
        $s=$this->pdo->prepare('SELECT recipient_user_id,status,reason,completed_at FROM '.self::TABLE.' WHERE tenant_id=? AND tender_id=? AND approval_id=?');$s->execute([$tenant,$tender,$approval]);
        $rows=[];
        foreach($s->fetchAll(PDO::FETCH_ASSOC) as $row)$rows[(int)$row['recipient_user_id']]=['status'=>(string)$row['status'],'label'=>self::LABELS[$row['status']]??(string)$row['status'],'reason'=>(string)($row['reason']??''),'completed_at'=>$row['completed_at']];
        return $rows;
    }

    private function dispatch(int $tenant,int $tender,int $approval,int $id): string
    {
        $this->pdo->exec('SET TRANSACTION ISOLATION LEVEL SERIALIZABLE');$this->pdo->beginTransaction();
        try{
            $s=$this->pdo->prepare('SELECT * FROM '.self::TABLE.' WHERE id=? AND tenant_id=? AND tender_id=? AND approval_id=? FOR UPDATE');$s->execute([$id,$tenant,$tender,$approval]);$row=$s->fetch(PDO::FETCH_ASSOC);
            if(!$row)throw new \DomainException('Freigabebenachrichtigung nicht vorhanden.');
            if($row['status']!=='pending'){$this->pdo->commit();return (string)$row['status'];}
            $user=(int)$row['recipient_user_id'];
            $s=$this->pdo->prepare("SELECT 1 FROM tenant_tender_approvals a JOIN tenant_tender_approval_decisions d ON d.approval_id=a.id WHERE a.id=? AND a.tenant_id=? AND a.tender_id=? AND a.status='pending' AND d.user_id=? AND d.status='pending'");$s->execute([$approval,$tenant,$tender,$user]);
            if(!$s->fetchColumn())return $this->finish($id,'skipped','Die Freigabe ist für diesen Prüfer nicht mehr offen.');
            $s=$this->pdo->prepare("SELECT email FROM users WHERE id=? AND status='active'");$s->execute([$user]);$to=trim((string)$s->fetchColumn());
            if(!filter_var($to,FILTER_VALIDATE_EMAIL)||!hash_equals(strtolower((string)$row['recipient']),strtolower($to)))return $this->finish($id,'skipped','Prüfer ist nicht mehr aktiv oder seine E-Mail-Adresse hat sich geändert.');
            if(!(new TenantTenderApproval($this->pdo,$this->root))->decisionAllowed($user,$tenant,$tender))return $this->finish($id,'skipped','Prüfer hat keine aktuelle Freigabe- oder Dokumentleseberechtigung.');
            if(DatabaseSchema::tableExists($this->pdo,'user_preferences')&&!UserNotificationPreferenceService::enabled($this->pdo,$user,'tender_approval'))return $this->finish($id,'skipped','Prüfer hat diese Benachrichtigung deaktiviert.');
            if(!hash_equals((string)$row['body_sha256'],hash('sha256',$row['subject']."\n".$row['body'])))return $this->finish($id,'failed','Benachrichtigungsinhalt wurde verändert.');
            if($this->transport===null&&Env::get('APP_ENV')==='local')return $this->finish($id,'blocked','Externer Versand ist in der lokalen Testinstallation gesperrt.');
            try{$prepared=TenantMailDelivery::prepare($this->pdo,$tenant,new MailMessage($to,(string)$row['subject'],(string)$row['body'],'','','',html:true,format:'attachments'));}
            catch(Throwable $e){return $this->finish($id,'failed',mb_substr('Mandantenversand nicht verfügbar: '.$e->getMessage(),0,1000));}
            // The common system-mail frame may contain inline images.
            [$html,$attachments]=MailMimeBuilder::extractInlineImages($prepared['message']->body);$mail=$prepared['message'];
            $prepared['message']=new MailMessage($mail->to,$mail->subject,$html,$mail->fromEmail,$mail->fromName,$mail->replyTo!==''?$mail->replyTo:$mail->fromEmail,'',$mail->bcc,true,$attachments,'attachments',$tenant);
            // The claim is durable before any external effect; other callers see sending and never resend.
            $this->pdo->prepare("UPDATE ".self::TABLE." SET status='sending',started_at=NOW(6),reason=NULL WHERE id=? AND status='pending'")->execute([$id]);
            $this->pdo->commit();
        }catch(Throwable $e){
            if($this->pdo->inTransaction())$this->pdo->rollBack();
            try{$this->pdo->prepare("UPDATE ".self::TABLE." SET status='failed',reason=?,completed_at=NOW(6) WHERE id=? AND status='pending'")->execute([mb_substr($e->getMessage(),0,1000),$id]);}catch(Throwable){}
            return 'failed';
        }
        try{
            $transport=$this->transport??TenantMailDelivery::transport($prepared);
            if(!$transport->send($prepared['message']))throw new \RuntimeException('Transport hat die Benachrichtigung nicht bestätigt.');
            $this->pdo->prepare("UPDATE ".self::TABLE." SET status='sent',completed_at=NOW(6) WHERE id=? AND status='sending'")->execute([$id]);
            return 'sent';
        }catch(Throwable $e){
            try{$this->pdo->prepare("UPDATE ".self::TABLE." SET status='uncertain',reason=?,completed_at=NOW(6) WHERE id=? AND status='sending'")->execute([mb_substr($e->getMessage(),0,1000),$id]);}catch(Throwable){}
            error_log('Tenant tender approval notification needs review: '.$tenant.'/'.$tender.' '.get_class($e));
            return 'uncertain';
        }
    }

    private function finish(int $id,string $status,string $reason): string
    {
        $this->pdo->prepare('UPDATE '.self::TABLE.' SET status=?,reason=?,completed_at=NOW(6) WHERE id=?')->execute([$status,$reason,$id]);$this->pdo->commit();return $status;
    }

    /** Tender, customer, requester and tenant-domain link of the approval step. */
    private function context(int $actor,int $tenant,int $tender): array
    {
        $s=$this->pdo->prepare('SELECT t.*,c.name customer_name FROM tenders t LEFT JOIN customers c ON c.id=t.customer_id WHERE t.tenant_id=? AND t.id=?');$s->execute([$tenant,$tender]);$row=$s->fetch(PDO::FETCH_ASSOC);
        if(!$row)throw new \DomainException('Ausschreibung für die Benachrichtigung nicht verfügbar.');
        $s=$this->pdo->prepare('SELECT name,email FROM users WHERE id=?');$s->execute([$actor]);$requester=$s->fetch(PDO::FETCH_ASSOC)?:[];
        $s=$this->pdo->prepare('SELECT entry_domain FROM app_tenants WHERE id=? AND access_enabled=1');$s->execute([$tenant]);
        try{$domain=TenantDomain::normalize((string)$s->fetchColumn());}catch(\InvalidArgumentException){$domain='';}
        if(!$domain)throw new \DomainException('Für den Mandanten fehlt eine gültige Einstiegsdomain.');
        // Synthetic IDs must never lead from a local installation into the live system.
        $base=Env::get('APP_ENV')==='local'?'http://127.0.0.1:8088':'https://'.$domain;
        $url=$base.'/system/tenders/show?'.http_build_query(['tenant'=>$tenant,'id'=>$tender,'step'=>6]);
        return ['tender'=>$row,'customer'=>['name'=>(string)($row['customer_name']??'')],'requester'=>$requester,'url'=>$url];
    }
}
