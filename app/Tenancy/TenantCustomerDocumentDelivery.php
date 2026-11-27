<?php
declare(strict_types=1);
namespace App\Tenancy;
use App\Services\CustomerDocumentInsertId;
use App\Core\{Database,Env};
use App\Services\{CustomerDocumentService,MailMessage,MailTransport,MailMimeBuilder,SystemMailTemplateService,TenantMailConfiguration,TenantMailTemplateStore};
use DomainException;
use InvalidArgumentException;
use LogicException;
use PDO;
use Throwable;

/** Durable internal/external link delivery. A claimed attempt is never automatically retried. */
final class TenantCustomerDocumentDelivery
{
    public function __construct(private readonly PDO $pdo,private readonly ?MailTransport $transport=null) {}

    public function plan(int $actor,int $tenant,int $document,string $action,string $expected,string $request,array $input): int
    {
        $right=$this->right($action);
        foreach (['mail_subject','mail_message','recipient_email'] as $field) if (isset($input[$field]) && !is_string($input[$field])) throw new InvalidArgumentException('Ungültige Versanddaten.');
        if (!preg_match('/^[a-f0-9]{64}$/D',$expected) || !preg_match('/^[a-f0-9]{32}$/D',$request)) throw new InvalidArgumentException('Ungültiger Versandauftrag.');
        $payload=array_intersect_key($input,array_flip(['mail_subject','mail_message','recipient_email','internal_user_ids']));ksort($payload);
        $hash=hash('sha256',json_encode([$action,$payload],JSON_THROW_ON_ERROR));
        $this->begin();
        try {
            $row=(new TenantCustomerDocumentAccess($this->pdo))->document($actor,$tenant,$document,$right,true);
            $q=$this->pdo->prepare('SELECT * FROM tenant_document_operations WHERE tenant_id=? AND actor_id=? AND request_key=? FOR UPDATE');$q->execute([$tenant,$actor,$request]);$old=$q->fetch(PDO::FETCH_ASSOC);
            if ($old) {
                if ($old['action_code']!==$action || (int)$old['document_id']!==$document || !hash_equals($old['payload_sha256'],$hash)) throw new PermissionConflict('Versandauftrag bereits anders verwendet.');
                $this->pdo->commit();return (int)$old['id'];
            }
            $captured=(new TenantCustomerDocumentState($this->pdo))->capture($tenant,(int)($row['offer_id']??0),$document,true);
            if (!hash_equals($expected,TenantCustomerDocumentState::version($captured))) throw new PermissionConflict('Dokument wurde zwischenzeitlich geändert.');
            if ($action==='send_contact' && ($row['status']!=='released' || !(int)$row['public_enabled'])) throw new DomainException('Das Dokument muss extern freigegeben sein.');
            $data=CustomerDocumentService::document($this->pdo,$document);
            $subject=$input['mail_subject']??(string)$row['subject'];
            if (!mb_check_encoding($subject,'UTF-8') || preg_match('/[\r\n\x00]/',$subject)) throw new InvalidArgumentException('Ungültiger Mailbetreff.');
            $message=$input['mail_message']??($action==='send_internal'?'Dokument zur internen Information.':'Ihr Dokument steht zum Abruf bereit.');
            $recipients=[];
            if ($action==='send_contact') {
                $email=trim($input['recipient_email']??(string)($data['contact_email']??''));
                if (!filter_var($email,FILTER_VALIDATE_EMAIL)) throw new InvalidArgumentException('Eine gültige Empfängeradresse ist erforderlich.');
                $recipients[]=[null,$email];
            } else {
                if (!is_array($input['internal_user_ids']??null) || !$input['internal_user_ids']) throw new InvalidArgumentException('Mindestens ein interner Empfänger ist erforderlich.');
                $ids=[];
                foreach ($input['internal_user_ids'] as $value) {
                    if ((!is_int($value) && !is_string($value)) || !preg_match('/^[1-9][0-9]*$/D',(string)$value) || filter_var($value,FILTER_VALIDATE_INT)===false) throw new InvalidArgumentException('Ungültiger interner Empfänger.');
                    $ids[(int)$value]=(int)$value;
                }
                sort($ids,SORT_NUMERIC);
                foreach ($ids as $id) {
                    (new TenantCustomerDocumentAccess($this->pdo))->recipient($id,$tenant,$document);
                    $q=$this->pdo->prepare('SELECT email FROM users WHERE id=? AND status="active"');$q->execute([$id]);$recipients[]=[$id,trim((string)$q->fetchColumn())];
                }
            }
            $body=$this->body($tenant,$document,$action,$data,$subject,$message);
            $documentHash=$this->documentHash($captured);
            $q=$this->pdo->prepare('INSERT INTO tenant_document_operations(tenant_id,actor_id,request_key,action_code,payload_sha256,document_id,result_json) VALUES(?,?,?,?,?,?,?)');
            $q->execute([$tenant,$actor,$request,$action,$hash,$document,json_encode(['expected'=>$expected,'message'=>$message],JSON_THROW_ON_ERROR)]);$operation=CustomerDocumentInsertId::last($this->pdo,'tenant_document_operations');
            foreach ($recipients as [$user,$to]) {
                $valid=(bool)filter_var($to,FILTER_VALIDATE_EMAIL);$status=$valid?'pending':'skipped';
                $payloadHash=$this->mailHash($to,$subject,$body);
                $q=$this->pdo->prepare('INSERT INTO tenant_document_deliveries(tenant_id,document_id,operation_id,actor_id,action_code,recipient_user_id,recipient,subject,body,payload_sha256,document_sha256,status,reason,completed_at) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,IF(?="skipped",NOW(6),NULL))');
                $q->execute([$tenant,$document,$operation,$actor,$action,$user,$to,$subject,$body,$payloadHash,$documentHash,$status,$valid?null:'invalid_email',$status]);
            }
            $this->audit($actor,$document,['tenant_id'=>$tenant,'operation_id'=>$operation,'status'=>'planned','recipients'=>count($recipients)]);
            $this->pdo->commit();return $operation;
        } catch (Throwable $error) {$this->rollback();throw $error;}
    }

    public function dispatch(int $actor,int $tenant,int $document,int $operation): array
    {
        $this->begin();
        try {
            $q=$this->pdo->prepare('SELECT * FROM tenant_document_operations WHERE id=? AND tenant_id=? AND document_id=?');$q->execute([$operation,$tenant,$document]);$op=$q->fetch(PDO::FETCH_ASSOC);
            if (!$op) throw new DomainException('Versandauftrag nicht verfügbar.');
            (new TenantCustomerDocumentAccess($this->pdo))->document($actor,$tenant,$document,$this->right($op['action_code']));
            // The original actor owns dispatch. Administrators can reconcile evidence, never impersonate a sender.
            if ((int)$op['actor_id']!==$actor) throw new DomainException('Versandauftrag gehört einem anderen Absender.');
            $q=$this->pdo->prepare('SELECT id FROM tenant_document_deliveries WHERE operation_id=? AND tenant_id=? AND document_id=? ORDER BY id');$q->execute([$operation,$tenant,$document]);$ids=$q->fetchAll(PDO::FETCH_COLUMN);
            if (!$ids) throw new DomainException('Versandplan fehlt.');
            $this->pdo->commit();
        } catch (Throwable $error) {$this->rollback();throw $error;}
        $result=[];
        foreach ($ids as $id) {
            $status=$this->one($actor,$tenant,$document,(int)$id);$result[(int)$id]=$status;
            if (in_array($status,['failed','uncertain','sending','blocked'],true)) break;
        }
        if ($op['action_code']==='send_internal') $this->completeInternal($actor,$tenant,$document,$operation);
        return $result;
    }

    private function one(int $actor,int $tenant,int $document,int $id): string
    {
        $this->begin();
        try {
            $doc=(new TenantCustomerDocumentAccess($this->pdo))->document($actor,$tenant,$document,'view',true);
            $q=$this->pdo->prepare('SELECT * FROM tenant_document_deliveries WHERE id=? AND tenant_id=? AND document_id=? FOR UPDATE');$q->execute([$id,$tenant,$document]);$row=$q->fetch(PDO::FETCH_ASSOC);
            if (!$row || (int)$row['actor_id']!==$actor) throw new DomainException('Versandbeleg nicht verfügbar.');
            (new TenantCustomerDocumentAccess($this->pdo))->document($actor,$tenant,$document,$this->right($row['action_code']));
            if ($row['status']!=='pending') {$this->pdo->commit();return $row['status'];}
            $captured=(new TenantCustomerDocumentState($this->pdo))->capture($tenant,(int)($doc['offer_id']??0),$document,true);
            if (!hash_equals($row['document_sha256'],$this->documentHash($captured)) || ($row['action_code']==='send_contact' && ($doc['status']!=='released' || !(int)$doc['public_enabled']))) return $this->finish($row,'failed','document_changed');
            if ($row['recipient_user_id']!==null) {
                try {(new TenantCustomerDocumentAccess($this->pdo))->recipient((int)$row['recipient_user_id'],$tenant,$document);}
                catch (DomainException) {return $this->finish($row,'skipped','recipient_access_revoked');}
                $q=$this->pdo->prepare('SELECT email FROM users WHERE id=? AND status="active"');$q->execute([(int)$row['recipient_user_id']]);
                if (!hash_equals($row['recipient'],trim((string)$q->fetchColumn()))) return $this->finish($row,'failed','recipient_changed');
            }
            if (!hash_equals($row['payload_sha256'],$this->mailHash($row['recipient'],$row['subject'],$row['body']))) return $this->finish($row,'failed','message_changed');
            if ($this->transport===null && Env::get('APP_ENV')==='local') {$this->pdo->commit();return 'blocked';}
            try {$prepared=TenantMailDelivery::prepare($this->pdo,$tenant,new MailMessage($row['recipient'],$row['subject'],$row['body'],'','','',html:true,format:'attachments'));}
            catch (Throwable) {return $this->finish($row,'failed','sender_unavailable');}
            [$html,$attachments]=MailMimeBuilder::extractInlineImages($prepared['message']->body);$m=$prepared['message'];
            // Preserve the document workflow's envelope: no CC/archive BCC, fallback reply-to is the sender.
            $prepared['message']=new MailMessage($m->to,$m->subject,$html,$m->fromEmail,$m->fromName,$m->replyTo!==''?$m->replyTo:$m->fromEmail,'','',true,$attachments,'attachments',$tenant);
            $this->pdo->prepare('UPDATE tenant_document_deliveries SET status="sending",claimed_by=?,started_at=NOW(6),reason=NULL WHERE id=?')->execute([$actor,$id]);
            $this->audit($actor,$document,['tenant_id'=>$tenant,'delivery_id'=>$id,'status'=>'sending']);$this->pdo->commit();
        } catch (Throwable $error) {$this->rollback();throw $error;}
        try {$sent=($this->transport??TenantMailDelivery::transport($prepared))->send($prepared['message']);}catch (Throwable) {$sent=false;}
        try {
            $this->begin();$q=$this->pdo->prepare('SELECT status FROM tenant_document_deliveries WHERE id=? FOR UPDATE');$q->execute([$id]);
            if ($q->fetchColumn()!=='sending') throw new LogicException('Versandbeleg wurde inzwischen geklärt.');
            return $this->finish($row,$sent?'sent':'uncertain',$sent?null:'transport_unconfirmed');
        } catch (Throwable) {$this->rollback();error_log('Customer document delivery receipt uncertain: '.$id);return 'uncertain';}
    }

    /** Existing document mail body (message, system button, document number); shared with the internal mail page. */
    public function body(int $tenant,int $document,string $action,array $row,string $subject,string $message): string
    {
        if (Database::optionalPdo()!==$this->pdo || !TenantMailConfiguration::active($this->pdo) || !TenantMailTemplateStore::active($this->pdo)) throw new DomainException('Mandanten-Mailvorlagen nicht bereit.');
        return TenantMailTemplateStore::within($this->pdo,$tenant,function()use($document,$action,$row,$subject,$message):string {
            $url=TenantCustomerDocumentUrl::internal($this->pdo,$document);
            if ($action==='send_contact') $url=preg_replace('~/system/documents/show\?.*$~','/dokument?token='.rawurlencode((string)$row['public_token']),$url);
            $color=SystemMailTemplateService::primary();
            $button='<a href="'.\e($url).'" style="display:inline-block;padding:10px 16px;background:'.\e($color).';color:#111429;text-decoration:none;font-weight:700;border-radius:6px">'.($action==='send_contact'?'Dokument öffnen':'Dokument im System öffnen').'</a>';
            $body='<div style="font-family:Montserrat,Arial,sans-serif'.($action==='send_contact'?';color:#111429':'').'"><p>'.nl2br(\e($message)).'</p><p>'.$button.'</p><p'.($action==='send_contact'?' style="color:#667085;font-size:12px"':'').'>'.\e((string)$row['document_number']).'</p></div>';
            return SystemMailTemplateService::prepare($subject,$body,true)[0];
        });
    }
    private function documentHash(array $captured): string {unset($captured['last_event']);return TenantCustomerDocumentState::version($captured);}
    private function mailHash(string $to,string $subject,string $body): string {return hash('sha256',json_encode([$to,$subject,$body],JSON_THROW_ON_ERROR));}
    private function finish(array $row,string $status,?string $reason): string
    {
        $this->pdo->prepare('UPDATE tenant_document_deliveries SET status=?,reason=?,completed_at=NOW(6) WHERE id=?')->execute([$status,$reason,(int)$row['id']]);
        $this->audit((int)$row['actor_id'],(int)$row['document_id'],['tenant_id'=>(int)$row['tenant_id'],'delivery_id'=>(int)$row['id'],'status'=>$status,'reason'=>$reason]);
        if ($status==='sent' && $row['action_code']==='send_contact') {
            $q=$this->pdo->prepare('SELECT result_json FROM tenant_document_operations WHERE id=?');$q->execute([(int)$row['operation_id']]);$result=json_decode((string)$q->fetchColumn(),true,512,JSON_THROW_ON_ERROR);
            $this->pdo->prepare('INSERT INTO customer_document_events(document_id,event_type,user_id,recipient_email,comment,metadata_json,created_at) VALUES(?,"sent_contact",?,?,?,?,NOW())')->execute([(int)$row['document_id'],(int)$row['actor_id'],$row['recipient'],$result['message']??'',json_encode(['tenant_id'=>(int)$row['tenant_id'],'delivery_id'=>(int)$row['id']],JSON_THROW_ON_ERROR)]);
        }
        $this->pdo->commit();return $status;
    }
    /** Keep the deployed single internal-send event after the whole recipient loop succeeds. */
    private function completeInternal(int $actor,int $tenant,int $document,int $operation): void
    {
        $this->begin();
        try {
            $q=$this->pdo->prepare('SELECT result_json FROM tenant_document_operations WHERE id=? AND tenant_id=? AND document_id=? AND actor_id=? AND action_code="send_internal" FOR UPDATE');$q->execute([$operation,$tenant,$document,$actor]);$raw=$q->fetchColumn();
            if ($raw===false) throw new DomainException('Versandauftrag fehlt.');
            $result=json_decode($raw,true,512,JSON_THROW_ON_ERROR);
            $q=$this->pdo->prepare('SELECT status,recipient_user_id FROM tenant_document_deliveries WHERE operation_id=? ORDER BY id');$q->execute([$operation]);$rows=$q->fetchAll(PDO::FETCH_ASSOC);
            if (isset($result['event_id']) || !$rows || array_filter($rows,static fn(array $r):bool=>!in_array($r['status'],['sent','skipped'],true))) {$this->pdo->commit();return;}
            $ids=array_map('intval',array_column($rows,'recipient_user_id'));
            $this->pdo->prepare('INSERT INTO customer_document_events(document_id,event_type,user_id,metadata_json,created_at) VALUES(?,"sent_internal",?,?,NOW())')->execute([$document,$actor,json_encode(['user_ids'=>$ids,'tenant_id'=>$tenant,'operation_id'=>$operation],JSON_THROW_ON_ERROR)]);$result['event_id']=CustomerDocumentInsertId::last($this->pdo,'customer_document_events');
            $this->pdo->prepare('UPDATE tenant_document_operations SET result_json=? WHERE id=?')->execute([json_encode($result,JSON_THROW_ON_ERROR),$operation]);
            $this->audit($actor,$document,['tenant_id'=>$tenant,'operation_id'=>$operation,'status'=>'completed','event_id'=>$result['event_id']]);$this->pdo->commit();
        } catch (Throwable $error) {$this->rollback();throw $error;}
    }

    private function right(string $action): string {return match($action){'send_contact'=>'documents.send.external','send_internal'=>'documents.send.internal',default=>throw new InvalidArgumentException('Ungültige Versandaktion.')};}
    private function audit(int $actor,int $document,array $data): void {$this->pdo->prepare('INSERT INTO audit_logs(user_id,event_type,entity_type,entity_id,new_data,created_at) VALUES(?,"customer_document.delivery","customer_document",?,?,NOW())')->execute([$actor,(string)$document,json_encode($data,JSON_THROW_ON_ERROR)]);}
    private function begin(): void
    {
        if (!TenantCustomerDocumentMode::enabled() || !TenantWorkspace::enabled()) throw new DomainException('Mandantenversand nicht freigegeben.');
        if ($this->pdo->inTransaction()) throw new LogicException('Versand benötigt eine eigene Transaktion.');
        $this->pdo->exec('SET TRANSACTION ISOLATION LEVEL SERIALIZABLE');$this->pdo->beginTransaction();
    }
    private function rollback(): void {if ($this->pdo->inTransaction()) $this->pdo->rollBack();}
}
