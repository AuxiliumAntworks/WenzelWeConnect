<?php
declare(strict_types=1);
namespace App\Tenancy;

use App\Core\Env;
use App\Services\{MailMessage,MailTransport,PhpMailTransport,SmtpMailTransport};
use Closure;
use DateTimeImmutable;
use DateTimeZone;
use DomainException;
use InvalidArgumentException;
use PDO;

/** Tenant-bound internal offer PDF delivery with durable ambiguity handling. */
final class TenantOfferInternalDelivery
{
    private Closure $pdf;

    public function __construct(private PDO $pdo,private string $root,private ?MailTransport $transport=null,?Closure $pdf=null)
    {
        $this->pdf=$pdf??fn(int $actor,int $tenant,int $offer):array=>(new TenantOfferPdfOutput($this->pdo,$this->root))->create($actor,$tenant,$offer,'internal.send');
    }

    public function offer(int $actor,int $tenant,int $offer): array
    {
        $row=(new TenantOfferAccess($this->pdo))->offer($actor,$tenant,$offer,'internal.send');
        $s=$this->pdo->prepare('SELECT c.name FROM offers o JOIN customers c ON c.id=o.customer_id WHERE o.id=? AND o.tenant_id=?');$s->execute([$offer,$tenant]);$row['customer_name']=(string)$s->fetchColumn();
        return $row;
    }

    public function recipients(int $actor,int $tenant,int $offer): array
    {
        $this->offer($actor,$tenant,$offer);$s=$this->pdo->prepare("SELECT u.id,u.name,u.email FROM user_tenant_memberships m JOIN users u ON u.id=m.user_id WHERE m.tenant_id=? AND m.status='active' AND u.status='active' ORDER BY u.name,u.id LIMIT 200");$s->execute([$tenant]);$permission=new OfferObjectPermission($this->pdo);$result=[];
        foreach($s->fetchAll(PDO::FETCH_ASSOC) as $row){$email=trim((string)$row['email']);if(!filter_var($email,FILTER_VALIDATE_EMAIL)||!$permission->permits((int)$row['id'],$tenant,$offer,'action.offers.pdf.open'))continue;$result[]=['id'=>(int)$row['id'],'name'=>trim((string)$row['name'])?:$email,'subline'=>$email];}
        return $result;
    }

    public function history(int $actor,int $tenant,int $offer): array
    {
        $this->offer($actor,$tenant,$offer);$s=$this->pdo->prepare('SELECT d.id,d.recipient_user_id,d.status,d.recipient,d.subject,d.document_sha256,d.created_at,d.completed_at,d.reconciliation,d.reconciliation_reason,d.reconciled_at,a.name actor_name,r.name recipient_name,x.name reconciled_by_name FROM tenant_offer_internal_deliveries d LEFT JOIN users a ON a.id=d.actor_id LEFT JOIN users r ON r.id=d.recipient_user_id LEFT JOIN users x ON x.id=d.reconciled_by WHERE d.tenant_id=? AND d.offer_id=? ORDER BY d.id DESC');$s->execute([$tenant,$offer]);return $s->fetchAll(PDO::FETCH_ASSOC);
    }

    public function allowedToReconcile(int $actor,int $tenant,int $offer): bool
    {
        $filter=TenantScopeReadFilter::forUser($actor,$tenant,'offers.delivery.reconcile','offer_internal_delivery_',3);$s=$this->pdo->prepare('SELECT '.$filter['where']);$s->execute($filter['params']);if(!$s->fetchColumn())return false;
        try{$this->offer($actor,$tenant,$offer);return true;}catch(DomainException){return false;}
    }

    public static function reconcilable(array $delivery): bool
    {
        if(($delivery['status']??'')==='uncertain')return true;
        if(($delivery['status']??'')!=='sending'||!is_string($delivery['created_at']??null))return false;
        try{$created=new DateTimeImmutable($delivery['created_at'],new DateTimeZone('UTC'));}catch(\Throwable){return false;}
        return $created<=new DateTimeImmutable('-15 minutes',new DateTimeZone('UTC'));
    }

    public function send(int $actor,int $tenant,int $offer,int $recipient,string $expected,string $request,string $subject,string $body): string
    {
        $subject=trim($subject);$body=trim($body);
        if($recipient<1||!preg_match('/^[a-f0-9]{64}$/D',$expected)||!preg_match('/^[a-f0-9]{32}$/D',$request))throw new InvalidArgumentException('Ungültiger interner Versand.');
        foreach([$subject,$body] as $text)if(!mb_check_encoding($text,'UTF-8')||preg_match('/[\x00-\x08\x0b\x0c\x0e-\x1f\x7f]/u',$text))throw new InvalidArgumentException('Ungültiger Nachrichtentext.');
        if($subject===''||mb_strlen($subject)>255||mb_strlen($body)>100000||preg_match('/[\r\n]/',$subject))throw new InvalidArgumentException('Betreff oder Nachricht ungültig.');
        if(!$this->transport&&Env::get('APP_ENV')==='local')throw new DomainException('Externer Versand ist in der lokalen Testinstallation gesperrt.');
        $payload=hash('sha256',json_encode([$actor,$offer,$recipient,$expected,$subject,$body],JSON_THROW_ON_ERROR));
        $s=$this->pdo->prepare('SELECT payload_hash,status FROM tenant_offer_internal_deliveries WHERE tenant_id=? AND actor_id=? AND request_key=?');$s->execute([$tenant,$actor,$request]);$prior=$s->fetch(PDO::FETCH_ASSOC);if($prior){if(!hash_equals((string)$prior['payload_hash'],$payload))throw new PermissionConflict('Versandformular bereits anders verwendet.');return (string)$prior['status'];}
        $this->offer($actor,$tenant,$offer);$recipientRow=$this->recipient($tenant,$offer,$recipient);$pdf=($this->pdf)($actor,$tenant,$offer);
        if(!is_array($pdf)||!is_string($pdf['binary']??null)||!str_starts_with($pdf['binary'],'%PDF-')||strlen($pdf['binary'])>64*1024*1024||!is_string($pdf['content_hash']??null)||!hash_equals($expected,$pdf['content_hash']))throw new PermissionConflict('Der erzeugte PDF-Stand stimmt nicht mit dem geöffneten Angebot überein.');
        $url=$this->offerUrl($tenant,$offer);$messageBody=rtrim($body)."\n\nAngebot im System:\n".$url;$message=new MailMessage((string)$recipientRow['email'],$subject,$messageBody,'','','',attachments:[['name'=>(string)($pdf['filename']??('angebot-'.$offer.'.pdf')),'mime'=>'application/pdf','content'=>$pdf['binary']]],format:'pdf');
        try{$prepared=TenantMailDelivery::prepare($this->pdo,$tenant,$message);}catch(\RuntimeException $error){throw new DomainException('Mailversand dieses Mandanten ist nicht verfügbar. Bitte die mandanteneigenen Maileinstellungen prüfen.',0,$error);}
        if($this->pdo->inTransaction())throw new \LogicException('Internal delivery owns transaction.');$delivery=0;$email=(string)$recipientRow['email'];$documentHash=hash('sha256',$pdf['binary']);
        $this->pdo->exec('SET TRANSACTION ISOLATION LEVEL SERIALIZABLE');$this->pdo->beginTransaction();
        try{
            $access=new TenantOfferAccess($this->pdo);$offerRow=$access->offer($actor,$tenant,$offer,'internal.send',true);$access->customer($tenant,(int)$offerRow['customer_id']);
            $s=$this->pdo->prepare('SELECT id,payload_hash,status FROM tenant_offer_internal_deliveries WHERE tenant_id=? AND actor_id=? AND request_key=? FOR UPDATE');$s->execute([$tenant,$actor,$request]);$prior=$s->fetch(PDO::FETCH_ASSOC);
            if($prior){if(!hash_equals((string)$prior['payload_hash'],$payload))throw new PermissionConflict('Versandformular bereits anders verwendet.');$this->pdo->commit();return (string)$prior['status'];}
            if(!hash_equals($expected,(new TenantOfferContentSnapshot($this->pdo))->fingerprint($tenant,$offer)))throw new PermissionConflict('Angebotsstand geändert. Internen Versand neu öffnen.');
            $recipientRow=$this->recipient($tenant,$offer,$recipient);if(!hash_equals(strtolower($email),strtolower((string)$recipientRow['email'])))throw new PermissionConflict('Empfängeradresse wurde inzwischen geändert.');
            $s=$this->pdo->prepare("SELECT id FROM tenant_offer_internal_deliveries WHERE tenant_id=? AND offer_id=? AND recipient_user_id=? AND status IN ('sending','uncertain') LIMIT 1 FOR UPDATE");$s->execute([$tenant,$offer,$recipient]);if($s->fetchColumn())throw new PermissionConflict('Ein Versand an diesen Empfänger ist noch ungeklärt.');
            $s=$this->pdo->prepare("INSERT INTO tenant_offer_internal_deliveries(tenant_id,offer_id,actor_id,recipient_user_id,request_key,payload_hash,content_hash,document_sha256,status,recipient,subject) VALUES(?,?,?,?,?,?,?,?,'sending',?,?)");$s->execute([$tenant,$offer,$actor,$recipient,$request,$payload,$expected,$documentHash,$email,$subject]);
            $s=$this->pdo->prepare('SELECT id FROM tenant_offer_internal_deliveries WHERE tenant_id=? AND actor_id=? AND request_key=?');$s->execute([$tenant,$actor,$request]);$delivery=(int)$s->fetchColumn();if($delivery<1)throw new \RuntimeException('Interner Versand konnte nicht bestätigt werden.');$this->pdo->commit();
        }catch(\Throwable $error){if($this->pdo->inTransaction())$this->pdo->rollBack();throw $error;}
        try{
            $transport=$this->transport??($prepared['transport']==='smtp'?new SmtpMailTransport(settings:$prepared['smtp']):new PhpMailTransport());if(!$transport->send($prepared['message']))throw new \RuntimeException('Transport hat die Nachricht nicht bestätigt.');
            $this->pdo->beginTransaction();$s=$this->pdo->prepare("SELECT id FROM tenant_offer_internal_deliveries WHERE id=? AND tenant_id=? AND offer_id=? AND status='sending' FOR UPDATE");$s->execute([$delivery,$tenant,$offer]);if(!$s->fetchColumn())throw new PermissionConflict('Interner Versand ist nicht mehr offen.');
            $this->pdo->prepare("UPDATE tenant_offer_internal_deliveries SET status='sent',completed_at=NOW(6) WHERE id=?")->execute([$delivery]);
            $this->pdo->prepare('INSERT INTO tenant_offer_workflow_audit(tenant_id,offer_id,actor_id,action_code,request_key,before_values,after_values) VALUES(?,?,?,?,?,NULL,?)')->execute([$tenant,$offer,$actor,'internal.send.delivery',$request,json_encode(['delivery_id'=>$delivery,'recipient_user_id'=>$recipient,'recipient'=>$email,'document_sha256'=>$documentHash,'content_hash'=>$expected],JSON_THROW_ON_ERROR)]);
            $this->pdo->commit();return 'sent';
        }catch(\Throwable $error){if($this->pdo->inTransaction())$this->pdo->rollBack();try{$this->pdo->prepare("UPDATE tenant_offer_internal_deliveries SET status='uncertain' WHERE id=? AND tenant_id=? AND status='sending'")->execute([$delivery,$tenant]);}catch(\Throwable){}error_log('Tenant offer internal delivery needs reconciliation: '.$tenant.'/'.$offer.' '.get_class($error));return 'uncertain';}
    }

    public function reconcile(int $actor,int $tenant,int $offer,int $delivery,string $resolution,string $reason,string $request): string
    {
        $reason=trim($reason);if($delivery<1||!in_array($resolution,['confirmed_sent','confirmed_failed'],true)||!preg_match('/^[a-f0-9]{32}$/D',$request)||$reason===''||!mb_check_encoding($reason,'UTF-8')||mb_strlen($reason)>1000||preg_match('/[\x00-\x08\x0b\x0c\x0e-\x1f\x7f]/u',$reason))throw new InvalidArgumentException('Klärung und Begründung prüfen (maximal 1.000 Zeichen).');
        $payload=hash('sha256',json_encode([$offer,$delivery,$resolution,$reason],JSON_THROW_ON_ERROR));$this->pdo->exec('SET TRANSACTION ISOLATION LEVEL SERIALIZABLE');$this->pdo->beginTransaction();
        try{
            if(!$this->allowedToReconcile($actor,$tenant,$offer))throw new DomainException('Kein Recht, einen internen Versand zu klären.');$this->offer($actor,$tenant,$offer);
            $s=$this->pdo->prepare('SELECT * FROM tenant_offer_internal_deliveries WHERE id=? AND tenant_id=? AND offer_id=? FOR UPDATE');$s->execute([$delivery,$tenant,$offer]);$row=$s->fetch(PDO::FETCH_ASSOC);if(!$row)throw new DomainException('Interner Versand nicht verfügbar.');
            if((string)($row['reconciliation_request_key']??'')===$request){if(!is_string($row['reconciliation_payload_hash']??null)||!hash_equals((string)$row['reconciliation_payload_hash'],$payload))throw new PermissionConflict('Klärungsformular bereits anders verwendet.');$this->pdo->commit();return (string)$row['status'];}
            if(!self::reconcilable($row))throw new DomainException('Dieser interne Versand ist nicht oder noch nicht klärbar.');$status=$resolution==='confirmed_sent'?'sent':'failed';
            $this->pdo->prepare('UPDATE tenant_offer_internal_deliveries SET status=?,reconciled_by=?,reconciliation=?,reconciliation_reason=?,reconciliation_request_key=?,reconciliation_payload_hash=?,reconciled_at=NOW(6),completed_at=NOW(6) WHERE id=?')->execute([$status,$actor,$resolution,$reason,$request,$payload,$delivery]);
            $this->pdo->prepare('INSERT INTO tenant_offer_workflow_audit(tenant_id,offer_id,actor_id,action_code,request_key,before_values,after_values) VALUES(?,?,?,?,?,?,?)')->execute([$tenant,$offer,$actor,'internal.send.reconcile',$request,json_encode(['delivery_id'=>$delivery,'status'=>$row['status']],JSON_THROW_ON_ERROR),json_encode(['delivery_id'=>$delivery,'resolution'=>$resolution,'status'=>$status],JSON_THROW_ON_ERROR)]);
            $this->pdo->commit();return $status;
        }catch(\Throwable $error){if($this->pdo->inTransaction())$this->pdo->rollBack();throw $error;}
    }

    private function recipient(int $tenant,int $offer,int $recipient): array
    {
        $s=$this->pdo->prepare("SELECT u.id,u.name,u.email FROM user_tenant_memberships m JOIN users u ON u.id=m.user_id WHERE m.tenant_id=? AND m.user_id=? AND m.status='active' AND u.status='active'");$s->execute([$tenant,$recipient]);$row=$s->fetch(PDO::FETCH_ASSOC);$email=trim((string)($row['email']??''));
        if(!$row||!filter_var($email,FILTER_VALIDATE_EMAIL)||strlen($email)>254||!(new OfferObjectPermission($this->pdo))->permits($recipient,$tenant,$offer,'action.offers.pdf.open'))throw new DomainException('Interner Empfänger ist für dieses Angebot nicht verfügbar.');$row['email']=$email;return $row;
    }

    private function offerUrl(int $tenant,int $offer): string
    {
        if(Env::get('APP_ENV')==='local')$base='http://127.0.0.1:8088';else{$s=$this->pdo->prepare('SELECT entry_domain FROM app_tenants WHERE id=? AND access_enabled=1');$s->execute([$tenant]);$domain=TenantDomain::normalize((string)$s->fetchColumn());if(!$domain)throw new DomainException('Für den Mandanten ist keine aktive Einstiegsdomain hinterlegt.');$base='https://'.$domain;}
        return $base.'/system/offers/show?'.http_build_query(['id'=>$offer,'tenant'=>$tenant]);
    }
}
