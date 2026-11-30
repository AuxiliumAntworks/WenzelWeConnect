<?php
declare(strict_types=1);
namespace App\Tenancy;

use App\Core\Env;
use App\Services\{MailMessage,MailTransport,SmtpMailTransport,PhpMailTransport,GraphMailTransport};
use PDO;
use DomainException;
use InvalidArgumentException;

/** Durable mail attempt of the approved package; ambiguous outcomes are never retried automatically. */
final class TenantTenderDelivery
{
    private string $lastSender='';

    public function __construct(private PDO $pdo,private string $root,private ?MailTransport $transport=null) {}

    /** Absenderpostfach des letzten in diesem Objekt vorbereiteten Versands (leer, wenn unbekannt). */
    public function lastSender(): string {return $this->lastSender;}

    public function allowed(int $actor,int $tenant,int $tender,string $scope='tenders.delivery'): bool
    {
        if(!in_array($scope,['tenders.delivery','tenders.delivery.reconcile'],true))return false;
        $filter=TenantScopeReadFilter::forUser($actor,$tenant,$scope,'delivery_',3);$s=$this->pdo->prepare('SELECT '.$filter['where']);$s->execute($filter['params']);
        if(!$s->fetchColumn())return false;
        try{(new TenantTenderWorkspace($this->pdo))->requireWrite($actor,$tenant);(new TenantTenderDocuments($this->pdo,$this->root))->authorize($actor,$tenant,$tender);return true;}
        catch(DomainException){return false;}
    }

    public function recipients(int $actor,int $tenant,int $tender): array
    {
        $parent=(new TenantTenderDocuments($this->pdo,$this->root))->authorize($actor,$tenant,$tender);
        $s=$this->pdo->prepare("SELECT c.id,TRIM(CONCAT_WS(' ',c.first_name,c.last_name)) AS name,c.email AS subline FROM customer_contacts c WHERE c.customer_id=? AND (c.status IS NULL OR c.status='' OR c.status='active') ORDER BY (c.id=?) DESC,c.last_name,c.first_name,c.id LIMIT 100");
        $s->execute([(int)$parent['customer_id'],(int)($parent['customer_contact_id']??0)]);$result=[];
        foreach($s->fetchAll(PDO::FETCH_ASSOC) as $row)if(filter_var(trim((string)$row['subline']),FILTER_VALIDATE_EMAIL)){$row['name']=trim((string)$row['name'])?:trim((string)$row['subline']);$result[]=$row;}
        return $result;
    }

    public function history(int $actor,int $tenant,int $tender): array
    {
        (new TenantTenderDocuments($this->pdo,$this->root))->authorize($actor,$tenant,$tender);
        $s=$this->pdo->prepare('SELECT d.id,d.approval_id,d.status,d.recipient,d.subject,d.submission_id,d.created_at,d.completed_at,d.reconciliation,d.reconciliation_reason,d.reconciled_at,a.name AS actor_name,r.name AS reconciled_by_name,w.withdrawn_at FROM tenant_tender_deliveries d LEFT JOIN users a ON a.id=d.actor_id LEFT JOIN users r ON r.id=d.reconciled_by LEFT JOIN tenant_tender_submission_withdrawals w ON w.submission_id=d.submission_id AND w.tenant_id=d.tenant_id AND w.tender_id=d.tender_id WHERE d.tenant_id=? AND d.tender_id=? ORDER BY d.id DESC');
        $s->execute([$tenant,$tender]);return $s->fetchAll(PDO::FETCH_ASSOC);
    }

    public static function reconcilable(array $delivery): bool
    {
        if(($delivery['status']??'')==='uncertain')return true;
        return ($delivery['status']??'')==='sending'&&strtotime((string)($delivery['created_at']??''))<=time()-900;
    }

    /** Shared form/write eligibility; a resend keeps the original submission evidence. */
    public function sendableRound(int $actor,int $tenant,int $tender): ?int
    {
        if(!$this->allowed($actor,$tenant,$tender))return null;
        $s=$this->pdo->prepare("SELECT id FROM tenant_tender_deliveries WHERE tenant_id=? AND tender_id=? AND status IN ('sending','uncertain') LIMIT 1");
        $s->execute([$tenant,$tender]);if($s->fetchColumn())return null;
        $submission=(new TenantTenderSubmission($this->pdo,$this->root))->current($actor,$tenant,$tender);
        if(!$submission)return (new TenantTenderApproval($this->pdo,$this->root))->submissionRound($actor,$tenant,$tender);
        $resend=$this->resendSubmission($actor,$tenant,$tender);
        return $resend?(int)$resend['approval_id']:null;
    }

    /** A successful delivery without a link, or with its own revoked link, permits a repeat. */
    private function resendSubmission(int $actor,int $tenant,int $tender): ?array
    {
        $parent=(new TenantTenderDocuments($this->pdo,$this->root))->authorize($actor,$tenant,$tender);
        if($parent['status_code']!=='submitted')return null;
        $submission=(new TenantTenderSubmission($this->pdo,$this->root))->current($actor,$tenant,$tender);
        if(!$submission||$submission['channel']!=='email')return null;
        $round=(new TenantTenderApproval($this->pdo,$this->root))->current($actor,$tenant,$tender);
        if(!$round||(int)$round['id']!==(int)$submission['approval_id']||!in_array($round['status'],['approved','prepared'],true))return null;
        $s=$this->pdo->prepare("SELECT d.actor_id,d.request_key FROM tenant_tender_deliveries d WHERE d.tenant_id=? AND d.tender_id=? AND d.approval_id=? AND d.submission_id=? AND d.status='sent' ORDER BY d.id DESC LIMIT 1");
        $s->execute([$tenant,$tender,(int)$submission['approval_id'],(int)$submission['id']]);$delivery=$s->fetch(PDO::FETCH_ASSOC);
        if(!$delivery)return null;
        // Older sends built link and attachment ZIPs separately; timestamps can differ.
        // Tenant, tender, round, actor and the unique derived request key identify the link.
        $s=$this->pdo->prepare('SELECT revoked_at FROM tenant_tender_public_links WHERE tenant_id=? AND tender_id=? AND approval_id=? AND created_by=? AND request_key=?');
        $s->execute([$tenant,$tender,(int)$submission['approval_id'],(int)$delivery['actor_id'],TenantTenderPublicLink::deliveryKey($delivery['request_key'])]);
        $link=$s->fetch(PDO::FETCH_ASSOC);
        return !$link||$link['revoked_at']!==null?$submission:null;
    }

    /**
     * Mail-Vorschau (Nutzerauftrag 26.11.2026): rendert Betreff und Nachricht wie send(),
     * ohne Schreibzugriff, ohne Kundenlink und ohne Versand. Der Downloadlink ist ein Beispiel.
     * @return array{subject:string,body:string,html:bool,recipient:string,hints:list<string>}
     */
    public function preview(int $actor,int $tenant,int $tender,?int $contact,string $subject,string $body,?array $selectedIds=null): array
    {
        $subject=trim($subject);$body=trim($body);
        foreach([$subject,$body] as $text)if(!mb_check_encoding($text,'UTF-8')||preg_match('/[\x00-\x08\x0b\x0c\x0e-\x1f\x7f]/u',$text))throw new InvalidArgumentException('Ungültiger Nachrichtentext.');
        if($subject===''||mb_strlen($subject)>255||mb_strlen($body)>100000||preg_match('/[\r\n]/',$subject))throw new InvalidArgumentException('Betreff oder Nachricht ungültig.');
        if($selectedIds!==null){
            if(count($selectedIds)>100)throw new InvalidArgumentException('Zu viele ausgewählte Dateien.');
            foreach($selectedIds as $selectedId)if(!is_int($selectedId)||$selectedId<1)throw new InvalidArgumentException('Ungültige Dateiauswahl.');
            $selectedIds=array_values(array_unique($selectedIds));
        }
        if(!$this->allowed($actor,$tenant,$tender))throw new DomainException('Kein Recht, die Ausschreibung per E-Mail einzureichen.');
        $parent=(new TenantTenderWorkspace($this->pdo))->find($actor,$tenant,$tender);$hints=[];$contactRow=[];
        if($contact!==null){
            $s=$this->pdo->prepare("SELECT c.* FROM customer_contacts c WHERE c.id=? AND c.customer_id=? AND (c.status IS NULL OR c.status='' OR c.status='active')");$s->execute([$contact,(int)$parent['customer_id']]);$contactRow=$s->fetch(PDO::FETCH_ASSOC)?:[];
            if(!$contactRow)throw new DomainException('Der gewählte Kundenansprechpartner ist nicht verfügbar.');
        }else $hints[]='Kein Kundenansprechpartner ausgewählt. Anrede und Kontaktangaben bleiben in der Vorschau leer.';
        $s=$this->pdo->prepare('SELECT * FROM customers WHERE id=?');$s->execute([(int)$parent['customer_id']]);$customer=$s->fetch(PDO::FETCH_ASSOC)?:[];
        $s=$this->pdo->prepare('SELECT * FROM users WHERE id=?');$s->execute([$actor]);$user=$s->fetch(PDO::FETCH_ASSOC)?:[];
        $documents=array_values(array_filter((new TenantTenderDocuments($this->pdo,$this->root))->listing($actor,$tenant,$tender,false),static fn(array $document):bool=>$document['document_group']==='final'&&empty($document['successor_id'])));
        if($selectedIds!==null){
            if(array_diff($selectedIds,array_map('intval',array_column($documents,'id'))))throw new PermissionConflict('Ausgewählte Datei ist nicht im aktuellen Ergebnisstand verfügbar.');
            $documents=array_values(array_filter($documents,static fn(array $document):bool=>in_array((int)$document['id'],$selectedIds,true)));
        }
        $linkBody=\editorjs_is_json($body)?json_encode(json_decode($body,true,512,JSON_THROW_ON_ERROR),JSON_THROW_ON_ERROR):$body;
        if($documents!==[]&&!preg_match('/\{\{?download\.url\}\}?/',$linkBody))$hints[]='Beim Senden fehlt die Variable {download.url} im Nachrichtentext. Ausgewählte Dokumente werden ausschließlich über den Downloadlink bereitgestellt.';
        $download=[];
        if($selectedIds!==[]&&\App\Services\TenderSubmissionMessage::needsDownload($subject,$body)){
            $days=max(1,min(365,(int)\App\Services\SettingsReader::offer($this->pdo,'tender_final_documents_link_valid_days','14',$tenant)));
            $download=['url'=>(new TenantTenderPublicLink($this->pdo,$this->root))->previewUrl($tenant),'expires_at'=>(new \DateTimeImmutable('now',new \DateTimeZone('Europe/Vienna')))->add(new \DateInterval('P'.$days.'D'))->format('d.m.Y H:i')];
            $hints[]='Der Downloadlink ist ein Beispiel. Der echte Kundenlink wird erst beim Senden erzeugt.';
        }
        $content=\App\Services\TenderSubmissionMessage::render($subject,$body,\App\Services\TenderSubmissionMessage::values($parent,$customer,$contactRow,$user,$documents,$download,$this->pdo),$tenant,$this->pdo);
        return $content+['recipient'=>trim((string)($contactRow['email']??'')),'hints'=>$hints];
    }

    public function send(int $actor,int $tenant,int $tender,int $round,string $expected,string $key,int $contact,string $subject,string $body,?array $selectedIds=null): string
    {
        $subject=trim($subject);$body=trim($body);
        if($selectedIds!==null){
            if(count($selectedIds)>100)throw new InvalidArgumentException('Zu viele ausgewählte Dateien.');
            foreach($selectedIds as $selectedId)if(!is_int($selectedId)||$selectedId<1)throw new InvalidArgumentException('Ungültige Dateiauswahl.');
            $selectedIds=array_values(array_unique($selectedIds));sort($selectedIds,SORT_NUMERIC);
        }
        if($round<1||$contact<1||!preg_match('/^[a-f0-9]{64}$/D',$expected)||!preg_match('/^[a-f0-9]{32}$/D',$key))throw new InvalidArgumentException('Ungültiger Versandauftrag.');
        foreach([$subject,$body] as $text)if(!mb_check_encoding($text,'UTF-8')||preg_match('/[\x00-\x08\x0b\x0c\x0e-\x1f\x7f]/u',$text))throw new InvalidArgumentException('Ungültiger Nachrichtentext.');
        if($subject===''||mb_strlen($subject)>255||mb_strlen($body)>100000||preg_match('/[\r\n]/',$subject))throw new InvalidArgumentException('Betreff oder Nachricht ungültig.');
        if(!$this->transport&&Env::get('APP_ENV')==='local')throw new DomainException('Externer Versand ist in der lokalen Testinstallation gesperrt.');
        $payloadValues=[$actor,$tender,$round,$expected,$contact,$subject,$body];
        if($selectedIds!==null)$payloadValues[]=$selectedIds;
        $payload=hash('sha256',json_encode($payloadValues,JSON_THROW_ON_ERROR));$prepared=null;$package=null;$recipient='';$delivery=0;
        $publicLinks=new TenantTenderPublicLink($this->pdo,$this->root);
        if($this->pdo->inTransaction())throw new \LogicException('Delivery owns transaction.');
        $this->pdo->exec('SET TRANSACTION ISOLATION LEVEL SERIALIZABLE');$this->pdo->beginTransaction();
        try{
            if(!$this->allowed($actor,$tenant,$tender))throw new DomainException('Kein Recht, die Ausschreibung per E-Mail einzureichen.');
            $workspace=new TenantTenderWorkspace($this->pdo);$parent=$workspace->find($actor,$tenant,$tender,true);
            $s=$this->pdo->prepare('SELECT id,payload_hash,status FROM tenant_tender_deliveries WHERE tenant_id=? AND actor_id=? AND request_key=? FOR UPDATE');$s->execute([$tenant,$actor,$key]);$prior=$s->fetch(PDO::FETCH_ASSOC);
            if($prior){if(!hash_equals((string)$prior['payload_hash'],$payload))throw new PermissionConflict('Versandformular bereits anders verwendet.');$this->pdo->commit();return (string)$prior['status'];}
            $approval=new TenantTenderApproval($this->pdo,$this->root);
            if($this->sendableRound($actor,$tenant,$tender)!==$round)throw new PermissionConflict('Erneuter Versand ist erst nach Widerruf des zugehörigen Kundenlinks oder Rücknahme der Abgabe möglich. Ungeklärte Versandversuche zuerst prüfen.');
            if(!hash_equals($approval->version($actor,$tenant,$tender),$expected))throw new PermissionConflict('Dokumentstand geändert. Bitte neu laden.');
            if($parent['status_code']!=='submitted')$round=$approval->prepareSubmission($actor,$tenant,$tender,$round,$expected,$key);
            $s=$this->pdo->prepare("SELECT id FROM tenant_tender_deliveries WHERE tenant_id=? AND tender_id=? AND status IN ('sending','uncertain') LIMIT 1 FOR UPDATE");$s->execute([$tenant,$tender]);if($s->fetchColumn())throw new PermissionConflict('Ein Versandversuch ist noch ungeklärt. Vor erneutem Versand Ergebnis prüfen.');
            $s=$this->pdo->prepare("SELECT c.* FROM customer_contacts c WHERE c.id=? AND c.customer_id=? AND (c.status IS NULL OR c.status='' OR c.status='active')");$s->execute([$contact,(int)$parent['customer_id']]);$contactRow=$s->fetch(PDO::FETCH_ASSOC)?:[];$recipient=trim((string)($contactRow['email']??''));
            if(!filter_var($recipient,FILTER_VALIDATE_EMAIL)||strlen($recipient)>254)throw new DomainException('Der gewählte Kundenansprechpartner hat keine gültige E-Mail-Adresse.');
            $s=$this->pdo->prepare('SELECT * FROM customers WHERE id=?');$s->execute([(int)$parent['customer_id']]);$customer=$s->fetch(PDO::FETCH_ASSOC)?:[];
            $s=$this->pdo->prepare('SELECT * FROM users WHERE id=?');$s->execute([$actor]);$user=$s->fetch(PDO::FETCH_ASSOC)?:[];
            $documents=array_values(array_filter((new TenantTenderDocuments($this->pdo,$this->root))->listing($actor,$tenant,$tender,false),static fn(array $document):bool=>$document['document_group']==='final'&&empty($document['successor_id'])));
            if($selectedIds!==null){
                if(array_diff($selectedIds,array_map('intval',array_column($documents,'id'))))throw new PermissionConflict('Ausgewählte Datei ist nicht im aktuellen Ergebnisstand verfügbar.');
                $documents=array_values(array_filter($documents,static fn(array $document):bool=>in_array((int)$document['id'],$selectedIds,true)));
            }
            $linkBody=\editorjs_is_json($body)?json_encode(json_decode($body,true,512,JSON_THROW_ON_ERROR),JSON_THROW_ON_ERROR):$body;
            if($documents!==[]&&!preg_match('/\{\{?download\.url\}\}?/',$linkBody)){
                throw new InvalidArgumentException('Bitte die Variable {download.url} in den Nachrichtentext einfügen. Ausgewählte Dokumente werden ausschließlich über den Downloadlink bereitgestellt.');
            }
            $download=[];
            if($selectedIds!==[]&&\App\Services\TenderSubmissionMessage::needsDownload($subject,$body)){
                $link=$publicLinks->forDelivery($actor,$tenant,$tender,$round,$expected,$key,$contact,$selectedIds);
                if($link['token']===null)throw new PermissionConflict('Versandlink bereits verwendet. Bitte Versandverlauf prüfen.');
                $package=$link['package'];
                $download=['url'=>$publicLinks->url($tenant,$link['id'],$link['token']),'expires_at'=>(new \DateTimeImmutable($link['expires_at'],new \DateTimeZone('UTC')))->setTimezone(new \DateTimeZone('Europe/Vienna'))->format('d.m.Y H:i')];
            }
            $package??=$approval->packageDownload($actor,$tenant,$tender,$round,$selectedIds);
            $content=\App\Services\TenderSubmissionMessage::render($subject,$body,\App\Services\TenderSubmissionMessage::values($parent,$customer,$contactRow,$user,$documents,$download,$this->pdo),$tenant,$this->pdo);
            $message=new MailMessage($recipient,$content['subject'],$content['body'],'','','',html:$content['html'],attachments:[],format:'text');
            try{$prepared=TenantMailDelivery::prepare($this->pdo,$tenant,$message);}catch(\RuntimeException $error){throw new DomainException('Mailversand dieses Mandanten ist nicht verfügbar. Bitte die mandanteneigenen Maileinstellungen prüfen.',0,$error);}
            // Versandbestätigung (30.11.2026): tatsächlich verwendetes Absenderpostfach merken.
            $this->lastSender=$prepared['transport']==='microsoft_graph_system'?(string)($prepared['graph_sender']['mailbox_address']??''):(string)$prepared['message']->fromEmail;
            $s=$this->pdo->prepare("INSERT INTO tenant_tender_deliveries(tenant_id,tender_id,approval_id,actor_id,request_key,payload_hash,package_sha256,status,recipient_contact_id,recipient,subject,submission_id) VALUES(?,?,?,?,?,?,?,'sending',?,?,?,?)");
            $s->execute([$tenant,$tender,$round,$actor,$key,$payload,hash('sha256',$package['bytes']),$contact,$recipient,$content['subject'],$this->resendSubmission($actor,$tenant,$tender)['id']??null]);
            $s=$this->pdo->prepare('SELECT id FROM tenant_tender_deliveries WHERE tenant_id=? AND actor_id=? AND request_key=?');$s->execute([$tenant,$actor,$key]);$delivery=(int)$s->fetchColumn();
            // Nutzerentscheidung 30.11.2026: Absenderpostfach generell mit dem Versandversuch speichern (ab Migration 571).
            if($delivery>0&&$this->lastSender!==''&&strlen($this->lastSender)<=254&&\App\Core\DatabaseSchema::cachedTableExists($this->pdo,'tenant_tender_delivery_senders')){
                try{$this->pdo->prepare('INSERT IGNORE INTO tenant_tender_delivery_senders(delivery_id,tenant_id,sender) VALUES(?,?,?)')->execute([$delivery,$tenant,$this->lastSender]);}
                catch(\Throwable $error){error_log('Tender delivery sender not stored: '.get_class($error));}
            }
            $this->pdo->commit();
        }catch(\Throwable $error){if($this->pdo->inTransaction())$this->pdo->rollBack();throw $error;}finally{$publicLinks->cleanupDeliveryFiles();}
        try{
            $transport=$this->transport??match($prepared['transport']){
                'smtp'=>new SmtpMailTransport(settings:$prepared['smtp']),
                'microsoft_graph_system'=>new GraphMailTransport($prepared['graph_sender']),
                'php_mail'=>new PhpMailTransport(),
                default=>throw new \RuntimeException('Unbekannter Mandanten-Mailtransport.'),
            };
            if(!$transport->send($prepared['message']))throw new \RuntimeException('Transport hat die Nachricht nicht bestätigt.');
            $this->pdo->beginTransaction();
            $lock=$this->pdo->prepare('SELECT id FROM tenders WHERE tenant_id=? AND id=? FOR UPDATE');$lock->execute([$tenant,$tender]);$lock->fetchColumn();
            $s=$this->pdo->prepare("SELECT * FROM tenant_tender_deliveries WHERE id=? AND tenant_id=? AND tender_id=? AND status='sending' FOR UPDATE");$s->execute([$delivery,$tenant,$tender]);$row=$s->fetch(PDO::FETCH_ASSOC);if(!$row)throw new PermissionConflict('Versandversuch ist nicht mehr offen.');
            $submission=$this->completeSubmission($row,$actor);
            $this->pdo->prepare("UPDATE tenant_tender_deliveries SET status='sent',submission_id=?,completed_at=NOW(6) WHERE id=?")->execute([$submission,$delivery]);
            $this->pdo->commit();return 'sent';
        }catch(\Throwable $error){
            if($this->pdo->inTransaction())$this->pdo->rollBack();
            try{$this->pdo->prepare("UPDATE tenant_tender_deliveries SET status='uncertain' WHERE id=? AND tenant_id=? AND status='sending'")->execute([$delivery,$tenant]);}catch(\Throwable){}
            error_log('Tenant tender delivery needs reconciliation: '.$tenant.'/'.$tender.' '.get_class($error));return 'uncertain';
        }
    }

    public function reconcile(int $actor,int $tenant,int $tender,int $delivery,string $resolution,string $reason,string $key): string
    {
        $reason=trim($reason);
        if($delivery<1||!in_array($resolution,['confirmed_sent','confirmed_failed'],true)||!preg_match('/^[a-f0-9]{32}$/D',$key)||$reason===''||!mb_check_encoding($reason,'UTF-8')||mb_strlen($reason)>1000||preg_match('/[\x00-\x08\x0b\x0c\x0e-\x1f\x7f]/u',$reason))throw new InvalidArgumentException('Klärung und Begründung prüfen (maximal 1.000 Zeichen).');
        $payload=hash('sha256',json_encode([$tender,$delivery,$resolution,$reason],JSON_THROW_ON_ERROR));
        $this->pdo->exec('SET TRANSACTION ISOLATION LEVEL SERIALIZABLE');$this->pdo->beginTransaction();
        try{
            if(!$this->allowed($actor,$tenant,$tender,'tenders.delivery.reconcile'))throw new DomainException('Kein Recht, einen Versandversuch zu klären.');
            $parent=(new TenantTenderWorkspace($this->pdo))->find($actor,$tenant,$tender,true);
            $s=$this->pdo->prepare('SELECT * FROM tenant_tender_deliveries WHERE id=? AND tenant_id=? AND tender_id=? FOR UPDATE');$s->execute([$delivery,$tenant,$tender]);$row=$s->fetch(PDO::FETCH_ASSOC);if(!$row)throw new DomainException('Versandversuch nicht verfügbar.');
            if($row['reconciliation_request_key']===$key){if(!hash_equals((string)$row['reconciliation_payload_hash'],$payload))throw new PermissionConflict('Klärungsformular bereits anders verwendet.');$this->pdo->commit();return (string)$row['status'];}
            if(!self::reconcilable($row))throw new DomainException('Dieser Versandversuch ist nicht oder noch nicht klärbar.');
            $resend=$parent['status_code']==='submitted'?$this->resendSubmission($actor,$tenant,$tender):null;
            if($parent['status_code']!=='approval'&&!($resend&&(int)$resend['id']===(int)$row['submission_id']&&(int)$resend['approval_id']===(int)$row['approval_id'])&&!($parent['status_code']==='not_offered'&&(new TenantTenderParticipation($this->pdo))->record($tenant,$tender,(int)$row['approval_id'])))throw new PermissionConflict('Ausschreibungsstand wurde inzwischen geändert.');
            $status=$resolution==='confirmed_sent'?'sent':'failed';
            if($resolution==='confirmed_failed'){
                // The reconciled attempt is the authority; never revoke another attempt's link.
                $s=$this->pdo->prepare('UPDATE tenant_tender_public_links SET revoked_by=?,revoke_reason=?,revoked_at=UTC_TIMESTAMP(6) WHERE tenant_id=? AND tender_id=? AND approval_id=? AND created_by=? AND request_key=? AND revoked_at IS NULL');
                $s->execute([$actor,mb_substr('Mailversand als nicht versendet bestätigt: '.$reason,0,1000),$tenant,$tender,(int)$row['approval_id'],(int)$row['actor_id'],TenantTenderPublicLink::deliveryKey($row['request_key'])]);
            }

            $submission=$resolution==='confirmed_sent'?$this->completeSubmission($row,$actor):$row['submission_id'];
            $s=$this->pdo->prepare('UPDATE tenant_tender_deliveries SET status=?,submission_id=?,reconciled_by=?,reconciliation=?,reconciliation_reason=?,reconciliation_request_key=?,reconciliation_payload_hash=?,reconciled_at=NOW(6),completed_at=NOW(6) WHERE id=?');
            $s->execute([$status,$submission,$actor,$resolution,$reason,$key,$payload,$delivery]);$this->pdo->commit();return $status;
        }catch(\Throwable $error){if($this->pdo->inTransaction())$this->pdo->rollBack();throw $error;}
    }

    private function completeSubmission(array $delivery,int $actor): int
    {
        $tenant=(int)$delivery['tenant_id'];$tender=(int)$delivery['tender_id'];$key=(string)($delivery['reconciliation_request_key']?:$delivery['request_key']);
        if(!empty($delivery['submission_id'])){
            $submission=$this->resendSubmission($actor,$tenant,$tender);
            // A participation stop during transport must retain real delivery evidence.
            if(!$submission){
                $parent=(new TenantTenderDocuments($this->pdo,$this->root))->authorize($actor,$tenant,$tender);
                if($parent['status_code']==='not_offered'&&(new TenantTenderParticipation($this->pdo))->record($tenant,$tender,(int)$delivery['approval_id'])){
                    $s=$this->pdo->prepare('SELECT s.id,s.approval_id FROM tenant_tender_submissions s LEFT JOIN tenant_tender_submission_withdrawals w ON w.submission_id=s.id WHERE s.id=? AND s.tenant_id=? AND s.tender_id=? AND w.id IS NULL');
                    $s->execute([(int)$delivery['submission_id'],$tenant,$tender]);$submission=$s->fetch(PDO::FETCH_ASSOC)?:null;
                }
            }
            if(!$submission||(int)$submission['id']!==(int)$delivery['submission_id']||(int)$submission['approval_id']!==(int)$delivery['approval_id'])throw new PermissionConflict('Abgabenachweis wurde inzwischen geändert.');
            return (int)$submission['id'];
        }
        $s=$this->pdo->prepare('SELECT s.id FROM tenant_tender_submissions s LEFT JOIN tenant_tender_submission_withdrawals w ON w.submission_id=s.id WHERE s.tenant_id=? AND s.tender_id=? AND s.approval_id=? AND w.id IS NULL LIMIT 1 FOR UPDATE');$s->execute([$tenant,$tender,(int)$delivery['approval_id']]);if($s->fetchColumn())throw new PermissionConflict('Für die Ausschreibung besteht bereits ein aktiver Abgabenachweis.');
        $parent=$this->pdo->prepare('SELECT status_code FROM tenders WHERE tenant_id=? AND id=? FOR UPDATE');$parent->execute([$tenant,$tender]);$parentStatus=$parent->fetchColumn();
        $stopped=$parentStatus==='not_offered'&&(new TenantTenderParticipation($this->pdo))->record($tenant,$tender,(int)$delivery['approval_id']);
        if(!$stopped&&$parentStatus!=='approval')throw new PermissionConflict('Freigabestand wurde inzwischen geändert.');
        $reference='WeConnect E-Mail-Versand #'.(int)$delivery['id'];$note='Ergebnisdokumente per E-Mail versendet. Betreff: '.(string)$delivery['subject'];
        $payload=hash('sha256',json_encode([$tender,(int)$delivery['approval_id'],'email',(string)$delivery['recipient'],$reference,$note],JSON_THROW_ON_ERROR));
        $s=$this->pdo->prepare('INSERT INTO tenant_tender_submissions(tenant_id,tender_id,approval_id,submitted_by,request_key,payload_hash,channel,destination,external_reference,note,submitted_at,package_sha256) VALUES(?,?,?,?,?,? ,\'email\',?,?,?,?,?)');
        $s->execute([$tenant,$tender,(int)$delivery['approval_id'],$actor,$key,$payload,(string)$delivery['recipient'],$reference,$note,date('Y-m-d H:i:s'),(string)$delivery['package_sha256']]);
        $s=$this->pdo->prepare('SELECT id FROM tenant_tender_submissions WHERE tenant_id=? AND submitted_by=? AND request_key=?');$s->execute([$tenant,$actor,$key]);$submission=(int)$s->fetchColumn();if(!$submission)throw new \RuntimeException('Abgabenachweis konnte nicht verifiziert werden.');
        if($stopped)return $submission;
        $s=$this->pdo->prepare("UPDATE tenders SET status_code='submitted',updated_by=?,updated_at=NOW() WHERE tenant_id=? AND id=? AND status_code='approval'");$s->execute([$actor,$tenant,$tender]);if($s->rowCount()!==1)throw new PermissionConflict('Freigabestand wurde inzwischen geändert.');
        return $submission;
    }
}
