<?php
declare(strict_types=1);
namespace App\Tenancy;
use PDO;
use DomainException;
use InvalidArgumentException;

/** Internal price-request drafts. No delivery, public links or implicit document release. */
final class TenantTenderRequests
{
    public function __construct(private PDO $pdo,private ?string $documentRoot=null) {}
    public const ORIGINALS_REQUIRED = 'Bitte zuerst unter „2. Originale“ mindestens ein Originaldokument hochladen, um die nächsten Schritte zu bearbeiten. Die Originaldateien werden für die inhaltliche und technische Softwareanalyse benötigt.';
    public static function hasOriginalDocuments(array $documents): bool
    {
        foreach($documents as $document)if(($document['document_group']??'')==='original'&&empty($document['successor_id']))return true;
        return false;
    }
    public function originalsAvailable(int $actor, array $documents): bool
    {
        return !\App\Services\UserTenderOriginalPolicy::requiredFor($this->pdo, $actor)
            || self::hasOriginalDocuments($documents);
    }
    public function requireOriginalDocuments(int $actor,int $tenant,int $tender): void
    {
        $documents=(new TenantTenderDocuments($this->pdo,$this->documentRoot??dirname(__DIR__,2)))->listing($actor,$tenant,$tender);
        if(!$this->originalsAvailable($actor,$documents))throw new DomainException(self::ORIGINALS_REQUIRED);
    }
    public function context(int $actor,int $tenant,int $tender,bool $write=false): array
    {
        $w=new TenantTenderWorkspace($this->pdo);$row=$w->find($actor,$tenant,$tender,$write);
        if($write){$w->requireWrite($actor,$tenant);if(TenantTenderWorkspace::workflowLocked((string)$row['status_code']))throw new DomainException('Dieser Ausschreibungsstand ist geschützt.');}
        return $row;
    }
    public function people(int $actor,int $tenant,int $tender,string $query='',int $person=0): array
    {
        $this->context($actor,$tenant,$tender,true);
        if(mb_strlen($query)>120)throw new InvalidArgumentException('Suchtext zu lang.');
        $scope=TenantScopeReadFilter::forUser(0,$tenant,'tenders','candidate_');
        $where=str_replace(':candidate_actor','person.id',$scope['where']);unset($scope['params'][':candidate_actor']);
        $s=$this->pdo->prepare("SELECT person.id,person.name,person.email AS subline FROM users person WHERE $where AND CONCAT_WS(' ',person.name,person.email) LIKE :q ESCAPE '!'".($person?' AND person.id=:person':'').' ORDER BY person.name,person.id LIMIT 20');
        $s->execute($scope['params']+[':q'=>'%'.strtr(trim($query),['!'=>'!!','%'=>'!%','_'=>'!_']).'%']+($person?[':person'=>$person]:[]));return $s->fetchAll(PDO::FETCH_ASSOC);
    }
    public function listing(int $actor,int $tenant,int $tender): array
    {
        $this->context($actor,$tenant,$tender);
        $s=$this->pdo->prepare('SELECT r.id,r.reference_text,r.description,r.internal_due_at,r.status_code,u.name AS recipient_name FROM tender_price_requests r JOIN tenant_tender_request_writes w ON w.request_id=r.id AND w.tender_id=r.tender_id LEFT JOIN users u ON u.id=r.assigned_user_id WHERE w.tenant_id=? AND r.tender_id=? ORDER BY r.id DESC LIMIT 100');$s->execute([$tenant,$tender]);$rows=$s->fetchAll(PDO::FETCH_ASSOC);
        $links=$this->pdo->prepare('SELECT d.id FROM tender_price_request_documents rd JOIN tender_documents d ON d.id=rd.document_id WHERE rd.request_id=? AND d.tender_id=? ORDER BY d.id');
        foreach($rows as &$row){$links->execute([$row['id'],$tender]);$row['document_ids']=$links->fetchAll(PDO::FETCH_COLUMN);}unset($row);
        return $rows;
    }
    public function create(int $actor,int $tenant,int $tender,string $expected,string $request,int $recipient,string $title,string $description,string $due,array $documents,int $draftId=0): int
    {
        $title=trim($title);$description=trim($description);
        if(!preg_match('/^[a-f0-9]{32}$/D',$request)||$recipient<1||$title===''||mb_strlen($title)>190||mb_strlen($description)>10000||!mb_check_encoding($title.$description,'UTF-8')||preg_match('/[\x00-\x08\x0b\x0c\x0e-\x1f\x7f]/u',$title.$description))throw new InvalidArgumentException('Ungültige Preisanfrage.');
        $date=\DateTimeImmutable::createFromFormat('!Y-m-d\TH:i',$due,new \DateTimeZone('Europe/Vienna'));
        if(!$date||$date->format('Y-m-d\TH:i')!==$due)throw new InvalidArgumentException('Gültige Rückmeldefrist erforderlich.');
        if(count($documents)>100)throw new InvalidArgumentException('Maximal 100 Dokumente.');
        foreach($documents as $id)if(filter_var($id,FILTER_VALIDATE_INT)===false||(int)$id<1)throw new InvalidArgumentException('Ungültige Dokumentauswahl.');
        $documents=array_values(array_unique(array_map('intval',$documents)));sort($documents);
        if($draftId<0)throw new InvalidArgumentException('Ungültiger Entwurf.');
        $payload=hash('sha256',json_encode([$tender,$expected,$recipient,$title,$description,$due,$documents,...($draftId?[$draftId]:[])],JSON_THROW_ON_ERROR));
        $this->pdo->exec('SET TRANSACTION ISOLATION LEVEL SERIALIZABLE');$this->pdo->beginTransaction();
        try{
            $parent=$this->context($actor,$tenant,$tender,true);
            $this->requireOriginalDocuments($actor,$tenant,$tender);
            $draft=$draftId?$this->editable($actor,$tenant,$tender,$draftId):null;
            if(!$this->people($actor,$tenant,$tender,'',$recipient))throw new DomainException('Empfänger ist für diesen Mandanten nicht verfügbar.');
            if($documents||!empty($draft['row']['document_ids'])){
                $visible=(new TenantTenderDocuments($this->pdo,dirname(__DIR__,2)))->listing($actor,$tenant,$tender);
                if(array_diff($documents,array_map('intval',array_column($visible,'id'))))throw new DomainException('Ein Dokument ist für diese Ausschreibung nicht verfügbar.');
            }
            if($draftId){
                if($this->replayed($actor,$tenant,$draftId,$request,$payload)){$this->pdo->commit();return $draftId;}
                if(!hash_equals($draft['expected'],$expected))throw new PermissionConflict('Entwurf wurde geändert. Bitte neu laden.');
                $s=$this->pdo->prepare("UPDATE tender_price_requests SET reference_text=?,assigned_user_id=?,internal_due_at=?,description=?,updated_at=NOW() WHERE id=? AND tender_id=? AND status_code='draft'");
                $s->execute([$title,$recipient,$date->format('Y-m-d H:i:s'),$description,$draftId,$tender]);
                $this->pdo->prepare('DELETE FROM tender_price_request_documents WHERE request_id=?')->execute([$draftId]);
                $s=$this->pdo->prepare('INSERT INTO tender_price_request_documents(request_id,document_id) VALUES(?,?)');foreach($documents as $document)$s->execute([$draftId,$document]);
                $after=$this->editable($actor,$tenant,$tender,$draftId)['row'];
                $this->recordChange($actor,$tenant,$tender,$draftId,$request,$payload,'edit',$draft['row'],$after);
                $this->pdo->commit();return $draftId;
            }
            $s=$this->pdo->prepare('SELECT request_id,payload_hash FROM tenant_tender_request_writes WHERE tenant_id=? AND actor_id=? AND request_key=? FOR UPDATE');$s->execute([$tenant,$actor,$request]);$old=$s->fetch(PDO::FETCH_ASSOC);
            if($old){if(!hash_equals($old['payload_hash'],$payload))throw new PermissionConflict('Dieses Formular wurde bereits anders verwendet.');$this->pdo->commit();return (int)$old['request_id'];}
            if(!hash_equals(TenantTenderWorkspace::version($parent),$expected))throw new PermissionConflict('Ausschreibung wurde geändert. Bitte neu laden.');
            $token='tenant-draft-'.bin2hex(random_bytes(32));
            $s=$this->pdo->prepare("INSERT INTO tender_price_requests(tender_id,request_type,reference_text,assigned_user_id,status_code,internal_due_at,description,access_token,created_by,created_at,updated_at) VALUES(?,'price_request',?,?,'draft',?,?,?,?,NOW(),NOW())");$s->execute([$tender,$title,$recipient,$date->format('Y-m-d H:i:s'),$description,$token,$actor]);
            $s=$this->pdo->prepare('SELECT id FROM tender_price_requests WHERE tender_id=? AND access_token=?');$s->execute([$tender,$token]);$id=(int)$s->fetchColumn();
            $s=$this->pdo->prepare('INSERT INTO tender_price_request_documents(request_id,document_id) VALUES(?,?)');foreach($documents as $document)$s->execute([$id,$document]);
            $this->pdo->prepare('INSERT INTO tenant_tender_request_writes(request_id,tenant_id,tender_id,actor_id,request_key,payload_hash) VALUES(?,?,?,?,?,?)')->execute([$id,$tenant,$tender,$actor,$request,$payload]);
            $this->pdo->commit();return $id;
        }catch(\Throwable $error){if($this->pdo->inTransaction())$this->pdo->rollBack();throw $error;}
    }
    public function editable(int $actor,int $tenant,int $tender,int $id): array
    {
        $parent=$this->context($actor,$tenant,$tender,true);
        $s=$this->pdo->prepare('SELECT r.id,r.reference_text,r.assigned_user_id,r.description,r.internal_due_at,r.status_code,r.updated_at FROM tender_price_requests r JOIN tenant_tender_request_writes w ON w.request_id=r.id AND w.tender_id=r.tender_id WHERE r.id=? AND r.tender_id=? AND w.tenant_id=?');$s->execute([$id,$tender,$tenant]);$row=$s->fetch(PDO::FETCH_ASSOC);
        if(!$row||$row['status_code']!=='draft')throw new DomainException('Nur lokale, unversendete Entwürfe können geändert werden.');
        foreach(['tender_mail_log','tender_price_request_messages'] as $table){$s=$this->pdo->prepare('SELECT 1 FROM '.$table.' WHERE request_id=? LIMIT 1');$s->execute([$id]);if($s->fetchColumn())throw new DomainException('Diese Anfrage besitzt bereits Versand- oder Antwortaktivität.');}
        $s=$this->pdo->prepare('SELECT document_id FROM tender_price_request_documents WHERE request_id=? ORDER BY document_id');$s->execute([$id]);$row['document_ids']=array_map('intval',$s->fetchAll(PDO::FETCH_COLUMN));
        $s=$this->pdo->prepare('SELECT COALESCE(MAX(id),0) FROM tenant_tender_request_changes WHERE request_id=?');$s->execute([$id]);$revision=(int)$s->fetchColumn();
        return ['row'=>$row,'expected'=>hash('sha256',json_encode([$parent,$row,$revision],JSON_THROW_ON_ERROR))];
    }
    private function replayed(int $actor,int $tenant,int $id,string $key,string $payload): bool
    {
        $s=$this->pdo->prepare('SELECT request_id,payload_hash FROM tenant_tender_request_changes WHERE tenant_id=? AND actor_id=? AND request_key=? FOR UPDATE');$s->execute([$tenant,$actor,$key]);$row=$s->fetch(PDO::FETCH_ASSOC);
        if(!$row)return false;
        if((int)$row['request_id']!==$id||!hash_equals($row['payload_hash'],$payload))throw new PermissionConflict('Dieses Formular wurde bereits anders verwendet.');return true;
    }
    private function recordChange(int $actor,int $tenant,int $tender,int $id,string $key,string $payload,string $operation,array $before,array $after): void
    {
        $this->pdo->prepare('INSERT INTO tenant_tender_request_changes(tenant_id,tender_id,request_id,actor_id,request_key,payload_hash,operation,before_values,after_values) VALUES(?,?,?,?,?,?,?,?,?)')->execute([$tenant,$tender,$id,$actor,$key,$payload,$operation,json_encode($before,JSON_THROW_ON_ERROR),json_encode($after,JSON_THROW_ON_ERROR)]);
    }
    public function cancel(int $actor,int $tenant,int $tender,int $id,string $expected,string $key): void
    {
        if(!preg_match('/^[a-f0-9]{32}$/D',$key))throw new InvalidArgumentException('Ungültiges Formular.');
        $payload=hash('sha256',json_encode(['cancel',$tender,$id,$expected],JSON_THROW_ON_ERROR));
        $this->pdo->exec('SET TRANSACTION ISOLATION LEVEL SERIALIZABLE');$this->pdo->beginTransaction();
        try{
            $this->context($actor,$tenant,$tender,true);
            if($this->replayed($actor,$tenant,$id,$key,$payload)){$this->pdo->commit();return;}
            $draft=$this->editable($actor,$tenant,$tender,$id);
            if(!hash_equals($draft['expected'],$expected))throw new PermissionConflict('Entwurf wurde geändert. Bitte neu laden.');
            $this->pdo->prepare("UPDATE tender_price_requests SET status_code='cancelled',updated_at=NOW() WHERE id=? AND tender_id=? AND status_code='draft'")->execute([$id,$tender]);
            $after=$draft['row'];$after['status_code']='cancelled';
            // Keep the exact document references as part of the cancelled draft's evidence.
            $this->recordChange($actor,$tenant,$tender,$id,$key,$payload,'cancel',$draft['row'],$after);
            $this->pdo->commit();
        }catch(\Throwable $error){if($this->pdo->inTransaction())$this->pdo->rollBack();throw $error;}
    }

    public function activate(int $actor,int $tenant,int $tender,int $id,string $expected,string $key): void
    {
        if(!preg_match('/^[a-f0-9]{32}$/D',$key))throw new InvalidArgumentException('Ungültiges Formular.');
        $payload=hash('sha256',json_encode(['activate',$tender,$id,$expected],JSON_THROW_ON_ERROR));
        $this->pdo->exec('SET TRANSACTION ISOLATION LEVEL SERIALIZABLE');$this->pdo->beginTransaction();
        try{
            $this->context($actor,$tenant,$tender,true);
            if($this->replayed($actor,$tenant,$id,$key,$payload)){$this->pdo->commit();return;}
            $draft=$this->editable($actor,$tenant,$tender,$id);
            if(!hash_equals($draft['expected'],$expected))throw new PermissionConflict('Entwurf wurde geändert. Bitte neu laden.');
            $this->requireOriginalDocuments($actor,$tenant,$tender);
            $recipient=(int)$draft['row']['assigned_user_id'];
            if(!$this->people($actor,$tenant,$tender,'',$recipient))throw new DomainException('Empfänger ist nicht mehr freigegeben.');
            if($draft['row']['document_ids']){
                $documents=new TenantTenderDocuments($this->pdo,dirname(__DIR__,2));
                foreach(array_unique([$actor,$recipient]) as $reader){
                    $visible=$documents->listing($reader,$tenant,$tender);
                    if(array_diff($draft['row']['document_ids'],array_map('intval',array_column($visible,'id'))))throw new DomainException('Dokumentstände sind für Bearbeiter oder Empfänger nicht verfügbar.');
                }
            }
            $this->pdo->prepare("UPDATE tender_price_requests SET status_code='internal_open',updated_at=NOW() WHERE id=? AND tender_id=? AND status_code='draft'")->execute([$id,$tender]);
            $after=$draft['row'];$after['status_code']='internal_open';
            $this->recordChange($actor,$tenant,$tender,$id,$key,$payload,'activate',$draft['row'],$after);
            $this->pdo->commit();
        }catch(\Throwable $error){if($this->pdo->inTransaction())$this->pdo->rollBack();throw $error;}
    }
    public function withdraw(int $actor,int $tenant,int $tender,int $id,string $expected,string $key,string $reason): void
    {
        $reason=trim($reason);
        if(!preg_match('/^[a-f0-9]{32}$/D',$key)||$reason===''||mb_strlen($reason)>1000||!mb_check_encoding($reason,'UTF-8')||preg_match('/[\x00-\x08\x0b\x0c\x0e-\x1f\x7f]/u',$reason))throw new InvalidArgumentException('Begründung: 1 bis 1.000 Zeichen erforderlich.');
        $payload=hash('sha256',json_encode(['withdraw',$tender,$id,$expected,$reason],JSON_THROW_ON_ERROR));
        $this->pdo->exec('SET TRANSACTION ISOLATION LEVEL SERIALIZABLE');$this->pdo->beginTransaction();
        try{
            $this->context($actor,$tenant,$tender,true);
            $current=$this->conversation($actor,$tenant,$tender,$id);
            if($this->replayed($actor,$tenant,$id,$key,$payload)){$this->pdo->commit();return;}
            if($current['row']['status_code']!=='internal_open')throw new DomainException('Nur intern bereitgestellte offene Anfragen können zurückgezogen werden.');
            if(!hash_equals($current['expected'],$expected))throw new PermissionConflict('Anfrage oder Antworten wurden geändert. Bitte neu laden.');
            $this->pdo->prepare("UPDATE tender_price_requests SET status_code='withdrawn',updated_at=NOW() WHERE id=? AND tender_id=? AND status_code='internal_open'")->execute([$id,$tender]);
            $this->recordChange($actor,$tenant,$tender,$id,$key,$payload,'withdraw',$current['row'],['status_code'=>'withdrawn','reason'=>$reason]);
            $this->pdo->commit();
        }catch(\Throwable $error){if($this->pdo->inTransaction())$this->pdo->rollBack();throw $error;}
    }
    public function conversation(int $actor,int $tenant,int $tender,int $id,bool $forReply=false): array
    {
        $parent=$this->context($actor,$tenant,$tender,$forReply);
        $s=$this->pdo->prepare("SELECT r.id,r.reference_text,r.description,r.assigned_user_id,r.status_code,r.internal_due_at,r.updated_at,r.accepted_message_id,r.accepted_by,r.accepted_at FROM tender_price_requests r JOIN tenant_tender_request_writes w ON w.request_id=r.id AND w.tender_id=r.tender_id WHERE r.id=? AND r.tender_id=? AND w.tenant_id=? AND r.status_code IN ('internal_open','accepted','withdrawn')");$s->execute([$id,$tender,$tenant]);$row=$s->fetch(PDO::FETCH_ASSOC);
        if(!$row)throw new DomainException('Interne Anfrage nicht verfügbar.');
        if($forReply&&$row['status_code']!=='internal_open')throw new DomainException('Diese Anfrage ist abgeschlossen.');
        if($forReply&&(int)$row['assigned_user_id']!==$actor)throw new DomainException('Nur der zugeordnete Empfänger darf antworten.');
        $s=$this->pdo->prepare('SELECT m.id,m.sender_user_id,m.message_text,m.created_at,m.is_result,u.name AS sender_name FROM tender_price_request_messages m LEFT JOIN users u ON u.id=m.sender_user_id WHERE m.request_id=? ORDER BY m.id');$s->execute([$id]);$messages=$s->fetchAll(PDO::FETCH_ASSOC);
        $links=$this->pdo->prepare('SELECT a.document_id,a.sha256 FROM tenant_tender_reply_documents a JOIN tender_documents d ON d.id=a.document_id AND d.tender_id=a.tender_id WHERE a.message_id=? AND a.request_id=? AND a.tenant_id=? AND a.tender_id=? ORDER BY a.document_id');
        foreach($messages as &$message){$links->execute([$message['id'],$id,$tenant,$tender]);$message['attachments']=$links->fetchAll(PDO::FETCH_ASSOC);}unset($message);
        $s=$this->pdo->prepare('SELECT COALESCE(MAX(id),0) FROM tenant_tender_request_changes WHERE request_id=?');$s->execute([$id]);$revision=(int)$s->fetchColumn();
        $withdrawal=null;
        if($row['status_code']==='withdrawn'){
            $s=$this->pdo->prepare("SELECT JSON_UNQUOTE(JSON_EXTRACT(c.after_values,'$.reason')) AS reason,c.occurred_at,u.name AS actor_name FROM tenant_tender_request_changes c LEFT JOIN users u ON u.id=c.actor_id WHERE c.tenant_id=? AND c.tender_id=? AND c.request_id=? AND c.operation='withdraw' ORDER BY c.id DESC LIMIT 1");
            $s->execute([$tenant,$tender,$id]);$withdrawal=$s->fetch(PDO::FETCH_ASSOC)?:null;
        }
        return ['row'=>$row,'messages'=>$messages,'withdrawal'=>$withdrawal,'expected'=>hash('sha256',json_encode([$parent,$row,$messages,$revision],JSON_THROW_ON_ERROR))];
    }
    public function reply(int $actor,int $tenant,int $tender,int $id,string $expected,string $key,string $message,array $attachments=[],array $uploads=[]): void
    {
        $message=trim($message);
        if(!preg_match('/^[a-f0-9]{32}$/D',$key)||$message===''||mb_strlen($message)>10000||!mb_check_encoding($message,'UTF-8')||preg_match('/[\x00-\x08\x0b\x0c\x0e-\x1f\x7f]/u',$message))throw new InvalidArgumentException('Antwort: 1 bis 10.000 Zeichen erforderlich.');
        if(count($attachments)+count($uploads)>10)throw new InvalidArgumentException('Maximal zehn Antwortanhänge.');
        foreach($attachments as $document)if(filter_var($document,FILTER_VALIDATE_INT)===false||(int)$document<1)throw new InvalidArgumentException('Ungültiger Anhang.');
        $attachments=array_values(array_unique(array_map('intval',$attachments)));sort($attachments);
        $uploadPayload=[];$totalBytes=0;
        foreach($uploads as &$upload){
            if(!is_array($upload)||!is_string($upload['name']??null)||!is_string($upload['bytes']??null))throw new InvalidArgumentException('Ungültiger Datei-Upload.');
            $upload['name']=\App\Services\UploadFilename::normalize($upload['name']);
            $size=strlen($upload['bytes']);$totalBytes+=$size;
            if($size<1||$size>TenantTenderDocuments::REPLY_UPLOAD_LIMIT||$totalBytes>32*1024*1024)throw new InvalidArgumentException('Uploads: maximal 20 MiB je Datei und 32 MiB insgesamt.');
            $uploadPayload[]=[$upload['name'],hash('sha256',$upload['bytes'])];
        }unset($upload);
        $uploads=array_values($uploads);
        $documentService=new TenantTenderDocuments($this->pdo,$this->documentRoot??dirname(__DIR__,2));
        $payload=hash('sha256',json_encode(['reply',$tender,$id,$expected,$message,...($attachments?[$attachments]:[]),...($uploads?['uploads',$uploadPayload]:[])],JSON_THROW_ON_ERROR));
        $this->pdo->exec('SET TRANSACTION ISOLATION LEVEL SERIALIZABLE');$this->pdo->beginTransaction();
        try{
            $current=$this->conversation($actor,$tenant,$tender,$id,true);
            $snapshots=[];
            if($uploads)$documentService->authorize($actor,$tenant,$tender,true);
            foreach($attachments as $document)$snapshots[]=$documentService->attachmentSnapshot($actor,$tenant,$tender,$document);
            if($this->replayed($actor,$tenant,$id,$key,$payload)){
                foreach($uploads as $index=>$upload){
                    $s=$this->pdo->prepare('SELECT document_id FROM tenant_tender_document_writes WHERE tenant_id=? AND tender_id=? AND actor_id=? AND request_key=?');
                    $s->execute([$tenant,$tender,$actor,substr(hash('sha256','reply:'.$key.':'.$index),0,32)]);
                    $documentService->attachmentSnapshot($actor,$tenant,$tender,(int)$s->fetchColumn());
                }
                $this->pdo->commit();return;
            }
            if(!hash_equals($current['expected'],$expected))throw new PermissionConflict('Anfrage oder Gespräch wurde geändert. Bitte neu laden.');
            if($uploads){
                $parentVersion=TenantTenderWorkspace::version($this->context($actor,$tenant,$tender,true));
                foreach($uploads as $index=>$upload){
                    $document=$documentService->storeReplyUpload($actor,$tenant,$tender,$parentVersion,substr(hash('sha256','reply:'.$key.':'.$index),0,32),$upload['name'],$upload['bytes']);
                    $snapshots[]=$documentService->attachmentSnapshot($actor,$tenant,$tender,$document);
                }
            }
            $this->pdo->prepare('INSERT INTO tender_price_request_messages(request_id,sender_user_id,message_text,is_result,created_at) VALUES(?,?,?,0,NOW())')->execute([$id,$actor,$message]);
            $messageId=(int)(method_exists($this->pdo,'lastInsertIdForTable')?$this->pdo->lastInsertIdForTable('tender_price_request_messages'):$this->pdo->lastInsertId());
            if(!$messageId)throw new \RuntimeException('Antwort konnte nicht verifiziert werden.');
            $link=$this->pdo->prepare('INSERT INTO tenant_tender_reply_documents(message_id,document_id,tenant_id,tender_id,request_id,sha256) VALUES(?,?,?,?,?,?)');
            foreach($snapshots as $snapshot)$link->execute([$messageId,$snapshot['document_id'],$tenant,$tender,$id,$snapshot['sha256']]);
            $this->recordChange($actor,$tenant,$tender,$id,$key,$payload,'reply',['status'=>$current['row']['status_code']],['message_id'=>$messageId,'message_text'=>$message,'attachments'=>$snapshots]);
            $this->pdo->commit();
        }catch(\Throwable $error){if($this->pdo->inTransaction())$this->pdo->rollBack();$documentService->cleanupUnreferencedUploads();throw $error;}
    }

    public function acceptResult(int $actor,int $tenant,int $tender,int $id,int $message,string $expected,string $key): void
    {
        if($message<1||!preg_match('/^[a-f0-9]{32}$/D',$key))throw new InvalidArgumentException('Ungültiger Ergebnisbezug.');
        $payload=hash('sha256',json_encode(['accept_result',$tender,$id,$message,$expected],JSON_THROW_ON_ERROR));
        $this->pdo->exec('SET TRANSACTION ISOLATION LEVEL SERIALIZABLE');$this->pdo->beginTransaction();
        try{
            $this->context($actor,$tenant,$tender,true);
            $current=$this->conversation($actor,$tenant,$tender,$id);
            if($this->replayed($actor,$tenant,$id,$key,$payload)){$this->pdo->commit();return;}
            if($current['row']['status_code']!=='internal_open')throw new DomainException('Diese Anfrage ist bereits abgeschlossen.');
            if(!hash_equals($current['expected'],$expected))throw new PermissionConflict('Anfrage oder Antworten wurden geändert. Bitte neu laden.');
            $selected=null;foreach($current['messages'] as $candidate)if((int)$candidate['id']===$message)$selected=$candidate;
            if(!$selected||(int)$selected['sender_user_id']!==(int)$current['row']['assigned_user_id'])throw new DomainException('Diese Antwort gehört nicht zum zugeordneten Empfänger dieser Anfrage.');
            $documentService=new TenantTenderDocuments($this->pdo,$this->documentRoot??dirname(__DIR__,2));
            foreach($selected['attachments'] as $attachment){
                $snapshot=$documentService->attachmentSnapshot($actor,$tenant,$tender,(int)$attachment['document_id']);
                if(!hash_equals($attachment['sha256'],$snapshot['sha256']))throw new DomainException('Ein Antwortanhang wurde verändert.');
            }
            $this->pdo->prepare('UPDATE tender_price_request_messages SET is_result=0 WHERE request_id=?')->execute([$id]);
            $this->pdo->prepare('UPDATE tender_price_request_messages SET is_result=1 WHERE request_id=? AND id=?')->execute([$id,$message]);
            $this->pdo->prepare("UPDATE tender_price_requests SET status_code='accepted',accepted_message_id=?,accepted_by=?,accepted_at=NOW(),updated_at=NOW() WHERE id=? AND tender_id=? AND status_code='internal_open'")->execute([$message,$actor,$id,$tender]);
            $this->recordChange($actor,$tenant,$tender,$id,$key,$payload,'accept_result',$current['row'],['status_code'=>'accepted','accepted_message_id'=>$message,'accepted_by'=>$actor,'message_sha256'=>hash('sha256',$selected['message_text'])]);
            $this->pdo->commit();
        }catch(\Throwable $error){if($this->pdo->inTransaction())$this->pdo->rollBack();throw $error;}
    }

}
