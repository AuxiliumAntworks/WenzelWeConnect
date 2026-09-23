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
    public function __construct(private readonly PDO $pdo,private readonly string $root,private readonly ?MailTransport $transport=null) {}

    public function send(int $actor,int $tenant,int $offer,string $expected,string $request,array $input): string
    {
        if(!preg_match('/^[a-f0-9]{32}$/D',$request))throw new \InvalidArgumentException('Ungültiger Versandauftrag.');
        foreach(['to','subject','body'] as $key)if(!is_string($input[$key]??null))throw new \InvalidArgumentException('Ungültige Versanddaten.');
        $to=trim($input['to']);$subject=trim($input['subject']);$body=trim($input['body']);
        foreach([$subject,$body] as $text)if(!mb_check_encoding($text,'UTF-8')||preg_match('/[\x00-\x08\x0b\x0c\x0e-\x1f\x7f]/u',$text))throw new \InvalidArgumentException('Ungültiger Nachrichtentext.');
        if(!filter_var($to,FILTER_VALIDATE_EMAIL)||strlen($to)>254||preg_match('/[\r\n]/',$subject)||$subject===''||mb_strlen($subject)>255||mb_strlen($body)>100000)throw new \InvalidArgumentException('Empfänger, Betreff oder Nachricht ungültig.');
        if(!$this->transport&&Env::get('APP_ENV')==='local')throw new DomainException('Externer Versand ist in der lokalen Testinstallation gesperrt.');
        $payload=hash('sha256',json_encode([$actor,$offer,$expected,$to,$subject,$body],JSON_THROW_ON_ERROR));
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
            $this->pdo->commit();
        }catch(\Throwable $error){if($this->pdo->inTransaction())$this->pdo->rollBack();throw $error;}
        $archive=new TenantOfferArchiveWriter($this->pdo,$this->root);
        try {
            $transport=$this->transport??($prepared['transport']==='smtp'?new SmtpMailTransport(settings:$prepared['smtp']):new PhpMailTransport());
            if(!$transport->send($prepared['message']))throw new \RuntimeException('Transport hat die Nachricht nicht bestätigt.');
            $this->pdo->beginTransaction();
            $s=$this->pdo->prepare('SELECT id FROM tenant_offer_deliveries WHERE tenant_id=? AND request_key=? FOR UPDATE');$s->execute([$tenant,$request]);
            $this->pdo->prepare("UPDATE offers SET status='sent',sent_at=NOW(),updated_at=NOW(),updated_by=? WHERE tenant_id=? AND id=?")->execute([$actor,$tenant,$offer]);
            $document=$archive->append($actor,$tenant,$offer,'sent',$pdf);
            $this->pdo->prepare("UPDATE tenant_offer_deliveries SET status='sent',completed_at=NOW(),document_id=? WHERE tenant_id=? AND request_key=?")->execute([$document,$tenant,$request]);
            $this->pdo->prepare('INSERT INTO tenant_offer_workflow_audit(tenant_id,offer_id,actor_id,action_code,request_key,before_values,after_values) VALUES(?,?,?,?,?,NULL,?)')
                ->execute([$tenant,$offer,$actor,'pdf.send',$request,json_encode(['recipient'=>$to,'document_id'=>$document,'sha256'=>hash('sha256',$pdf)],JSON_THROW_ON_ERROR)]);
            $this->pdo->commit();$archive->committed();return 'sent';
        }catch(\Throwable $error){
            if($this->pdo->inTransaction())$this->pdo->rollBack();$archive->rollback();
            $this->pdo->prepare("UPDATE tenant_offer_deliveries SET status='uncertain' WHERE tenant_id=? AND request_key=? AND status='sending'")->execute([$tenant,$request]);
            error_log('Tenant offer delivery needs reconciliation: '.$tenant.'/'.$offer.' '.get_class($error));
            return 'uncertain';
        }
    }
}
