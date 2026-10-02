<?php
declare(strict_types=1);
namespace App\Tenancy;

use App\Auth\SysadminAccess;
use App\Core\{DatabaseSchema,Env};
use App\Services\{MailMessage,MailTransport,SmtpMailTransport,PhpMailTransport,GraphMailTransport};
use PDO;
use DomainException;

/** Internal report delivery; never creates an approval, submission or public link. */
final class TenantTenderOverviewDelivery
{
    public function __construct(private PDO $pdo,private string $root,private ?MailTransport $transport=null) {}
    public function ready(): bool { return DatabaseSchema::tableExists($this->pdo,'tenant_tender_overview_deliveries'); }
    public function authorize(int $actor,int $tenant,int $id): void
    {
        (new TenantTenderDocuments($this->pdo,$this->root))->authorize($actor,$tenant,$id);
        (new TenantTenderWorkspace($this->pdo))->requireWrite($actor,$tenant);
    }
    public function recipients(int $actor,int $tenant,int $id): array
    {
        $this->authorize($actor,$tenant,$id);
        $s=$this->pdo->prepare("SELECT u.id,u.name,u.email AS subline FROM users u WHERE u.status='active' AND (".SysadminAccess::USER_SQL." OR EXISTS(SELECT 1 FROM user_tenant_memberships m WHERE m.user_id=u.id AND m.tenant_id=? AND m.status='active')) ORDER BY u.name,u.id");
        $s->execute([$tenant]);$rows=[];
        foreach($s->fetchAll(PDO::FETCH_ASSOC) as $row){
            if(!filter_var(trim((string)$row['subline']),FILTER_VALIDATE_EMAIL)||strlen(trim((string)$row['subline']))>254)continue;
            try{(new TenantTenderDocuments($this->pdo,$this->root))->authorize((int)$row['id'],$tenant,$id);$row['subline']=trim($row['subline']);$rows[]=$row;}catch(DomainException){}
        }
        return $rows;
    }
    public function history(int $actor,int $tenant,int $id): array
    {
        $this->authorize($actor,$tenant,$id);
        if(!$this->ready())return [];
        $s=$this->pdo->prepare('SELECT d.id,d.status,d.recipients,d.subject,d.created_at,d.completed_at,d.resolution_reason,u.name AS actor_name FROM tenant_tender_overview_deliveries d LEFT JOIN users u ON u.id=d.actor_id WHERE d.tenant_id=? AND d.tender_id=? ORDER BY d.id DESC LIMIT 30');
        $s->execute([$tenant,$id]);return $s->fetchAll(PDO::FETCH_ASSOC);
    }
    public function unresolved(int $tenant,int $id): bool
    {
        $s=$this->pdo->prepare("SELECT id FROM tenant_tender_overview_deliveries WHERE tenant_id=? AND tender_id=? AND status IN ('sending','uncertain') LIMIT 1");$s->execute([$tenant,$id]);return (bool)$s->fetchColumn();
    }
    private function prior(int $tenant,int $actor,string $key,string $payload): ?string
    {
        $s=$this->pdo->prepare('SELECT status,payload_hash FROM tenant_tender_overview_deliveries WHERE tenant_id=? AND actor_id=? AND request_key=?');$s->execute([$tenant,$actor,$key]);$row=$s->fetch(PDO::FETCH_ASSOC);
        if(!$row)return null;
        if(!hash_equals($payload,$row['payload_hash']))throw new PermissionConflict('Dieses Versandformular wurde bereits anders verwendet.');
        return $row['status'];
    }
    public function send(int $actor,int $tenant,int $id,string $key,string $expected,array $recipients,array $documents,string $subject,string $body): string
    {
        $this->authorize($actor,$tenant,$id);
        if(!$this->ready())throw new DomainException('Interner Versand ist noch nicht eingerichtet.');
        if(!$this->transport&&Env::get('APP_ENV')==='local')throw new DomainException('Externer Versand ist in der lokalen Testinstallation gesperrt.');
        $recipients=TenantTenderOverview::ids($recipients,20);$documents=TenantTenderOverview::ids($documents);
        $subject=trim($subject);$body=trim($body);
        if(!$recipients||!preg_match('/^[a-f0-9]{32}$/D',$key)||!preg_match('/^[a-f0-9]{64}$/D',$expected))throw new \InvalidArgumentException('Empfänger oder Formularbezug ungültig.');
        if($subject===''||mb_strlen($subject)>255||mb_strlen($body)>100000||preg_match('/[\r\n]/',$subject))throw new \InvalidArgumentException('Betreff oder Nachricht ungültig.');
        foreach([$subject,$body] as $value)if(!mb_check_encoding($value,'UTF-8')||preg_match('/[\x00-\x08\x0b\x0c\x0e-\x1f\x7f]/u',$value))throw new \InvalidArgumentException('Ungültiger Nachrichtentext.');
        $payload=hash('sha256',json_encode([$id,$expected,$recipients,$documents,$subject,$body],JSON_THROW_ON_ERROR));
        if(($prior=$this->prior($tenant,$actor,$key,$payload))!==null)return $prior;
        if($this->unresolved($tenant,$id))throw new PermissionConflict('Vor einem neuen Versand den ungeklärten Versandversuch prüfen.');
        $overview=new TenantTenderOverview($this->pdo,$this->root);
        $file=$overview->file($actor,$tenant,$id,$expected,$documents);
        if(strlen($file['bytes'])>20*1024*1024)throw new DomainException('Die fertige PDF überschreitet die E-Mail-Grenze von 20 MiB. Bitte weniger PDFs anhängen.');
        $this->pdo->exec('SET TRANSACTION ISOLATION LEVEL SERIALIZABLE');$this->pdo->beginTransaction();
        try{
            $this->authorize($actor,$tenant,$id);
            (new TenantTenderWorkspace($this->pdo))->find($actor,$tenant,$id,true);
            if(($prior=$this->prior($tenant,$actor,$key,$payload))!==null){$this->pdo->commit();return $prior;}
            if($this->unresolved($tenant,$id))throw new PermissionConflict('Ein interner Versandversuch ist noch ungeklärt.');
            if(!hash_equals($expected,TenantTenderOverview::version($overview->capture($actor,$tenant,$id))))throw new PermissionConflict('Die Ausschreibung wurde geändert. Bitte neu öffnen.');
            $choices=array_column($this->recipients($actor,$tenant,$id),null,'id');$emails=[];
            foreach($recipients as $recipient){if(!isset($choices[$recipient]))throw new DomainException('Ein Empfänger ist nicht mehr für diese Ausschreibung berechtigt.');$email=$choices[$recipient]['subline'];$emails[mb_strtolower($email)]=$email;}
            $content=\App\Services\TenderOverviewMessage::render($subject,$body,$file['report']);
            $subject=$content['subject'];
            $message=new MailMessage(implode(', ',array_values($emails)),$subject,$content['body'],'','','',html:true,attachments:[['name'=>$file['name'],'mime'=>'application/pdf','content'=>$file['bytes']]],format:'attachments');
            try{$prepared=TenantMailDelivery::prepare($this->pdo,$tenant,$message);}catch(\RuntimeException $error){throw new DomainException('Mailversand dieses Mandanten ist nicht verfügbar. Bitte die Maileinstellungen prüfen.',0,$error);}
            $s=$this->pdo->prepare("INSERT INTO tenant_tender_overview_deliveries(tenant_id,tender_id,actor_id,request_key,payload_hash,pdf_sha256,recipient_ids_json,recipients,subject,document_ids_json,status) VALUES(?,?,?,?,?,?,?,?,?,?,'sending')");
            $s->execute([$tenant,$id,$actor,$key,$payload,hash('sha256',$file['bytes']),json_encode($recipients),$message->to,$subject,json_encode($documents)]);
            $this->pdo->commit();
        }catch(\Throwable $error){if($this->pdo->inTransaction())$this->pdo->rollBack();throw $error;}
        try{
            $transport=$this->transport??match($prepared['transport']){'smtp'=>new SmtpMailTransport(settings:$prepared['smtp']),'microsoft_graph_system'=>new GraphMailTransport($prepared['graph_sender']),'php_mail'=>new PhpMailTransport(),default=>throw new \RuntimeException('Unbekannter Mailtransport.')};
            if(!$transport->send($prepared['message']))throw new \RuntimeException('Transport nicht bestätigt.');
            $s=$this->pdo->prepare("UPDATE tenant_tender_overview_deliveries SET status='sent',completed_at=NOW(6) WHERE tenant_id=? AND actor_id=? AND request_key=? AND status='sending'");$s->execute([$tenant,$actor,$key]);
            if($s->rowCount()!==1)throw new \RuntimeException('Versandbestätigung konnte nicht gespeichert werden.');
            return 'sent';
        }catch(\Throwable $error){
            try{$this->pdo->prepare("UPDATE tenant_tender_overview_deliveries SET status='uncertain' WHERE tenant_id=? AND actor_id=? AND request_key=? AND status='sending'")->execute([$tenant,$actor,$key]);}catch(\Throwable){}
            error_log('Tender overview delivery uncertain: '.$tenant.'/'.$id.' '.get_class($error));return 'uncertain';
        }
    }
    public function reconcile(int $actor,int $tenant,int $id,int $delivery,string $status,string $reason): void
    {
        $reason=trim($reason);
        if(!in_array($status,['sent','failed'],true)||$reason===''||mb_strlen($reason)>1000||!mb_check_encoding($reason,'UTF-8'))throw new \InvalidArgumentException('Bitte Klärung und Begründung angeben.');
        $this->pdo->exec('SET TRANSACTION ISOLATION LEVEL SERIALIZABLE');$this->pdo->beginTransaction();
        try{
            $this->authorize($actor,$tenant,$id);(new TenantTenderWorkspace($this->pdo))->find($actor,$tenant,$id,true);
            $s=$this->pdo->prepare("UPDATE tenant_tender_overview_deliveries SET status=?,resolved_by=?,resolution_reason=?,completed_at=NOW(6) WHERE tenant_id=? AND tender_id=? AND id=? AND (status='uncertain' OR (status='sending' AND created_at<DATE_SUB(NOW(),INTERVAL 15 MINUTE)))");
            $s->execute([$status,$actor,$reason,$tenant,$id,$delivery]);
            if($s->rowCount()!==1)throw new PermissionConflict('Versandversuch ist nicht oder noch nicht klärbar.');
            $this->pdo->commit();
        }catch(\Throwable $error){if($this->pdo->inTransaction())$this->pdo->rollBack();throw $error;}
    }
}
