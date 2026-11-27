<?php
declare(strict_types=1);
namespace App\Tenancy;

use App\Core\Env;
use App\Services\{MailMessage,MailTransport,SmtpMailTransport,PhpMailTransport};
use DomainException;
use PDO;

/** Durable attempt before external I/O. Ambiguous outcomes never trigger automatic retry. */
final class TenantOfferDelivery
{
    private string $followUpStatus='none';
    private string $userCopyStatus='none';

    public function __construct(private readonly PDO $pdo,private readonly string $root,private readonly ?MailTransport $transport=null,private readonly ?TenantOfferSentNotification $notifications=null,private readonly ?TenantOfferSentLead $leads=null,private readonly ?TenantOfferCustomerPackage $packages=null,private readonly ?TenantOfferLeadFollowUp $leadFollowUp=null) {}

    public function followUpStatus(): string {return $this->followUpStatus;}

    public function userCopyStatus(): string {return $this->userCopyStatus;}

    public function allowedToReconcile(int $actor,int $tenant,int $offer,string $action='pdf.send'): bool
    {
        $filter=TenantScopeReadFilter::forUser($actor,$tenant,'offers.delivery.reconcile','offer_delivery_',3);
        $s=$this->pdo->prepare('SELECT '.$filter['where']);$s->execute($filter['params']);
        if(!$s->fetchColumn())return false;
        try{(new TenantOfferAccess($this->pdo))->offer($actor,$tenant,$offer,$action);return true;}
        catch(DomainException){return false;}
    }

    public function history(int $actor,int $tenant,int $offer,string $action='pdf.send'): array
    {
        if(!in_array($action,['pdf.send','link.send'],true))throw new DomainException('Unbekannte Versandart.');
        (new TenantOfferAccess($this->pdo))->offer($actor,$tenant,$offer,$action);
        $s=$this->pdo->prepare('SELECT d.id,d.status,d.recipient,d.subject,d.created_at,d.completed_at,d.reconciliation,d.reconciliation_reason,d.reconciled_at,a.name AS actor_name,r.name AS reconciled_by_name FROM tenant_offer_deliveries d LEFT JOIN users a ON a.id=d.actor_id LEFT JOIN users r ON r.id=d.reconciled_by WHERE d.tenant_id=? AND d.offer_id=? ORDER BY d.id DESC');
        $s->execute([$tenant,$offer]);return $s->fetchAll(PDO::FETCH_ASSOC);
    }

    public static function reconcilable(array $delivery): bool
    {
        if(($delivery['status']??'')==='uncertain')return true;
        return ($delivery['status']??'')==='sending'&&strtotime((string)($delivery['created_at']??''))<=time()-900;
    }

    public function send(int $actor,int $tenant,int $offer,string $expected,string $request,array $input): string
    {
        return $this->deliver($actor,$tenant,$offer,$expected,$request,$input,false);
    }

    /** Full existing HTML composition, explicitly selected by the future legacy-form adapter. */
    public function sendComposed(int $actor,int $tenant,int $offer,string $expected,string $request,array $input): string
    {
        return $this->deliver($actor,$tenant,$offer,$expected,$request,$input,true);
    }

    /**
     * Existing link-mail form (decisions 25.11.2026): the same composed delivery and follow-ups as the PDF mail,
     * without attachment; a secure customer link (V4) for the "To" contact is created in the delivery transaction.
     */
    public function sendComposedLink(int $actor,int $tenant,int $offer,string $expected,string $request,array $input): string
    {
        return $this->deliver($actor,$tenant,$offer,$expected,$request,$input,true,'link');
    }

    /**
     * Read-only check before rendering; repeated with locks inside the delivery transaction.
     * Nutzerentscheidung 27.11.2026: any valid address may receive the link. A matching active contact of the
     * customer is still recorded; otherwise 0 (no contact) and the link stores the entered address.
     */
    public static function linkRecipient(PDO $pdo,int $tenant,array $offer,string $email,bool $lock=false): int
    {
        $email=trim($email);
        if(!filter_var($email,FILTER_VALIDATE_EMAIL)||strlen($email)>254)throw new TenantOfferLinkRecipientInvalid();
        $s=$pdo->prepare("SELECT cc.id FROM customer_contacts cc
            LEFT JOIN offer_customer_contacts occ ON occ.offer_id=? AND occ.customer_contact_id=cc.id
            WHERE cc.customer_id=? AND LOWER(TRIM(cc.email))=LOWER(?) AND (cc.status IS NULL OR cc.status='' OR cc.status='active')
            ORDER BY (cc.id=?) DESC,(occ.customer_contact_id IS NOT NULL) DESC,cc.id LIMIT 1".($lock?' FOR UPDATE':''));
        $s->execute([(int)$offer['id'],(int)$offer['customer_id'],$email,(int)($offer['customer_contact_id']??0)]);
        $contact=(int)$s->fetchColumn();
        if((int)($offer['tenant_id']??0)!==$tenant)throw new DomainException('Kundenlink gehört nicht zum Angebotsmandanten.');
        return max(0,$contact);
    }

    /** Without the portal variable the link is appended to the submitted text in its own format (decision 25.11.2026). */
    private static function withLinkVariable(string $body): string
    {
        if(preg_match('/\{\{?offer[._](?:portal_url|url)\}\}?/',\App\Services\MailEditorService::html($body))===1)return $body;
        $label='Angebot sicher öffnen:';
        if(function_exists('editorjs_is_json')&&editorjs_is_json($body)){
            $data=json_decode($body,true,512,JSON_THROW_ON_ERROR);
            $data['blocks'][]=['type'=>'paragraph','data'=>['text'=>$label.'<br>'.TenantOfferMailMode::PLACEHOLDER]];
            return json_encode($data,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
        }
        if($body!==strip_tags($body))return rtrim($body).'<p>'.$label.'<br>'.TenantOfferMailMode::PLACEHOLDER.'</p>';
        return rtrim($body)."\n\n".$label."\n".TenantOfferMailMode::PLACEHOLDER;
    }

    private function deliver(int $actor,int $tenant,int $offer,string $expected,string $request,array $input,bool $compose,string $mode='pdf'): string
    {
        $action=TenantOfferMailMode::action($mode);
        if($mode==='link'&&!$compose)throw new \LogicException('Link mail requires the composed form.');
        $this->followUpStatus='none';
        $this->userCopyStatus='none';
        if(!preg_match('/^[a-f0-9]{32}$/D',$request))throw new \InvalidArgumentException('Ungültiger Versandauftrag.');
        foreach(['to','subject','body'] as $key)if(!is_string($input[$key]??null))throw new \InvalidArgumentException('Ungültige Versanddaten.');
        $to=trim($input['to']);$subject=trim($input['subject']);$body=trim($input['body']);
        foreach([$subject,$body] as $text)if(!mb_check_encoding($text,'UTF-8')||preg_match('/[\x00-\x08\x0b\x0c\x0e-\x1f\x7f]/u',$text))throw new \InvalidArgumentException('Ungültiger Nachrichtentext.');
        if(!filter_var($to,FILTER_VALIDATE_EMAIL)||strlen($to)>254||preg_match('/[\r\n]/',$subject)||$subject===''||mb_strlen($subject)>255||mb_strlen($body)>100000)throw new \InvalidArgumentException('Empfänger, Betreff oder Nachricht ungültig.');
        if(!$this->transport&&Env::get('APP_ENV')==='local')throw new DomainException('Externer Versand ist in der lokalen Testinstallation gesperrt.');
        $envelope=TenantOfferMailEnvelope::fromInput($input);
        $mailbox=TenantOfferPersonalSender::mailboxId($input);
        $payload=TenantOfferPersonalSender::payload(TenantOfferMailEnvelope::payload([$actor,$offer,$expected,$to,$subject,$body],$envelope),$mailbox);$notifications=$this->notifications??new TenantOfferSentNotification($this->pdo);$leads=$this->leads??new TenantOfferSentLead($this->pdo);
        if($compose)$payload=hash('sha256',($mode==='link'?'composed-link-v1:':'composed-html-v1:').$payload);
        $sender=null;
        if($mailbox!==null||$compose){
            if($this->pdo->inTransaction())throw new \LogicException('Delivery owns transaction.');
            $current=(new TenantOfferAccess($this->pdo))->offer($actor,$tenant,$offer,$action);
            // A recorded request must not refresh OAuth or resend, even after mailbox revocation.
            $s=$this->pdo->prepare('SELECT payload_hash,status FROM tenant_offer_deliveries WHERE tenant_id=? AND request_key=?');$s->execute([$tenant,$request]);$prior=$s->fetch(PDO::FETCH_ASSOC);
            if($prior){if(!hash_equals($prior['payload_hash'],$payload))throw new PermissionConflict('Versandauftrag wurde mit anderen Daten verwendet.');return $prior['status'];}
            if($mode==='link')self::linkRecipient($this->pdo,$tenant,$current,$to);
            if($mailbox!==null)$sender=(new TenantOfferPersonalSender($this->pdo))->token($actor,$tenant,$mailbox);
        }
        $customerPackage=$this->packages??new TenantOfferCustomerPackage($this->pdo,$this->root);
        $preparedPdf=$customerPackage->prepare($actor,$tenant,$offer,$action);
        $mail=$compose?(new TenantOfferMailHtml($this->pdo))->submitted($actor,$tenant,$offer,$mode,$mode==='link'?['body'=>self::withLinkVariable($input['body'])]+$input:$input):null;
        $publicLink=$mode==='link'?new TenantOfferPublicLink($this->pdo,$this->root):null;$linkId=null;
        if($this->pdo->inTransaction())throw new \LogicException('Delivery owns transaction.');
        $this->pdo->exec('SET TRANSACTION ISOLATION LEVEL SERIALIZABLE');$this->pdo->beginTransaction();
        try {
            $access=new TenantOfferAccess($this->pdo);$row=$access->offer($actor,$tenant,$offer,$action,true);$access->customer($tenant,(int)$row['customer_id']);
            $s=$this->pdo->prepare('SELECT payload_hash,status FROM tenant_offer_deliveries WHERE tenant_id=? AND request_key=? FOR UPDATE');$s->execute([$tenant,$request]);$existing=$s->fetch(PDO::FETCH_ASSOC);
            if($existing){if(!hash_equals($existing['payload_hash'],$payload))throw new PermissionConflict('Versandauftrag wurde mit anderen Daten verwendet.');$this->pdo->commit();return $existing['status'];}
            $s=$this->pdo->prepare("SELECT id FROM tenant_offer_deliveries WHERE tenant_id=? AND offer_id=? AND status IN ('sending','uncertain') LIMIT 1 FOR UPDATE");$s->execute([$tenant,$offer]);
            if($s->fetchColumn())throw new PermissionConflict('Für diesen Angebotsstand liegt bereits ein Versandversuch vor. Vor erneutem Versand Ergebnis prüfen.');
            $snapshot=(new TenantOfferContentSnapshot($this->pdo))->capture($tenant,$offer);
            if(!hash_equals($expected,hash('sha256',json_encode($snapshot,JSON_THROW_ON_ERROR))))throw new PermissionConflict('Angebotsstand geändert. Versand neu öffnen.');
            if($compose&&!hash_equals($expected,$mail['content_hash']))throw new PermissionConflict('Angebotsstand während der Mailvorbereitung geändert.');
            $binding=$customerPackage->bind($actor,$tenant,$offer,$action,$row,$snapshot,$preparedPdf);
            if($compose)TenantOfferDeliveredState::remember($this->pdo,$actor,$tenant,$offer);
            $pdf=$binding['binary'];
            if($publicLink){
                $contact=self::linkRecipient($this->pdo,$tenant,$row,$to,true);
                $created=$publicLink->createWithin($actor,$tenant,$offer,$row,$binding,$contact,TenantOfferMailMode::LINK_VALID_DAYS,$request,$payload,$to);
                $linkId=$created['id'];$linkUrl=$publicLink->url($tenant,$created['id'],$created['token']);
                if(!str_contains($mail['body'],TenantOfferMailMode::MARKER))throw new \LogicException('Link mail without link position.');
                $mail['body']=str_replace(TenantOfferMailMode::MARKER,$linkUrl,$mail['body']);
                $message=new MailMessage($to,$subject,$mail['body'],'','',$envelope['reply_to'],$envelope['cc'],$envelope['bcc'],html:$mail['html'],attachments:[],format:'text');
            }else
            $message=new MailMessage($to,$subject,$mail['body']??$body,'','',$envelope['reply_to'],$envelope['cc'],$envelope['bcc'],html:$mail['html']??false,attachments:[['name'=>\App\Services\OfferPdfAttachmentService::filename($row),'mime'=>'application/pdf','content'=>$pdf]],format:'pdf');
            if($sender!==null)$prepared=(new TenantOfferPersonalSender($this->pdo))->prepare($actor,$tenant,$message,$sender);
            else try{$prepared=TenantMailDelivery::prepare($this->pdo,$tenant,$message,$envelope['reply_to']!=='');}catch(\RuntimeException $error){throw new DomainException('Mailversand dieses Mandanten ist nicht verfügbar. Bitte die mandanteneigenen Maileinstellungen prüfen.',0,$error);}
            $dispatchProfile=$compose?TenantOfferDispatchGuard::profileFingerprint($this->pdo,$tenant,$sender!==null):null;
            $s=$this->pdo->prepare("INSERT INTO tenant_offer_deliveries(tenant_id,offer_id,actor_id,request_key,payload_hash,document_id,status,recipient,subject) VALUES(?,?,?,?,?,?,'sending',?,?)");
            $s->execute([$tenant,$offer,$actor,$request,$payload,$binding['document_id'],$to,$subject]);
            $delivery=(int)$this->pdo->lastInsertId();if($delivery<1)throw new \RuntimeException('Versandnachweis konnte nicht verifiziert werden.');
            if($sender!==null)\App\Services\M365SenderService::saveLast($this->pdo,$actor,$mailbox);
            if($sender!==null||$compose){
                $this->pdo->prepare('INSERT INTO tenant_offer_workflow_audit(tenant_id,offer_id,actor_id,action_code,request_key,before_values,after_values) VALUES(?,?,?,?,?,NULL,?)')
                    ->execute([$tenant,$offer,$actor,'pdf.send.prepared',substr(hash('sha256','pdf.send.prepared:'.$request),0,32),json_encode(['request_key'=>$request,'delivery_id'=>$delivery,'sender'=>$prepared['sender_evidence']??null,...($mode==='link'?['mail_mode'=>'link','link_id'=>$linkId]:[]),...($compose?['message_sha256'=>TenantOfferDispatchGuard::messageHash($prepared['message']),'sales_notice_mode'=>'contacts_v1','completion_mode'=>'isolated_v1','lead_event_mode'=>'existing_v1','lead_event_context'=>['customer_id'=>(int)$row['customer_id'],'customer_contact_id'=>$row['customer_contact_id']??null,'offer_number'=>$row['offer_number']??null],'message_metadata'=>['from_email'=>$prepared['message']->fromEmail,'reply_to'=>$prepared['message']->replyTo]]:[])],JSON_THROW_ON_ERROR)]);
            }
            $this->pdo->commit();$customerPackage->committed();$publicLink?->committed();
        }catch(\Throwable $error){if($this->pdo->inTransaction())$this->pdo->rollBack();$publicLink?->rollback();$customerPackage->rollback();throw $error;}
        $prepared['mail_mode']=$mode;
        $archive=new TenantOfferArchiveWriter($this->pdo,$this->root);
        $salesStaged=false;
        if($compose){
            try{(new TenantOfferSalesNoticeQueue($this->pdo))->stage($actor,$tenant,$offer,$delivery,$expected,$prepared,$dispatchProfile);$salesStaged=true;}
            catch(\Throwable $error){
                error_log('Offer sales notice preparation failed: '.$tenant.'/'.$offer.' '.get_class($error));
                try{$this->pdo->prepare('INSERT INTO tenant_offer_workflow_audit(tenant_id,offer_id,actor_id,action_code,request_key,before_values,after_values) VALUES(?,?,?,?,?,NULL,?)')
                    ->execute([$tenant,$offer,$actor,'pdf.send.sales.prepare_failed',substr(hash('sha256','pdf.send.sales.prepare_failed:'.$request),0,32),json_encode(['delivery_id'=>$delivery,'error_class'=>get_class($error)],JSON_THROW_ON_ERROR)]);}
                catch(\Throwable $auditError){error_log('Offer sales notice preparation audit failed: '.$delivery.' '.get_class($auditError));}
            }
        }
        $transportStarted=false;$transportConfirmed=false;
        try {
            $transport=$this->transport??($sender===null?TenantMailDelivery::transport($prepared):new \App\Services\GraphMailTransport($prepared['graph_sender']));
            if($compose)(new TenantOfferDispatchGuard($this->pdo))->check($actor,$tenant,$offer,$expected,$request,$payload,(int)$binding['document_id'],$prepared,$dispatchProfile,$sender,$mode,hash('sha256',$pdf));
            $transportStarted=true;
            if(!$transport->send($prepared['message']))throw new \RuntimeException('Transport hat die Nachricht nicht bestätigt.');
            $transportConfirmed=true;
            if($compose){
                $completion=new TenantOfferDeliveryCompletion($this->pdo,$this->root,$leads,$this->leadFollowUp);
                $completion->confirm($actor,$tenant,$offer,$delivery,$request);
                $completion->complete($actor,$tenant,$offer,$delivery,$pdf);
            }else{
            $this->pdo->beginTransaction();
            $s=$this->pdo->prepare('SELECT id FROM tenant_offer_deliveries WHERE tenant_id=? AND request_key=? FOR UPDATE');$s->execute([$tenant,$request]);
            $delivery=(int)$s->fetchColumn();if($delivery<1)throw new \RuntimeException('Versandnachweis ist nach dem Transport nicht verfügbar.');
            $this->pdo->prepare("UPDATE offers SET status=IF(status='accepted','accepted','sent'),sent_at=NOW(),updated_at=NOW(),updated_by=? WHERE tenant_id=? AND id=?")->execute([$actor,$tenant,$offer]);
            $document=$archive->append($actor,$tenant,$offer,'sent',$pdf);
            $this->pdo->prepare("UPDATE tenant_offer_deliveries SET status='sent',completed_at=NOW(),document_id=? WHERE tenant_id=? AND request_key=?")->execute([$document,$tenant,$request]);
            $lead=$leads->record($actor,$tenant,$offer,$delivery);$notifications->plan($actor,$tenant,$offer,$delivery);
            $this->pdo->prepare('INSERT INTO tenant_offer_workflow_audit(tenant_id,offer_id,actor_id,action_code,request_key,before_values,after_values) VALUES(?,?,?,?,?,NULL,?)')
                ->execute([$tenant,$offer,$actor,'pdf.send',$request,json_encode(['recipient'=>$to,'document_id'=>$document,'sha256'=>hash('sha256',$pdf),'lead_id'=>$lead],JSON_THROW_ON_ERROR)]);
            $this->pdo->commit();$archive->committed();
            }
        }catch(\Throwable $error){
            if($this->pdo->inTransaction())$this->pdo->rollBack();$archive->rollback();
            if($compose&&$transportConfirmed){
                error_log('Confirmed offer transport could not be recorded: '.$tenant.'/'.$offer.'/'.$delivery.' '.get_class($error));
                throw new TenantOfferConfirmationStorageFailed('Die E-Mail wurde übergeben; der Versandnachweis konnte nicht vollständig gespeichert werden.',0,$error);
            }
            if($compose&&!$transportStarted){
                $this->pdo->prepare("UPDATE tenant_offer_deliveries SET status='failed',completed_at=NOW() WHERE tenant_id=? AND request_key=? AND status='sending'")->execute([$tenant,$request]);
                error_log('Tenant offer delivery blocked before transport: '.$tenant.'/'.$offer.' '.get_class($error));
                return 'failed';
            }
            $this->pdo->prepare("UPDATE tenant_offer_deliveries SET status='uncertain' WHERE tenant_id=? AND request_key=? AND status='sending'")->execute([$tenant,$request]);
            error_log('Tenant offer delivery needs reconciliation: '.$tenant.'/'.$offer.' '.get_class($error));
            return 'uncertain';
        }
        try{$this->userCopyStatus=(new TenantOfferUserCopy($this->pdo))->send($actor,$tenant,$offer,$delivery,$prepared,$this->transport);}
        catch(\Throwable $error){$this->userCopyStatus='failed';error_log('Tenant offer user copy failed: '.$tenant.'/'.$offer.' '.get_class($error));}
        try{$this->followUpStatus=$compose?($salesStaged?(new TenantOfferSalesNoticeDispatch($this->pdo,$this->transport))->dispatchDelivery($tenant,$offer,$delivery,$prepared):'failed'):$notifications->dispatchDelivery($tenant,$offer,$delivery);}catch(\Throwable $error){$this->followUpStatus='failed';error_log('Tenant offer sent notification dispatch failed: '.$tenant.'/'.$offer.' '.get_class($error));}
        return 'sent';
    }

    public function reconcile(int $actor,int $tenant,int $offer,int $delivery,string $resolution,string $reason,string $request): string
    {
        $reason=trim($reason);
        if($delivery<1||!in_array($resolution,['confirmed_sent','confirmed_failed'],true)||!preg_match('/^[a-f0-9]{32}$/D',$request)||$reason===''||!mb_check_encoding($reason,'UTF-8')||mb_strlen($reason)>1000||preg_match('/[\x00-\x08\x0b\x0c\x0e-\x1f\x7f]/u',$reason))throw new \InvalidArgumentException('Klärung und Begründung prüfen (maximal 1.000 Zeichen).');
        $payload=hash('sha256',json_encode([$offer,$delivery,$resolution,$reason],JSON_THROW_ON_ERROR));$archive=null;$notifications=$this->notifications??new TenantOfferSentNotification($this->pdo);$leads=$this->leads??new TenantOfferSentLead($this->pdo);$dispatch=false;
        if($this->pdo->inTransaction())throw new \LogicException('Reconciliation owns transaction.');
        $this->pdo->exec('SET TRANSACTION ISOLATION LEVEL SERIALIZABLE');$this->pdo->beginTransaction();
        try{
            $action=TenantOfferMailMode::action(TenantOfferMailMode::forDelivery($this->pdo,$tenant,$offer,$delivery));
            if(!$this->allowedToReconcile($actor,$tenant,$offer,$action))throw new DomainException('Kein Recht, einen Angebotsversand zu klären.');
            $offerRow=(new TenantOfferAccess($this->pdo))->offer($actor,$tenant,$offer,$action,true);
            $s=$this->pdo->prepare('SELECT * FROM tenant_offer_deliveries WHERE id=? AND tenant_id=? AND offer_id=? FOR UPDATE');$s->execute([$delivery,$tenant,$offer]);$row=$s->fetch(PDO::FETCH_ASSOC);
            if(!$row)throw new DomainException('Versandversuch nicht verfügbar.');
            if((string)($row['reconciliation_request_key']??'')===$request){
                if(!is_string($row['reconciliation_payload_hash']??null)||!hash_equals($row['reconciliation_payload_hash'],$payload))throw new PermissionConflict('Klärungsformular bereits anders verwendet.');
                $this->pdo->commit();return (string)$row['status'];
            }
            if(!self::reconcilable($row))throw new DomainException('Dieser Versandversuch ist nicht oder noch nicht klärbar.');
            $proofQuery=$this->pdo->prepare("SELECT after_values FROM tenant_offer_workflow_audit WHERE tenant_id=? AND offer_id=? AND action_code='pdf.send.prepared' AND request_key=?");
            $proofQuery->execute([$tenant,$offer,substr(hash('sha256','pdf.send.prepared:'.$row['request_key']),0,32)]);
            $preparedProof=json_decode((string)($proofQuery->fetchColumn()?:'{}'),true,512,JSON_THROW_ON_ERROR);
            $contactNotices=($preparedProof['sales_notice_mode']??'')==='contacts_v1';
            $status=$resolution==='confirmed_sent'?'sent':'failed';$document=(int)$row['document_id'];$sha256=null;
            if($resolution==='confirmed_sent'){
                if(!\App\Services\OfferApprovalService::customerSendAllowed($offerRow,$this->pdo,$actor))throw new PermissionConflict('Der freigegebene Angebotsstand ist nicht mehr aktiv.');
                $pdf=(new TenantOfferArchive($this->pdo,$this->root))->forWorkflow($actor,$tenant,$offer,$document,$action);$sha256=hash('sha256',$pdf);
                if(!$contactNotices){
                $archive=new TenantOfferArchiveWriter($this->pdo,$this->root);$document=$archive->append($actor,$tenant,$offer,'sent',$pdf);
                $s=$this->pdo->prepare("UPDATE offers SET status=IF(status='accepted','accepted','sent'),sent_at=COALESCE(sent_at,NOW()),updated_at=NOW(),updated_by=? WHERE tenant_id=? AND id=? AND approval_status NOT IN ('requested','rejected') AND status IN ('draft','prepared','created','calculation','review','ready','change_requested','approved','sent','accepted')");
                $s->execute([$actor,$tenant,$offer]);if($s->rowCount()!==1)throw new PermissionConflict('Der Angebotsstand wurde inzwischen geändert.');
                }
            }
            $s=$this->pdo->prepare('UPDATE tenant_offer_deliveries SET status=?,document_id=?,reconciled_by=?,reconciliation=?,reconciliation_reason=?,reconciliation_request_key=?,reconciliation_payload_hash=?,reconciled_at=NOW(6),completed_at=NOW(6) WHERE id=?');
            $s->execute([$status,$document,$actor,$resolution,$reason,$request,$payload,$delivery]);
            $lead=null;
            if($resolution==='confirmed_sent'){if(!$contactNotices){$lead=$leads->record((int)$row['actor_id'],$tenant,$offer,$delivery);$notifications->plan((int)$row['actor_id'],$tenant,$offer,$delivery);}$dispatch=true;}
            $this->pdo->prepare('INSERT INTO tenant_offer_workflow_audit(tenant_id,offer_id,actor_id,action_code,request_key,before_values,after_values) VALUES(?,?,?,?,?,?,?)')
                ->execute([$tenant,$offer,$actor,'pdf.send.reconcile',$request,json_encode(['delivery_id'=>$delivery,'status'=>$row['status']],JSON_THROW_ON_ERROR),json_encode(['delivery_id'=>$delivery,'resolution'=>$resolution,'status'=>$status,'document_id'=>$document,'sha256'=>$sha256,'lead_id'=>$lead],JSON_THROW_ON_ERROR)]);
            $this->pdo->commit();if($archive)$archive->committed();
        }catch(\Throwable $error){if($this->pdo->inTransaction())$this->pdo->rollBack();if($archive)$archive->rollback();throw $error;}
        if($dispatch&&$contactNotices)(new TenantOfferDeliveryCompletion($this->pdo,$this->root,$leads,$this->leadFollowUp))->complete($actor,$tenant,$offer,$delivery,$pdf);
        if($dispatch)try{$this->followUpStatus=$contactNotices?(new TenantOfferSalesNoticeDispatch($this->pdo,$this->transport))->dispatchDelivery($tenant,$offer,$delivery):$notifications->dispatchDelivery($tenant,$offer,$delivery);}catch(\Throwable $error){$this->followUpStatus='failed';error_log('Tenant offer sent notification dispatch failed after reconciliation: '.$tenant.'/'.$offer.' '.get_class($error));}
        return $status;
    }
}
