<?php
declare(strict_types=1);
namespace App\Tenancy;

use App\Core\{Database,Env};
use App\Services\{MailMessage,MailTransport,MailMimeBuilder,SystemMailTemplateService,TenantMailConfiguration,TenantMailTemplateStore};
use App\Views\CustomerDocumentReviewMail;
use DomainException;
use LogicException;
use PDO;
use Throwable;

/** Durable, per-user reviewer mail. Never retries an attempt that may have reached a transport. */
final class TenantCustomerDocumentReviewNotification
{
    public function __construct(private readonly PDO $pdo,private readonly ?MailTransport $transport=null) {}

    /** Called by the review action inside its SERIALIZABLE transaction, after inserting the event. */
    public function plan(int $actor,int $tenant,int $offer,int $document,int $event): void
    {
        $this->validate($actor,$tenant,$offer,$document,$event);
        if (!$this->pdo->inTransaction()) throw new LogicException('Benachrichtigungsplanung benötigt die Prüftransaktion.');
        $this->authorize($actor,$tenant,$offer,$document);
        $metadata=$this->event($tenant,$offer,$document,$event);
        $data=$this->document($tenant,$offer,$document);
        if ($data['status']!=='internal_review') throw new DomainException('Keine offene Dokumentprüfung.');
        $body=$this->body($tenant,$offer,$document,$data);
        $q=$this->pdo->prepare('SELECT a.id,a.approver_user_id,u.email FROM customer_document_approvals a JOIN users u ON u.id=a.approver_user_id WHERE a.document_id=? AND a.status="pending" ORDER BY a.approver_user_id');
        $q->execute([$document]);$rows=$q->fetchAll(PDO::FETCH_ASSOC);
        $actual=array_map('intval',array_column($rows,'approver_user_id'));$expected=$metadata['approver_user_ids'];sort($expected,SORT_NUMERIC);
        if ($actual!==$expected) throw new DomainException('Prüfer und Anforderungsereignis stimmen nicht überein.');
        foreach ($rows as $row) {
            (new TenantCustomerDocumentAccess($this->pdo))->recipient((int)$row['approver_user_id'],$tenant,$document);
            $to=trim((string)$row['email']);$valid=(bool)filter_var($to,FILTER_VALIDATE_EMAIL);
            $message=new MailMessage($to,CustomerDocumentReviewMail::SUBJECT,$body,'','','',html:true,format:'attachments');
            // Preserve one message per selected user, including two users with the same address.
            $q=$this->pdo->prepare('INSERT INTO tenant_document_review_notifications
                (tenant_id,offer_id,document_id,review_event_id,approval_id,recipient_user_id,actor_id,recipient,subject,body,payload_sha256,status,reason,completed_at)
                VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,IF(?="skipped",NOW(6),NULL))');
            $status=$valid?'pending':'skipped';
            $q->execute([$tenant,$offer,$document,$event,(int)$row['id'],(int)$row['approver_user_id'],$actor,$to,$message->subject,$body,$this->hash($message),$status,$valid?null:'invalid_email',$status]);
        }
    }

    /** Explicit post-commit caller; no cron, route or production activation is installed here. */
    public function dispatchReview(int $actor,int $tenant,int $offer,int $document,int $event): array
    {
        $this->validate($actor,$tenant,$offer,$document,$event);
        $this->begin();
        try {
            $this->authorize($actor,$tenant,$offer,$document);
            $metadata=$this->event($tenant,$offer,$document,$event);
            $this->document($tenant,$offer,$document);
            $q=$this->pdo->prepare('SELECT id,recipient_user_id FROM tenant_document_review_notifications WHERE tenant_id=? AND COALESCE(offer_id,0)=? AND document_id=? AND review_event_id=? ORDER BY recipient_user_id');
            $q->execute([$tenant,$offer,$document,$event]);$rows=$q->fetchAll(PDO::FETCH_ASSOC);
            $expected=$metadata['approver_user_ids'];sort($expected,SORT_NUMERIC);
            if (array_map('intval',array_column($rows,'recipient_user_id'))!==$expected) {
                throw new DomainException('Kein vollständiger Versandplan für diese Prüfanforderung. Historische Anforderungen nicht nachträglich versenden.');
            }
            $this->pdo->commit();
        } catch (Throwable $error) { $this->rollback();throw $error; }
        $result=[];
        foreach ($rows as $row) {
            $status=$this->dispatch($actor,$tenant,$offer,$document,$event,(int)$row['id']);
            $result[(int)$row['id']]=$status;
            // Like the deployed loop, do not continue after a failed/ambiguous delivery.
            if (in_array($status,['failed','uncertain','sending','blocked'],true)) break;
        }
        return $result;
    }

    private function dispatch(int $actor,int $tenant,int $offer,int $document,int $event,int $id): string
    {
        $this->begin();
        try {
            $this->authorize($actor,$tenant,$offer,$document);
            $this->event($tenant,$offer,$document,$event);
            // Same document-first lock order as requestReview(), which replaces the approval rows.
            $data=$this->document($tenant,$offer,$document,true);
            $q=$this->pdo->prepare('SELECT * FROM tenant_document_review_notifications WHERE id=? AND tenant_id=? AND COALESCE(offer_id,0)=? AND document_id=? AND review_event_id=? FOR UPDATE');
            $q->execute([$id,$tenant,$offer,$document,$event]);$row=$q->fetch(PDO::FETCH_ASSOC);
            if (!$row) throw new DomainException('Benachrichtigung nicht verfügbar.');
            if ($row['status']!=='pending') { $this->pdo->commit();return (string)$row['status']; }
            $q=$this->pdo->prepare('SELECT status FROM customer_document_approvals WHERE id=? AND document_id=? AND approver_user_id=?');
            $q->execute([(int)$row['approval_id'],$document,(int)$row['recipient_user_id']]);
            if ($data['status']!=='internal_review' || $q->fetchColumn()!=='pending') {
                return $this->finish($row,$actor,'skipped','review_no_longer_pending');
            }
            $q=$this->pdo->prepare('SELECT MAX(id) FROM customer_document_events WHERE document_id=? AND event_type="review_requested"');$q->execute([$document]);
            if ((int)$q->fetchColumn()!==$event) return $this->finish($row,$actor,'skipped','review_replaced');
            try { (new TenantCustomerDocumentAccess($this->pdo))->recipient((int)$row['recipient_user_id'],$tenant,$document); }
            catch (DomainException) { return $this->finish($row,$actor,'skipped','recipient_access_revoked'); }
            $q=$this->pdo->prepare('SELECT email FROM users WHERE id=? AND status="active"');$q->execute([(int)$row['recipient_user_id']]);$to=trim((string)$q->fetchColumn());
            if (!filter_var($to,FILTER_VALIDATE_EMAIL)) return $this->finish($row,$actor,'skipped','invalid_email');
            $message=new MailMessage($to,CustomerDocumentReviewMail::SUBJECT,$this->body($tenant,$offer,$document,$data),'','','',html:true,format:'attachments');
            if (!hash_equals((string)$row['payload_sha256'],$this->hash($message))
                || !hash_equals((string)$row['recipient'],$message->to) || !hash_equals((string)$row['subject'],$message->subject)
                || !hash_equals((string)$row['body'],$message->body)) {
                return $this->finish($row,$actor,'failed','message_changed');
            }
            if ($this->transport===null && Env::get('APP_ENV')==='local') {
                $this->pdo->commit();return 'blocked'; // No transport construction, network connection or claiming.
            }
            try { $prepared=TenantMailDelivery::prepare($this->pdo,$tenant,$message); }
            catch (Throwable) { return $this->finish($row,$actor,'failed','sender_unavailable'); }
            $this->pdo->prepare('UPDATE tenant_document_review_notifications SET status="sending",claimed_by=?,started_at=NOW(6),reason=NULL WHERE id=? AND status="pending"')->execute([$actor,$id]);
            $this->audit($row,$actor,'sending',null);
            // The common system-mail frame may contain inline images, as on the deployed path.
            [$html,$attachments]=MailMimeBuilder::extractInlineImages($prepared['message']->body);
            $mail=$prepared['message'];
            // Internal review notices have no archive BCC in the existing workflow.
            $prepared['message']=new MailMessage($mail->to,$mail->subject,$html,$mail->fromEmail,$mail->fromName,
                $mail->replyTo!==''?$mail->replyTo:$mail->fromEmail,'','',true,$attachments,'attachments',$tenant);
            // The claim is durable before any external effect. Other callers see sending and never resend.
            $this->pdo->commit();
        } catch (Throwable $error) { $this->rollback();throw $error; }
        try {
            $transport=$this->transport??TenantMailDelivery::transport($prepared);
            $sent=$transport->send($prepared['message']);
        } catch (Throwable) { $sent=false; }
        // A false return/exception may still mean accepted by the remote system. Never auto-retry it.
        $status=$sent?'sent':'uncertain';
        try {
            $this->begin();
            $q=$this->pdo->prepare('SELECT status FROM tenant_document_review_notifications WHERE id=? FOR UPDATE');$q->execute([$id]);
            if ($q->fetchColumn()!=='sending') throw new LogicException('Versandnachweis wurde zwischenzeitlich geändert.');
            return $this->finish($row,$actor,$status,$sent?null:'transport_unconfirmed');
        } catch (Throwable) {
            $this->rollback();
            // Keep durable sending if the receipt cannot be committed. Reconciliation is required.
            error_log('Customer document review receipt uncertain: '.$id);
            return 'uncertain';
        }
    }

    private function body(int $tenant,int $offer,int $document,array $data): string
    {
        if (Database::optionalPdo()!==$this->pdo) throw new LogicException('Mailvorlage benötigt denselben Datenbankkontext.');
        if (!TenantMailConfiguration::active($this->pdo) || !TenantMailTemplateStore::active($this->pdo)) {
            throw new DomainException('Mandantenbezogene Mailvorlagen sind noch nicht bereit.');
        }
        return TenantMailTemplateStore::within($this->pdo,$tenant,function()use($offer,$document,$data):string {
            $inner=CustomerDocumentReviewMail::html($data,$this->url($offer,$document),SystemMailTemplateService::primary());
            return SystemMailTemplateService::prepare(CustomerDocumentReviewMail::SUBJECT,$inner,true)[0];
        });
    }

    private function document(int $tenant,int $offer,int $document,bool $lock=false): array
    {
        $q=$this->pdo->prepare('SELECT d.*,c.name customer_name,cc.title contact_title,cc.first_name contact_first_name,cc.last_name contact_last_name,o.offer_number,o.title offer_title
            FROM customer_documents d LEFT JOIN offers o ON o.id=d.offer_id AND o.tenant_id=d.tenant_id
            JOIN customers c ON c.id=d.customer_id LEFT JOIN customer_contacts cc ON cc.id=d.customer_contact_id
            WHERE d.id=? AND d.tenant_id=? AND COALESCE(d.offer_id,0)=? AND d.document_type IN ("letter","upload")'.($lock?' FOR UPDATE':''));
        $q->execute([$document,$tenant,$offer]);$data=$q->fetch(PDO::FETCH_ASSOC);
        if (!$data) throw new DomainException('Dokument nicht verfügbar.');
        return $data;
    }

    private function event(int $tenant,int $offer,int $document,int $event): array
    {
        $q=$this->pdo->prepare('SELECT metadata_json FROM customer_document_events WHERE id=? AND document_id=? AND event_type="review_requested"');$q->execute([$event,$document]);
        $data=json_decode((string)$q->fetchColumn(),true);
        if (!is_array($data) || ($data['tenant_action']['tenant']??null)!==$tenant || ($data['tenant_action']['offer']??null)!==$offer
            || ($data['tenant_action']['action']??null)!=='request_review' || empty($data['approver_user_ids']) || !is_array($data['approver_user_ids'])) {
            throw new DomainException('Prüfanforderung nicht verfügbar.');
        }
        return $data;
    }

    private function url(int $offer,int $document): string
    {
        if ($offer===0) return TenantCustomerDocumentUrl::internal($this->pdo,$document);
        $url=TenantOfferUrl::internal($this->pdo,$offer);
        if ($url==='') throw new DomainException('Mandantendomain für die Prüferbenachrichtigung fehlt.');
        return preg_replace('~/system/offers/show\?.*$~','/system/documents/show?id='.$document,$url);
    }

    private function hash(MailMessage $message): string { return hash('sha256',json_encode([$message->to,$message->subject,$message->body],JSON_THROW_ON_ERROR)); }
    private function validate(int $actor,int $tenant,int $offer,int $document,int $event): void
    {
        if (!TenantCustomerDocumentMode::enabled() || !TenantWorkspace::enabled() || (min($actor,$tenant,$document,$event)<1 || $offer<0)) throw new DomainException('Mandanten-Dokumentversand ist nicht freigegeben.');
    }
    private function authorize(int $actor,int $tenant,int $offer,int $document): void
    {
        $row=(new TenantCustomerDocumentAccess($this->pdo))->document($actor,$tenant,$document,'documents.approval.request');
        if ((int)($row['offer_id']??0)!==$offer) throw new DomainException('Falscher Angebotsbezug.');
    }
    private function begin(): void
    {
        if ($this->pdo->inTransaction()) throw new LogicException('Dokumentbenachrichtigung benötigt eine eigene Transaktion.');
        $this->pdo->exec('SET TRANSACTION ISOLATION LEVEL SERIALIZABLE');$this->pdo->beginTransaction();
    }
    private function rollback(): void { if ($this->pdo->inTransaction()) $this->pdo->rollBack(); }
    private function finish(array $row,int $actor,string $status,?string $reason): string
    {
        $this->pdo->prepare('UPDATE tenant_document_review_notifications SET status=?,reason=?,completed_at=NOW(6) WHERE id=?')->execute([$status,$reason,(int)$row['id']]);
        $this->audit($row,$actor,$status,$reason);$this->pdo->commit();return $status;
    }
    private function audit(array $row,int $actor,string $status,?string $reason): void
    {
        $data=['tenant_id'=>(int)$row['tenant_id'],'offer_id'=>(int)$row['offer_id'],'review_event_id'=>(int)$row['review_event_id'],
            'notification_id'=>(int)$row['id'],'recipient_user_id'=>(int)$row['recipient_user_id'],'status'=>$status,'reason'=>$reason];
        $this->pdo->prepare('INSERT INTO audit_logs(user_id,event_type,entity_type,entity_id,new_data,created_at) VALUES(?,"customer_document.review_notification","customer_document",?,?,NOW())')->execute([$actor,(string)$row['document_id'],json_encode($data,JSON_THROW_ON_ERROR)]);
    }
}
