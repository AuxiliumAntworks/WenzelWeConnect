<?php
declare(strict_types=1);
namespace App\Tenancy;

use App\Core\Env;
use App\Services\{MailMessage,MailTransport,PhpMailTransport,SmtpMailTransport};
use DateTimeImmutable;
use DateTimeZone;
use DomainException;
use InvalidArgumentException;
use PDO;

/** Durable delivery of a one-time-disclosed offer link. No token or message body is persisted. */
final class TenantOfferPublicLinkDelivery
{
    public function __construct(private PDO $pdo,private string $root,private ?MailTransport $transport=null) {}

    public function allowedToReconcile(int $actor,int $tenant,int $offer): bool
    {
        $filter=TenantScopeReadFilter::forUser($actor,$tenant,'offers.delivery.reconcile','offer_link_delivery_',3);$s=$this->pdo->prepare('SELECT '.$filter['where']);$s->execute($filter['params']);
        if(!$s->fetchColumn())return false;
        try{(new TenantOfferAccess($this->pdo))->offer($actor,$tenant,$offer,'link.send');return true;}catch(DomainException){return false;}
    }

    public function history(int $actor,int $tenant,int $offer): array
    {
        (new TenantOfferAccess($this->pdo))->offer($actor,$tenant,$offer,'link.send');
        $s=$this->pdo->prepare('SELECT d.id,d.link_id,d.status,d.recipient,d.subject,d.created_at,d.completed_at,d.reconciliation,d.reconciliation_reason,d.reconciled_at,a.name AS actor_name,r.name AS reconciled_by_name FROM tenant_offer_customer_link_deliveries d LEFT JOIN users a ON a.id=d.actor_id LEFT JOIN users r ON r.id=d.reconciled_by WHERE d.tenant_id=? AND d.offer_id=? ORDER BY d.id DESC');$s->execute([$tenant,$offer]);return $s->fetchAll(PDO::FETCH_ASSOC);
    }

    public static function reconcilable(array $delivery): bool
    {
        if(($delivery['status']??'')==='uncertain')return true;
        if(($delivery['status']??'')!=='sending'||!is_string($delivery['created_at']??null))return false;
        try{$created=new DateTimeImmutable($delivery['created_at'],new DateTimeZone('UTC'));}catch(\Throwable){return false;}
        return $created<=new DateTimeImmutable('-15 minutes',new DateTimeZone('UTC'));
    }

    public function send(int $actor,int $tenant,int $offer,int $link,string $token,string $expected,string $request,string $subject,string $body): string
    {
        $subject=trim($subject);$body=trim($body);
        if($link<1||!preg_match('/^[a-f0-9]{64}$/D',$token)||!preg_match('/^[a-f0-9]{64}$/D',$expected)||!preg_match('/^[a-f0-9]{32}$/D',$request))throw new InvalidArgumentException('Ungültiger Linkversand.');
        foreach([$subject,$body] as $text)if(!mb_check_encoding($text,'UTF-8')||preg_match('/[\x00-\x08\x0b\x0c\x0e-\x1f\x7f]/u',$text))throw new InvalidArgumentException('Ungültiger Nachrichtentext.');
        if($subject===''||mb_strlen($subject)>255||mb_strlen($body)>100000||preg_match('/[\r\n]/',$subject))throw new InvalidArgumentException('Betreff oder Nachricht ungültig.');
        if(!$this->transport&&Env::get('APP_ENV')==='local')throw new DomainException('Externer Versand ist in der lokalen Testinstallation gesperrt.');
        $tokenHash=hash('sha256',$token);$payload=hash('sha256',json_encode([$actor,$offer,$link,$tokenHash,$expected,$subject,$body],JSON_THROW_ON_ERROR));$prepared=null;$recipient='';$pdf='';$delivery=0;
        if($this->pdo->inTransaction())throw new \LogicException('Link delivery owns transaction.');
        $this->pdo->exec('SET TRANSACTION ISOLATION LEVEL SERIALIZABLE');$this->pdo->beginTransaction();
        try{
            $access=new TenantOfferAccess($this->pdo);$row=$access->offer($actor,$tenant,$offer,'link.send',true);$access->customer($tenant,(int)$row['customer_id']);
            $s=$this->pdo->prepare('SELECT id,payload_hash,status FROM tenant_offer_customer_link_deliveries WHERE tenant_id=? AND actor_id=? AND request_key=? FOR UPDATE');$s->execute([$tenant,$actor,$request]);$prior=$s->fetch(PDO::FETCH_ASSOC);
            if($prior){if(!hash_equals((string)$prior['payload_hash'],$payload))throw new PermissionConflict('Versandformular bereits anders verwendet.');$this->pdo->commit();return (string)$prior['status'];}
            if(!\App\Services\OfferApprovalService::customerSendAllowed($row,$this->pdo,$actor))throw new DomainException('Linkversand benötigt einen freigegebenen Angebotsstand.');
            $snapshot=(new TenantOfferContentSnapshot($this->pdo))->capture($tenant,$offer);if(!hash_equals($expected,hash('sha256',json_encode($snapshot,JSON_THROW_ON_ERROR))))throw new PermissionConflict('Angebotsstand geändert. Linkversand neu öffnen.');
            $s=$this->pdo->prepare('SELECT * FROM tenant_offer_customer_links WHERE id=? AND tenant_id=? AND offer_id=? FOR UPDATE');$s->execute([$link,$tenant,$offer]);$public=$s->fetch(PDO::FETCH_ASSOC);
            $expires=$public?new DateTimeImmutable((string)$public['expires_at'],new DateTimeZone('UTC')):null;
            if(!$public||$public['revoked_at']!==null||!hash_equals((string)$public['token_hash'],$tokenHash)||$expires<=new DateTimeImmutable('now',new DateTimeZone('UTC')))throw new DomainException('Kundenlink ist nicht verfügbar, abgelaufen oder widerrufen.');
            $s=$this->pdo->prepare('SELECT id FROM tenant_offer_customer_link_deliveries WHERE link_id=? FOR UPDATE');$s->execute([$link]);if($s->fetchColumn())throw new PermissionConflict('Für diesen Kundenlink wurde bereits ein Versandversuch gespeichert.');
            if(!TenantOfferDeliveredState::matches($this->pdo,$tenant,$offer,$snapshot,(string)$public['business_hash']))throw new PermissionConflict('Der freigegebene Angebotsstand stimmt nicht mehr mit dem Kundenlink überein.');
            $pdf=(new TenantOfferArchive($this->pdo,$this->root))->forWorkflow($actor,$tenant,$offer,(int)$public['document_id'],'link.send');if(!hash_equals((string)$public['document_sha256'],hash('sha256',$pdf)))throw new PermissionConflict('Kundenlink und Freigabedokument stimmen nicht überein.');
            $recipient=trim((string)$public['recipient_email']);if(!filter_var($recipient,FILTER_VALIDATE_EMAIL)||strlen($recipient)>254)throw new DomainException('Der Kundenlink hat keinen gültigen Empfänger.');
            $publicLink=new TenantOfferPublicLink($this->pdo,$this->root);$publicLink->assertDeliverable($tenant,$offer,$link,$token);$url=$publicLink->url($tenant,$link,$token);$messageBody=rtrim($body)."\n\nAngebot sicher öffnen:\n".$url;
            $message=new MailMessage($recipient,$subject,$messageBody,'','','');
            try{$prepared=TenantMailDelivery::prepare($this->pdo,$tenant,$message);}catch(\RuntimeException $error){throw new DomainException('Mailversand dieses Mandanten ist nicht verfügbar. Bitte die mandanteneigenen Maileinstellungen prüfen.',0,$error);}
            $s=$this->pdo->prepare("INSERT INTO tenant_offer_customer_link_deliveries(tenant_id,offer_id,link_id,actor_id,request_key,payload_hash,document_id,document_sha256,status,recipient,subject) VALUES(?,?,?,?,?,?,?,?,'sending',?,?)");
            $s->execute([$tenant,$offer,$link,$actor,$request,$payload,(int)$public['document_id'],(string)$public['document_sha256'],$recipient,$subject]);
            $s=$this->pdo->prepare('SELECT id FROM tenant_offer_customer_link_deliveries WHERE tenant_id=? AND actor_id=? AND request_key=?');$s->execute([$tenant,$actor,$request]);$delivery=(int)$s->fetchColumn();if($delivery<1)throw new \RuntimeException('Linkversand konnte nicht bestätigt werden.');
            $this->pdo->commit();
        }catch(\Throwable $error){if($this->pdo->inTransaction())$this->pdo->rollBack();throw $error;}
        $archive=new TenantOfferArchiveWriter($this->pdo,$this->root);
        try{
            $transport=$this->transport??TenantMailDelivery::transport($prepared);if(!$transport->send($prepared['message']))throw new \RuntimeException('Transport hat die Nachricht nicht bestätigt.');
            $this->pdo->beginTransaction();$s=$this->pdo->prepare("SELECT id FROM tenant_offer_customer_link_deliveries WHERE id=? AND tenant_id=? AND offer_id=? AND status='sending' FOR UPDATE");$s->execute([$delivery,$tenant,$offer]);if(!$s->fetchColumn())throw new PermissionConflict('Linkversand ist nicht mehr offen.');
            if(!hash_equals($expected,(new TenantOfferContentSnapshot($this->pdo))->fingerprint($tenant,$offer)))throw new PermissionConflict('Der Angebotsstand wurde während des Versands geändert.');
            $s=$this->pdo->prepare("UPDATE offers SET status=IF(status='accepted','accepted','sent'),sent_at=COALESCE(sent_at,NOW()),updated_at=NOW(),updated_by=? WHERE tenant_id=? AND id=? AND approval_status NOT IN ('requested','rejected') AND status IN ('draft','prepared','created','calculation','review','ready','change_requested','approved','sent','accepted')");$s->execute([$actor,$tenant,$offer]);
            if($s->rowCount()!==1){$s=$this->pdo->prepare("SELECT COUNT(*) FROM offers WHERE tenant_id=? AND id=? AND approval_status NOT IN ('requested','rejected') AND status IN ('sent','accepted')");$s->execute([$tenant,$offer]);if((int)$s->fetchColumn()!==1)throw new PermissionConflict('Der Angebotsstand wurde inzwischen geändert.');}
            $document=$archive->append($actor,$tenant,$offer,'sent',$pdf);$this->pdo->prepare("UPDATE tenant_offer_customer_link_deliveries SET status='sent',document_id=?,completed_at=NOW(6) WHERE id=?")->execute([$document,$delivery]);
            $this->pdo->prepare('INSERT INTO tenant_offer_workflow_audit(tenant_id,offer_id,actor_id,action_code,request_key,before_values,after_values) VALUES(?,?,?,?,?,NULL,?)')->execute([$tenant,$offer,$actor,'link.send.delivery',$request,json_encode(['delivery_id'=>$delivery,'link_id'=>$link,'recipient'=>$recipient,'document_id'=>$document,'sha256'=>hash('sha256',$pdf)],JSON_THROW_ON_ERROR)]);
            $this->pdo->commit();$archive->committed();return 'sent';
        }catch(\Throwable $error){if($this->pdo->inTransaction())$this->pdo->rollBack();$archive->rollback();try{$this->pdo->prepare("UPDATE tenant_offer_customer_link_deliveries SET status='uncertain' WHERE id=? AND tenant_id=? AND status='sending'")->execute([$delivery,$tenant]);}catch(\Throwable){}error_log('Tenant offer link delivery needs reconciliation: '.$tenant.'/'.$offer.' '.get_class($error));return 'uncertain';}
    }

    public function reconcile(int $actor,int $tenant,int $offer,int $delivery,string $resolution,string $reason,string $request): string
    {
        $reason=trim($reason);if($delivery<1||!in_array($resolution,['confirmed_sent','confirmed_failed'],true)||!preg_match('/^[a-f0-9]{32}$/D',$request)||$reason===''||!mb_check_encoding($reason,'UTF-8')||mb_strlen($reason)>1000||preg_match('/[\x00-\x08\x0b\x0c\x0e-\x1f\x7f]/u',$reason))throw new InvalidArgumentException('Klärung und Begründung prüfen (maximal 1.000 Zeichen).');
        $payload=hash('sha256',json_encode([$offer,$delivery,$resolution,$reason],JSON_THROW_ON_ERROR));$archive=null;
        $this->pdo->exec('SET TRANSACTION ISOLATION LEVEL SERIALIZABLE');$this->pdo->beginTransaction();
        try{
            if(!$this->allowedToReconcile($actor,$tenant,$offer))throw new DomainException('Kein Recht, einen Kundenlink-Versand zu klären.');
            $offerRow=(new TenantOfferAccess($this->pdo))->offer($actor,$tenant,$offer,'link.send',true);$s=$this->pdo->prepare('SELECT d.*,l.business_hash FROM tenant_offer_customer_link_deliveries d JOIN tenant_offer_customer_links l ON l.id=d.link_id AND l.tenant_id=d.tenant_id AND l.offer_id=d.offer_id WHERE d.id=? AND d.tenant_id=? AND d.offer_id=? FOR UPDATE');$s->execute([$delivery,$tenant,$offer]);$row=$s->fetch(PDO::FETCH_ASSOC);if(!$row)throw new DomainException('Linkversand nicht verfügbar.');
            if((string)($row['reconciliation_request_key']??'')===$request){if(!is_string($row['reconciliation_payload_hash']??null)||!hash_equals((string)$row['reconciliation_payload_hash'],$payload))throw new PermissionConflict('Klärungsformular bereits anders verwendet.');$this->pdo->commit();return (string)$row['status'];}
            if(!self::reconcilable($row))throw new DomainException('Dieser Linkversand ist nicht oder noch nicht klärbar.');$status=$resolution==='confirmed_sent'?'sent':'failed';$document=(int)$row['document_id'];
            if($resolution==='confirmed_sent'){
                if(!\App\Services\OfferApprovalService::customerSendAllowed($offerRow,$this->pdo,$actor))throw new PermissionConflict('Der freigegebene Angebotsstand ist nicht mehr aktiv.');
                $snapshot=(new TenantOfferContentSnapshot($this->pdo))->capture($tenant,$offer);if(!TenantOfferDeliveredState::matches($this->pdo,$tenant,$offer,$snapshot,(string)$row['business_hash']))throw new PermissionConflict('Der freigegebene Angebotsstand wurde seit dem Linkversand geändert.');
                $pdf=(new TenantOfferArchive($this->pdo,$this->root))->forWorkflow($actor,$tenant,$offer,$document,'link.send');if(!hash_equals((string)$row['document_sha256'],hash('sha256',$pdf)))throw new PermissionConflict('Freigabedokument des Linkversands wurde verändert.');
                $archive=new TenantOfferArchiveWriter($this->pdo,$this->root);$document=$archive->append($actor,$tenant,$offer,'sent',$pdf);$s=$this->pdo->prepare("UPDATE offers SET status=IF(status='accepted','accepted','sent'),sent_at=COALESCE(sent_at,NOW()),updated_at=NOW(),updated_by=? WHERE tenant_id=? AND id=? AND approval_status NOT IN ('requested','rejected') AND status IN ('draft','prepared','created','calculation','review','ready','change_requested','approved','sent','accepted')");$s->execute([$actor,$tenant,$offer]);
                if($s->rowCount()!==1){$s=$this->pdo->prepare("SELECT COUNT(*) FROM offers WHERE tenant_id=? AND id=? AND approval_status NOT IN ('requested','rejected') AND status IN ('sent','accepted')");$s->execute([$tenant,$offer]);if((int)$s->fetchColumn()!==1)throw new PermissionConflict('Der Angebotsstand wurde inzwischen geändert.');}
            }
            $s=$this->pdo->prepare('UPDATE tenant_offer_customer_link_deliveries SET status=?,document_id=?,reconciled_by=?,reconciliation=?,reconciliation_reason=?,reconciliation_request_key=?,reconciliation_payload_hash=?,reconciled_at=NOW(6),completed_at=NOW(6) WHERE id=?');$s->execute([$status,$document,$actor,$resolution,$reason,$request,$payload,$delivery]);
            $this->pdo->prepare('INSERT INTO tenant_offer_workflow_audit(tenant_id,offer_id,actor_id,action_code,request_key,before_values,after_values) VALUES(?,?,?,?,?,?,?)')->execute([$tenant,$offer,$actor,'link.send.reconcile',$request,json_encode(['delivery_id'=>$delivery,'status'=>$row['status']],JSON_THROW_ON_ERROR),json_encode(['delivery_id'=>$delivery,'resolution'=>$resolution,'status'=>$status,'document_id'=>$document],JSON_THROW_ON_ERROR)]);
            $this->pdo->commit();if($archive)$archive->committed();return $status;
        }catch(\Throwable $error){if($this->pdo->inTransaction())$this->pdo->rollBack();if($archive)$archive->rollback();throw $error;}
    }
}
