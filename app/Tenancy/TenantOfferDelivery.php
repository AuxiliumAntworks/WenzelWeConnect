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

    public function __construct(private readonly PDO $pdo,private readonly string $root,private readonly ?MailTransport $transport=null,private readonly ?TenantOfferSentNotification $notifications=null,private readonly ?TenantOfferSentLead $leads=null) {}

    public function followUpStatus(): string {return $this->followUpStatus;}

    public function allowedToReconcile(int $actor,int $tenant,int $offer): bool
    {
        $filter=TenantScopeReadFilter::forUser($actor,$tenant,'offers.delivery.reconcile','offer_delivery_',3);
        $s=$this->pdo->prepare('SELECT '.$filter['where']);$s->execute($filter['params']);
        if(!$s->fetchColumn())return false;
        try{(new TenantOfferAccess($this->pdo))->offer($actor,$tenant,$offer,'pdf.send');return true;}
        catch(DomainException){return false;}
    }

    public function history(int $actor,int $tenant,int $offer): array
    {
        (new TenantOfferAccess($this->pdo))->offer($actor,$tenant,$offer,'pdf.send');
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
        if(!preg_match('/^[a-f0-9]{32}$/D',$request))throw new \InvalidArgumentException('Ungültiger Versandauftrag.');
        foreach(['to','subject','body'] as $key)if(!is_string($input[$key]??null))throw new \InvalidArgumentException('Ungültige Versanddaten.');
        $to=trim($input['to']);$subject=trim($input['subject']);$body=trim($input['body']);
        foreach([$subject,$body] as $text)if(!mb_check_encoding($text,'UTF-8')||preg_match('/[\x00-\x08\x0b\x0c\x0e-\x1f\x7f]/u',$text))throw new \InvalidArgumentException('Ungültiger Nachrichtentext.');
        if(!filter_var($to,FILTER_VALIDATE_EMAIL)||strlen($to)>254||preg_match('/[\r\n]/',$subject)||$subject===''||mb_strlen($subject)>255||mb_strlen($body)>100000)throw new \InvalidArgumentException('Empfänger, Betreff oder Nachricht ungültig.');
        if(!$this->transport&&Env::get('APP_ENV')==='local')throw new DomainException('Externer Versand ist in der lokalen Testinstallation gesperrt.');
        $payload=hash('sha256',json_encode([$actor,$offer,$expected,$to,$subject,$body],JSON_THROW_ON_ERROR));$notifications=$this->notifications??new TenantOfferSentNotification($this->pdo);$leads=$this->leads??new TenantOfferSentLead($this->pdo);
        if($this->pdo->inTransaction())throw new \LogicException('Delivery owns transaction.');
        $this->pdo->exec('SET TRANSACTION ISOLATION LEVEL SERIALIZABLE');$this->pdo->beginTransaction();
        try {
            $access=new TenantOfferAccess($this->pdo);$row=$access->offer($actor,$tenant,$offer,'pdf.send',true);$access->customer($tenant,(int)$row['customer_id']);
            $s=$this->pdo->prepare('SELECT payload_hash,status FROM tenant_offer_deliveries WHERE tenant_id=? AND request_key=? FOR UPDATE');$s->execute([$tenant,$request]);$existing=$s->fetch(PDO::FETCH_ASSOC);
            if($existing){if(!hash_equals($existing['payload_hash'],$payload))throw new PermissionConflict('Versandauftrag wurde mit anderen Daten verwendet.');$this->pdo->commit();return $existing['status'];}
            $s=$this->pdo->prepare("SELECT id FROM tenant_offer_deliveries WHERE tenant_id=? AND offer_id=? AND status IN ('sending','uncertain') LIMIT 1 FOR UPDATE");$s->execute([$tenant,$offer]);
            if($s->fetchColumn())throw new PermissionConflict('Für diesen Angebotsstand liegt bereits ein Versandversuch vor. Vor erneutem Versand Ergebnis prüfen.');
            if(($row['approval_status']??'')!=='approved'||!in_array($row['status'],['approved','sent'],true))throw new DomainException('Versand benötigt einen unveränderten freigegebenen Angebotsstand.');
            $snapshot=(new TenantOfferContentSnapshot($this->pdo))->capture($tenant,$offer);
            if(!hash_equals($expected,hash('sha256',json_encode($snapshot,JSON_THROW_ON_ERROR))))throw new PermissionConflict('Angebotsstand geändert. Versand neu öffnen.');
            $s=$this->pdo->prepare('SELECT * FROM tenant_offer_approval_documents WHERE tenant_id=? AND offer_id=? FOR UPDATE');$s->execute([$tenant,$offer]);$binding=$s->fetch(PDO::FETCH_ASSOC);
            if(!$binding||!hash_equals($binding['business_hash'],TenantOfferApprovalWorkflow::businessHash($snapshot)))throw new PermissionConflict('Kein unveränderter freigegebener PDF-Stand vorhanden.');
            $pdf=(new TenantOfferArchive($this->pdo,$this->root))->forWorkflow($actor,$tenant,$offer,(int)$binding['document_id'],'pdf.send');
            $message=new MailMessage($to,$subject,$body,'','','',attachments:[['name'=>'angebot-'.$offer.'.pdf','mime'=>'application/pdf','content'=>$pdf]],format:'pdf');
            try{$prepared=TenantMailDelivery::prepare($this->pdo,$tenant,$message);}catch(\RuntimeException $error){throw new DomainException('Mailversand dieses Mandanten ist nicht verfügbar. Bitte die mandanteneigenen Maileinstellungen prüfen.',0,$error);}
            $s=$this->pdo->prepare("INSERT INTO tenant_offer_deliveries(tenant_id,offer_id,actor_id,request_key,payload_hash,document_id,status,recipient,subject) VALUES(?,?,?,?,?,?,'sending',?,?)");
            $s->execute([$tenant,$offer,$actor,$request,$payload,$binding['document_id'],$to,$subject]);
            $delivery=(int)$this->pdo->lastInsertId();if($delivery<1)throw new \RuntimeException('Versandnachweis konnte nicht verifiziert werden.');
            $this->pdo->commit();
        }catch(\Throwable $error){if($this->pdo->inTransaction())$this->pdo->rollBack();throw $error;}
        $archive=new TenantOfferArchiveWriter($this->pdo,$this->root);
        try {
            $transport=$this->transport??($prepared['transport']==='smtp'?new SmtpMailTransport(settings:$prepared['smtp']):new PhpMailTransport());
            if(!$transport->send($prepared['message']))throw new \RuntimeException('Transport hat die Nachricht nicht bestätigt.');
            $this->pdo->beginTransaction();
            $s=$this->pdo->prepare('SELECT id FROM tenant_offer_deliveries WHERE tenant_id=? AND request_key=? FOR UPDATE');$s->execute([$tenant,$request]);
            $delivery=(int)$s->fetchColumn();if($delivery<1)throw new \RuntimeException('Versandnachweis ist nach dem Transport nicht verfügbar.');
            $this->pdo->prepare("UPDATE offers SET status='sent',sent_at=NOW(),updated_at=NOW(),updated_by=? WHERE tenant_id=? AND id=?")->execute([$actor,$tenant,$offer]);
            $document=$archive->append($actor,$tenant,$offer,'sent',$pdf);
            $this->pdo->prepare("UPDATE tenant_offer_deliveries SET status='sent',completed_at=NOW(),document_id=? WHERE tenant_id=? AND request_key=?")->execute([$document,$tenant,$request]);
            $lead=$leads->record($actor,$tenant,$offer,$delivery);$notifications->plan($actor,$tenant,$offer,$delivery);
            $this->pdo->prepare('INSERT INTO tenant_offer_workflow_audit(tenant_id,offer_id,actor_id,action_code,request_key,before_values,after_values) VALUES(?,?,?,?,?,NULL,?)')
                ->execute([$tenant,$offer,$actor,'pdf.send',$request,json_encode(['recipient'=>$to,'document_id'=>$document,'sha256'=>hash('sha256',$pdf),'lead_id'=>$lead],JSON_THROW_ON_ERROR)]);
            $this->pdo->commit();$archive->committed();
        }catch(\Throwable $error){
            if($this->pdo->inTransaction())$this->pdo->rollBack();$archive->rollback();
            $this->pdo->prepare("UPDATE tenant_offer_deliveries SET status='uncertain' WHERE tenant_id=? AND request_key=? AND status='sending'")->execute([$tenant,$request]);
            error_log('Tenant offer delivery needs reconciliation: '.$tenant.'/'.$offer.' '.get_class($error));
            return 'uncertain';
        }
        try{$this->followUpStatus=$notifications->dispatchDelivery($tenant,$offer,$delivery);}catch(\Throwable $error){$this->followUpStatus='failed';error_log('Tenant offer sent notification dispatch failed: '.$tenant.'/'.$offer.' '.get_class($error));}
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
            if(!$this->allowedToReconcile($actor,$tenant,$offer))throw new DomainException('Kein Recht, einen Angebotsversand zu klären.');
            $offerRow=(new TenantOfferAccess($this->pdo))->offer($actor,$tenant,$offer,'pdf.send',true);
            $s=$this->pdo->prepare('SELECT * FROM tenant_offer_deliveries WHERE id=? AND tenant_id=? AND offer_id=? FOR UPDATE');$s->execute([$delivery,$tenant,$offer]);$row=$s->fetch(PDO::FETCH_ASSOC);
            if(!$row)throw new DomainException('Versandversuch nicht verfügbar.');
            if((string)($row['reconciliation_request_key']??'')===$request){
                if(!is_string($row['reconciliation_payload_hash']??null)||!hash_equals($row['reconciliation_payload_hash'],$payload))throw new PermissionConflict('Klärungsformular bereits anders verwendet.');
                $this->pdo->commit();return (string)$row['status'];
            }
            if(!self::reconcilable($row))throw new DomainException('Dieser Versandversuch ist nicht oder noch nicht klärbar.');
            $status=$resolution==='confirmed_sent'?'sent':'failed';$document=(int)$row['document_id'];$sha256=null;
            if($resolution==='confirmed_sent'){
                if(($offerRow['approval_status']??'')!=='approved'||!in_array($offerRow['status'],['approved','sent'],true))throw new PermissionConflict('Der freigegebene Angebotsstand ist nicht mehr aktiv.');
                $pdf=(new TenantOfferArchive($this->pdo,$this->root))->forWorkflow($actor,$tenant,$offer,$document,'pdf.send');$sha256=hash('sha256',$pdf);
                $archive=new TenantOfferArchiveWriter($this->pdo,$this->root);$document=$archive->append($actor,$tenant,$offer,'sent',$pdf);
                $s=$this->pdo->prepare("UPDATE offers SET status='sent',sent_at=COALESCE(sent_at,NOW()),updated_at=NOW(),updated_by=? WHERE tenant_id=? AND id=? AND approval_status='approved' AND status IN ('approved','sent')");
                $s->execute([$actor,$tenant,$offer]);if($s->rowCount()!==1)throw new PermissionConflict('Der Angebotsstand wurde inzwischen geändert.');
            }
            $s=$this->pdo->prepare('UPDATE tenant_offer_deliveries SET status=?,document_id=?,reconciled_by=?,reconciliation=?,reconciliation_reason=?,reconciliation_request_key=?,reconciliation_payload_hash=?,reconciled_at=NOW(6),completed_at=NOW(6) WHERE id=?');
            $s->execute([$status,$document,$actor,$resolution,$reason,$request,$payload,$delivery]);
            $lead=null;
            if($resolution==='confirmed_sent'){$lead=$leads->record((int)$row['actor_id'],$tenant,$offer,$delivery);$notifications->plan((int)$row['actor_id'],$tenant,$offer,$delivery);$dispatch=true;}
            $this->pdo->prepare('INSERT INTO tenant_offer_workflow_audit(tenant_id,offer_id,actor_id,action_code,request_key,before_values,after_values) VALUES(?,?,?,?,?,?,?)')
                ->execute([$tenant,$offer,$actor,'pdf.send.reconcile',$request,json_encode(['delivery_id'=>$delivery,'status'=>$row['status']],JSON_THROW_ON_ERROR),json_encode(['delivery_id'=>$delivery,'resolution'=>$resolution,'status'=>$status,'document_id'=>$document,'sha256'=>$sha256,'lead_id'=>$lead],JSON_THROW_ON_ERROR)]);
            $this->pdo->commit();if($archive)$archive->committed();
        }catch(\Throwable $error){if($this->pdo->inTransaction())$this->pdo->rollBack();if($archive)$archive->rollback();throw $error;}
        if($dispatch)try{$this->followUpStatus=$notifications->dispatchDelivery($tenant,$offer,$delivery);}catch(\Throwable $error){$this->followUpStatus='failed';error_log('Tenant offer sent notification dispatch failed after reconciliation: '.$tenant.'/'.$offer.' '.get_class($error));}
        return $status;
    }
}
