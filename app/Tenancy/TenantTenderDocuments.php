<?php
declare(strict_types=1);
namespace App\Tenancy;

use PDO;
use DomainException;
use InvalidArgumentException;

final class TenantTenderDocuments
{
    public const LIMIT=64*1024*1024;
    public const REPLY_UPLOAD_LIMIT=20*1024*1024;
    private array $createdFiles=[];
    public function __construct(private PDO $pdo,private string $root) {}
    public function authorize(int $actor,int $tenant,int $tender,bool $write=false): array
    {
        $row=$this->authorizeAccess($actor,$tenant,$tender,$write);
        if($write&&TenantTenderWorkspace::workflowLocked((string)$row['status_code']))throw new DomainException('Dokumentstand ist durch Freigabe, Abgabe oder Ergebnis geschützt.');
        return $row;
    }
    /** Append-only Graph import: the same live write rights, without changing a protected stand. */
    public function authorizeMailAppend(int $actor,int $tenant,int $tender): array
    {
        return $this->authorizeAccess($actor,$tenant,$tender,true);
    }
    private function authorizeAccess(int $actor,int $tenant,int $tender,bool $write): array
    {
        $workspace=new TenantTenderWorkspace($this->pdo);
        $row=$workspace->find($actor,$tenant,$tender,$write);
        $filter=TenantScopeReadFilter::forUser($actor,$tenant,'tenders.documents','',$write?3:2);
        $s=$this->pdo->prepare('SELECT '.$filter['where']);$s->execute($filter['params']);
        if(!$s->fetchColumn())throw new DomainException('Kein Dokumentrecht für diese Ausschreibung.');
        if($write){
            $workspace->requireWrite($actor,$tenant);
        }
        return $row;
    }
    public function listing(int $actor,int $tenant,int $tender,bool $includeSupplements=true): array
    {
        $this->authorize($actor,$tenant,$tender);
        $s=$this->pdo->prepare('SELECT id,original_name,document_group,size_bytes,version_no,created_at,note,(SELECT previous_document_id FROM tenant_tender_document_versions v WHERE v.document_id=tender_documents.id) AS previous_id,(SELECT document_id FROM tenant_tender_document_versions v WHERE v.previous_document_id=tender_documents.id) AS successor_id FROM tender_documents WHERE tender_id=? AND NOT EXISTS(SELECT 1 FROM tenant_tender_document_removals removed WHERE removed.document_id=tender_documents.id)'.($includeSupplements?'':' AND '.self::excludeSupplementsSql('tender_documents')).' ORDER BY id DESC');$s->execute([$tender]);return $s->fetchAll(PDO::FETCH_ASSOC);
    }
    /** Administrative display only. Never merge these rows into an operative document selection. */
    public function hiddenListing(int $actor,int $tenant,int $tender): array
    {
        $this->authorize($actor,$tenant,$tender);
        $s=$this->pdo->prepare('SELECT d.id,d.original_name,d.document_group,d.size_bytes,d.version_no,d.created_at,d.note,NULL AS previous_id,NULL AS successor_id,1 AS is_hidden
            FROM tender_documents d JOIN tenant_tender_document_removals r ON r.document_id=d.id AND r.tender_id=d.tender_id AND r.tenant_id=?
            WHERE d.tender_id=? AND EXISTS(SELECT 1 FROM users u WHERE u.id=? AND '.\App\Auth\SysadminAccess::USER_SQL.') ORDER BY d.id DESC');
        $s->execute([$tenant,$tender,$actor]);return $s->fetchAll(PDO::FETCH_ASSOC);
    }
    /** Permanent append-only classification from the atomic import receipt; no schema migration. */
    public static function excludeSupplementsSql(string $alias): string
    {
        if(!preg_match('/^[a-zA-Z_][a-zA-Z0-9_]*$/D',$alias))throw new \InvalidArgumentException('Invalid document alias.');
        return "NOT EXISTS(SELECT 1 FROM tender_activity_log mail_supplement WHERE mail_supplement.tender_id=$alias.tender_id AND mail_supplement.event_type IN ('result_mail.assigned','original_mail.assigned') AND JSON_EXTRACT(mail_supplement.metadata_json,'$.supplemental')=true AND JSON_EXTRACT(mail_supplement.metadata_json,'$.document_id')=$alias.id)";
    }
    public function contentCheck(int $actor,int $tenant,int $tender): array
    {
        $ownsTransaction=!$this->pdo->inTransaction();
        if($ownsTransaction){$this->pdo->exec('SET TRANSACTION ISOLATION LEVEL SERIALIZABLE');$this->pdo->beginTransaction();}
        try{
            $this->authorize($actor,$tenant,$tender);
            $check=\App\Services\TenderDocumentContentGuard::inspectExisting($this->pdo,$this->root,$tender);
            if($ownsTransaction)$this->pdo->commit();return $check;
        }catch(\Throwable $error){if($ownsTransaction&&$this->pdo->inTransaction())$this->pdo->rollBack();throw $error;}
    }
    public function requireDistinctContents(int $actor,int $tenant,int $tender): void
    {
        $check=$this->contentCheck($actor,$tenant,$tender);
        if($check['blockers'])throw new DomainException(implode(' ',$check['blockers']));
    }
    public function store(int $actor,int $tenant,int $tender,string $expected,string $request,string $name,string $group,string $bytes,int $previous=0,string $versionExpected=''): int
    {
        return $this->persist($actor,$tenant,$tender,$expected,$request,$name,$group,$bytes,$previous,$versionExpected,true);
    }
    /** Restore the existing multi-file form as one atomic, replay-safe upload. */
    public function storeBatch(int $actor,int $tenant,int $tender,string $expected,string $request,string $group,array $files,string $note): array
    {
        if(!preg_match('/^[a-f0-9]{32}$/D',$request)||!$files||count($files)>20||mb_strlen($note)>10000||!mb_check_encoding($note,'UTF-8'))throw new InvalidArgumentException('Bitte 1 bis 20 Dateien und eine Notiz mit maximal 10000 Zeichen übermitteln.');
        $manifest=[];$total=0;
        foreach($files as $file){
            if(!is_array($file)||!is_string($file['name']??null)||!is_string($file['bytes']??null))throw new InvalidArgumentException('Ungültiger Upload.');
            $total+=strlen($file['bytes']);
            if($total>64*1024*1024)throw new InvalidArgumentException('Die ausgewählten Dateien dürfen zusammen maximal 64 MiB groß sein.');
            $manifest[]=[$file['name'],hash('sha256',$file['bytes'])];
        }
        $payload=hash('sha256',json_encode([$expected,$group,$note,$manifest],JSON_THROW_ON_ERROR));
        $this->pdo->exec('SET TRANSACTION ISOLATION LEVEL SERIALIZABLE');$this->pdo->beginTransaction();
        try{
            $this->authorize($actor,$tenant,$tender,true);
            $s=$this->pdo->prepare("SELECT metadata_json FROM tender_activity_log WHERE tender_id=? AND actor_user_id=? AND event_type='documents.uploaded' ORDER BY id DESC");$s->execute([$tender,$actor]);
            foreach($s->fetchAll(PDO::FETCH_COLUMN) as $json){
                $prior=json_decode($json,true);
                if(($prior['request']??null)===$request){
                    if(($prior['tenant']??null)!==$tenant||($prior['payload']??null)!==$payload)throw new PermissionConflict('Dieses Uploadformular wurde bereits anders verwendet.');
                    $this->pdo->commit();return $prior['document_ids'];
                }
            }
            $ids=[];
            foreach(array_values($files) as $index=>$file){
                $key=substr(hash('sha256','tender-document-batch:'.$request.':'.$index),0,32);
                $id=$this->persist($actor,$tenant,$tender,$expected,$key,$file['name'],$group,$file['bytes'],0,'',false);
                $this->pdo->prepare('UPDATE tender_documents SET note=? WHERE id=? AND tender_id=?')->execute([$note,$id,$tender]);$ids[]=$id;
            }
            $metadata=json_encode(['tenant'=>$tenant,'request'=>$request,'payload'=>$payload,'document_ids'=>$ids],JSON_THROW_ON_ERROR);
            $this->pdo->prepare('INSERT INTO tender_activity_log(tender_id,actor_user_id,event_type,message,metadata_json,created_at) VALUES(?,?,?,?,?,NOW())')->execute([$tender,$actor,'documents.uploaded',count($ids).' Dokument(e) hochgeladen',$metadata]);
            $this->pdo->commit();return $ids;
        }catch(\Throwable $error){if($this->pdo->inTransaction())$this->pdo->rollBack();$this->cleanupUnreferencedUploads();throw $error;}
    }
    /** Customer library import preserves ordinary original-upload permissions and workflow locks. */
    public function storeCustomerOriginal(int $actor,int $tenant,int $tender,string $expected,string $request,string $name,string $bytes): int
    {
        if(!$this->pdo->inTransaction())throw new \LogicException('Customer original import requires a transaction.');
        return $this->persist($actor,$tenant,$tender,$expected,$request,$name,'original',$bytes,0,'',false);
    }
    /** Caller owns commit/rollback and must run cleanupUnreferencedUploads after rollback. */
    public function storeReplyUpload(int $actor,int $tenant,int $tender,string $expected,string $request,string $name,string $bytes): int
    {
        if(!$this->pdo->inTransaction())throw new \LogicException('Reply upload requires a transaction.');
        return $this->persist($actor,$tenant,$tender,$expected,$request,$name,'request',$bytes,0,'',false);
    }
    /** Caller owns the transaction and rollback cleanup; only the Graph-import service uses this. */
    public function storeResultMailUpload(int $actor,int $tenant,int $tender,string $expected,string $request,string $name,string $bytes,string $group='final'): int
    {
        if(!in_array($group,['original','final'],true))throw new \InvalidArgumentException('Ungültige Mail-Dokumentgruppe.');
        if(!$this->pdo->inTransaction())throw new \LogicException('Mail import requires a transaction.');
        \App\Services\WeMailTenderSource::validateMime($bytes);
        return $this->persist($actor,$tenant,$tender,$expected,$request,$name,$group,$bytes,0,'',false,true);
    }
    public function cleanupUnreferencedUploads(): void
    {
        if($this->pdo->inTransaction())throw new \LogicException('Rollback must precede file cleanup.');
        foreach($this->createdFiles as $path=>$relative){
            // A commit acknowledgement may fail after commit; preserve referenced files.
            try{$s=$this->pdo->prepare('SELECT COUNT(*) FROM tender_documents WHERE storage_path=?');$s->execute([$relative]);if(!(int)$s->fetchColumn()&&is_file($path))unlink($path);}catch(\Throwable){}
        }
        $this->createdFiles=[];
    }
    private function persist(int $actor,int $tenant,int $tender,string $expected,string $request,string $name,string $group,string $bytes,int $previous,string $versionExpected,bool $ownTransaction,bool $resultMail=false): int
    {
        if(!preg_match('/^[a-f0-9]{32}$/D',$request)||!in_array($group,['original','request','working','final','archive'],true))throw new InvalidArgumentException('Ungültiger Uploadbezug.');
        if($bytes===''||strlen($bytes)>self::LIMIT)throw new InvalidArgumentException('Dateien müssen 1 Byte bis 64 MiB groß sein.');
        $name=\App\Services\UploadFilename::normalize($name);
        $mime=$resultMail?'message/rfc822':(new \finfo(FILEINFO_MIME_TYPE))->buffer($bytes);
        if(!$resultMail&&!in_array($mime,['application/pdf','image/jpeg','image/png','image/webp','text/plain','text/csv','application/zip','application/vnd.openxmlformats-officedocument.wordprocessingml.document','application/vnd.openxmlformats-officedocument.spreadsheetml.sheet','application/msword','application/vnd.ms-excel'],true))throw new InvalidArgumentException('Dateityp ist nicht zugelassen.');
        if($previous<0)throw new InvalidArgumentException('Ungültige Vorversion.');
        $hash=hash('sha256',$bytes);$payloadData=[$tender,$expected,$name,$group,$hash];if($previous)$payloadData[]=[$previous,$versionExpected];
        $payload=hash('sha256',json_encode($payloadData,JSON_THROW_ON_ERROR));$created=null;
        if($ownTransaction){$this->pdo->exec('SET TRANSACTION ISOLATION LEVEL SERIALIZABLE');$this->pdo->beginTransaction();}
        try{
            $row=$resultMail?$this->authorizeMailAppend($actor,$tenant,$tender):$this->authorize($actor,$tenant,$tender,true);
            $supplemental=$resultMail&&TenantTenderWorkspace::workflowLocked((string)$row['status_code']);
            $s=$this->pdo->prepare('SELECT document_id,payload_hash FROM tenant_tender_document_writes WHERE tenant_id=? AND actor_id=? AND request_key=? FOR UPDATE');$s->execute([$tenant,$actor,$request]);$prior=$s->fetch(PDO::FETCH_ASSOC);
            if($prior){if(!hash_equals($prior['payload_hash'],$payload))throw new PermissionConflict('Dieses Uploadformular wurde bereits anders verwendet.');if($ownTransaction)$this->pdo->commit();return (int)$prior['document_id'];}
            if(!hash_equals(TenantTenderWorkspace::version($row),$expected))throw new PermissionConflict('Die Ausschreibung wurde geändert. Bitte neu laden.');
            $nextVersion=1;$rootDocument=0;
            if($previous){
                $predecessor=$this->removable($tenant,$tender,$previous,true);
                if(!hash_equals(hash('sha256',json_encode([$row,$predecessor],JSON_THROW_ON_ERROR)),$versionExpected))throw new PermissionConflict('Die Vorversion wurde inzwischen geändert. Bitte neu laden.');
                if($predecessor['document_group']!==$group)throw new DomainException('Eine neue Version muss in derselben Dokumentgruppe bleiben.');
                $s=$this->pdo->prepare('SELECT root_document_id FROM tenant_tender_document_versions WHERE document_id=? AND tenant_id=? AND tender_id=?');$s->execute([$previous,$tenant,$tender]);
                $rootDocument=(int)($s->fetchColumn()?:$previous);$nextVersion=(int)$predecessor['version_no']+1;
                if($nextVersion>10000)throw new DomainException('Versionsgrenze erreicht.');
            }
            if(!$supplemental)\App\Services\TenderDocumentContentGuard::assertDistinct($this->pdo,$this->root,$tender,$group,$hash,true);
            $relative=$tender.'/'.bin2hex(random_bytes(24)).'.bin';
            $directory=$this->directory($tender,true);$created=$directory.'/'.basename($relative);
            $handle=fopen($created,'xb');if(!$handle)throw new \RuntimeException('Datei konnte nicht angelegt werden.');
            $this->createdFiles[$created]=$relative;
            try{if(fwrite($handle,$bytes)!==strlen($bytes)||!fflush($handle))throw new \RuntimeException('Datei konnte nicht vollständig gespeichert werden.');}finally{fclose($handle);}chmod($created,0440);
            $s=$this->pdo->prepare('INSERT INTO tender_documents(tender_id,document_group,original_name,storage_path,mime_type,size_bytes,version_no,uploaded_by,created_at) VALUES(?,?,?,?,?,?,?,?,NOW())');$s->execute([$tender,$group,$name,$relative,$mime,strlen($bytes),$nextVersion,$actor]);
            $s=$this->pdo->prepare('SELECT id FROM tender_documents WHERE tender_id=? AND storage_path=?');$s->execute([$tender,$relative]);$id=(int)$s->fetchColumn();
            $s=$this->pdo->prepare('INSERT INTO tenant_tender_document_writes(tenant_id,tender_id,document_id,actor_id,request_key,payload_hash,sha256) VALUES(?,?,?,?,?,?,?)');$s->execute([$tenant,$tender,$id,$actor,$request,$payload,$hash]);
            if($previous){$s=$this->pdo->prepare('INSERT INTO tenant_tender_document_versions(document_id,tenant_id,tender_id,previous_document_id,root_document_id,version_no) VALUES(?,?,?,?,?,?)');$s->execute([$id,$tenant,$tender,$previous,$rootDocument,$nextVersion]);}
            if($ownTransaction)$this->pdo->commit();return $id;
        }catch(\Throwable $error){
            if($ownTransaction){if($this->pdo->inTransaction())$this->pdo->rollBack();$this->cleanupUnreferencedUploads();}
            throw $error;
        }
    }
    /** Verified attachment metadata under the caller's atomic message transaction. */
    public function attachmentSnapshot(int $actor,int $tenant,int $tender,int $document): array
    {
        if(!$this->pdo->inTransaction())throw new \LogicException('Attachment snapshot requires a transaction.');
        $this->authorize($actor,$tenant,$tender);
        $s=$this->pdo->prepare('SELECT d.*,w.sha256 FROM tender_documents d JOIN tenant_tender_document_writes w ON w.document_id=d.id AND w.tenant_id=? AND w.tender_id=d.tender_id WHERE d.id=? AND d.tender_id=? AND NOT EXISTS(SELECT 1 FROM tenant_tender_document_removals r WHERE r.document_id=d.id)');$s->execute([$tenant,$document,$tender]);$row=$s->fetch(PDO::FETCH_ASSOC);
        if(!$row)throw new DomainException('Dokumentstand ist nicht als Antwortanhang verfügbar.');
        $this->readBytes($tender,$row);
        return ['document_id'=>$document,'sha256'=>$row['sha256']];
    }
    public function download(int $actor,int $tenant,int $tender,int $document): array
    {
        $this->pdo->exec('SET TRANSACTION ISOLATION LEVEL SERIALIZABLE');$this->pdo->beginTransaction();
        try{
            $this->authorize($actor,$tenant,$tender);
            $s=$this->pdo->prepare('SELECT d.*,w.sha256 FROM tender_documents d LEFT JOIN tenant_tender_document_writes w ON w.document_id=d.id AND w.tenant_id=? AND w.tender_id=d.tender_id WHERE d.id=? AND d.tender_id=? AND (NOT EXISTS(SELECT 1 FROM tenant_tender_document_removals removed WHERE removed.document_id=d.id) OR EXISTS(SELECT 1 FROM users u WHERE u.id=? AND '.\App\Auth\SysadminAccess::USER_SQL.'))');$s->execute([$tenant,$document,$tender,$actor]);$row=$s->fetch(PDO::FETCH_ASSOC);
            if(!$row)throw new DomainException('Dokument nicht verfügbar.');
            $bytes=$this->readBytes($tender,$row);
            $this->pdo->commit();return ['name'=>\App\Services\UploadFilename::normalize($row['original_name']),'bytes'=>$bytes];
        }catch(\Throwable $error){if($this->pdo->inTransaction())$this->pdo->rollBack();throw $error;}
    }
    /** One authorized snapshot; a defective file aborts the complete archive. */
    public function groupDownload(int $actor,int $tenant,int $tender,string $group,bool $currentOnly=false,?array $selectedIds=null): array
    {
        if(!in_array($group,['original','request','working','final','archive'],true))throw new InvalidArgumentException('Ungültige Dokumentgruppe.');
        if(!class_exists(\ZipArchive::class))throw new DomainException('ZIP-Download ist auf diesem Server nicht verfügbar.');
        $temporary=null;$zip=null;$open=false;
        $ownsTransaction=!$this->pdo->inTransaction();
        if($ownsTransaction){$this->pdo->exec('SET TRANSACTION ISOLATION LEVEL SERIALIZABLE');$this->pdo->beginTransaction();}
        try{
            $this->authorize($actor,$tenant,$tender);
            $s=$this->pdo->prepare('SELECT d.*,w.sha256 FROM tender_documents d LEFT JOIN tenant_tender_document_writes w ON w.document_id=d.id AND w.tenant_id=? AND w.tender_id=d.tender_id WHERE d.tender_id=? AND d.document_group=? AND NOT EXISTS(SELECT 1 FROM tenant_tender_document_removals removed WHERE removed.document_id=d.id)'.($currentOnly?' AND NOT EXISTS(SELECT 1 FROM tenant_tender_document_versions v WHERE v.previous_document_id=d.id) AND '.self::excludeSupplementsSql('d'):'').' ORDER BY d.id LIMIT 101');
            $s->execute([$tenant,$tender,$group]);$rows=$s->fetchAll(PDO::FETCH_ASSOC);
            if($selectedIds!==null){
                foreach($selectedIds as $selectedId)if(!is_int($selectedId)||$selectedId<1)throw new InvalidArgumentException('Ungültige Dateiauswahl.');
                if(array_diff($selectedIds,array_map('intval',array_column($rows,'id'))))throw new PermissionConflict('Ausgewählte Datei ist nicht im aktuellen Dokumentstand verfügbar.');
                $rows=array_values(array_filter($rows,static fn(array $row):bool=>in_array((int)$row['id'],$selectedIds,true)));
            }
            if(!$rows)throw new DomainException('Diese Dokumentgruppe ist leer.');
            if(count($rows)>100||array_sum(array_column($rows,'size_bytes'))>32*1024*1024)throw new DomainException('ZIP-Grenze überschritten: maximal 100 Dateien und 32 MiB. Bitte einzeln herunterladen.');
            $temporary=tempnam(sys_get_temp_dir(),'tender-zip-');
            if($temporary===false)throw new \RuntimeException('ZIP-Zwischenspeicher nicht verfügbar.');
            chmod($temporary,0600);$zip=new \ZipArchive();
            if($zip->open($temporary,\ZipArchive::OVERWRITE)!==true)throw new \RuntimeException('ZIP konnte nicht angelegt werden.');$open=true;
            foreach($rows as $row){
                $bytes=$this->readBytes($tender,$row);
                // Document IDs preserve duplicate original filenames without overwriting entries.
                $name=$row['id'].'_'.\App\Services\UploadFilename::normalize($row['original_name']);
                if(!$zip->addFromString($name,$bytes))throw new \RuntimeException('ZIP-Datei konnte nicht hinzugefügt werden.');
            }
            if(!$zip->close())throw new \RuntimeException('ZIP konnte nicht abgeschlossen werden.');$open=false;
            $bytes=file_get_contents($temporary,false,null,0,33*1024*1024+1);
            if($bytes===false||strlen($bytes)>33*1024*1024)throw new DomainException('ZIP-Ausgabe überschreitet die zulässige Größe.');
            if($ownsTransaction)$this->pdo->commit();return ['name'=>'ausschreibung-'.$tender.'-'.$group.'.zip','bytes'=>$bytes];
        }catch(\Throwable $error){if($ownsTransaction&&$this->pdo->inTransaction())$this->pdo->rollBack();throw $error;}
        finally{if($open&&$zip!==null)$zip->close();if(is_string($temporary)&&is_file($temporary))unlink($temporary);}
    }
    public function removalVersion(int $actor,int $tenant,int $tender,int $document): string
    {
        $parent=$this->authorize($actor,$tenant,$tender,true);
        $row=$this->removable($tenant,$tender,$document);
        return hash('sha256',json_encode([$parent,$row],JSON_THROW_ON_ERROR));
    }
    public function versionContext(int $actor,int $tenant,int $tender,int $document): array
    {
        $parent=$this->authorize($actor,$tenant,$tender,true);$row=$this->removable($tenant,$tender,$document,true);
        return ['document'=>$row,'expected'=>hash('sha256',json_encode([$parent,$row],JSON_THROW_ON_ERROR))];
    }
    private function removable(int $tenant,int $tender,int $document,bool $forVersion=false): array
    {
        $s=$this->pdo->prepare('SELECT d.*,w.sha256 FROM tender_documents d JOIN tenant_tender_document_writes w ON w.document_id=d.id AND w.tenant_id=? AND w.tender_id=d.tender_id WHERE d.tender_id=? AND d.id=? AND NOT EXISTS(SELECT 1 FROM tenant_tender_document_removals r WHERE r.document_id=d.id)');
        $s->execute([$tenant,$tender,$document]);$row=$s->fetch(PDO::FETCH_ASSOC);
        if(!$row||$row['document_group']==='archive'||!empty($row['source_message_attachment_id']))throw new DomainException('Dieser Dokumentstand kann hier nicht entfernt werden.');
        $s=$this->pdo->prepare('SELECT 1 FROM tenant_tender_document_versions WHERE previous_document_id=?'.($forVersion?'':' OR document_id=?').' LIMIT 1');$s->execute($forVersion?[$document]:[$document,$document]);
        if($s->fetchColumn())throw new DomainException($forVersion?'Es gibt bereits eine neuere Version. Bitte diese öffnen.':'Dokumente einer Versionsfolge können hier nicht entfernt werden.');
        // Removal keeps the document, bytes and every historical approval manifest intact.
        // Versioning still cannot replace a document that has already been approved.
        if($forVersion&&$row['document_group']==='final'&&\App\Core\DatabaseSchema::tableExists($this->pdo,'tenant_tender_approvals')){
            $s=$this->pdo->prepare('SELECT document_manifest FROM tenant_tender_approvals WHERE tenant_id=? AND tender_id=?');$s->execute([$tenant,$tender]);
            foreach($s->fetchAll(PDO::FETCH_COLUMN) as $json){
                $manifest=json_decode($json,true,512,JSON_THROW_ON_ERROR);
                if(!is_array($manifest))throw new DomainException('Freigabebezug konnte nicht geprüft werden.');
                foreach($manifest as $entry)if((int)($entry['document_id']??0)===$document)throw new DomainException('Das Ergebnisdokument ist bereits Bestandteil einer Freigabe und bleibt geschützt.');
            }
        }
        // Never detach references or silently delete related reply attachments/notes.
        foreach(['tenant_tender_reply_documents'=>'document_id','tender_price_request_documents'=>'document_id','tender_price_request_message_attachments'=>'tender_document_id','tender_notes'=>'document_id'] as $table=>$column){
            $s=$this->pdo->prepare('SELECT 1 FROM '.$table.' WHERE '.$column.'=? LIMIT 1');$s->execute([$document]);
            if($s->fetchColumn())throw new DomainException('Das Dokument wird bereits in einem Fachablauf verwendet.');
        }
        return $row;
    }
    public function remove(int $actor,int $tenant,int $tender,int $document,string $expected,string $request): void
    {
        if(!preg_match('/^[a-f0-9]{32}$/D',$request)||!preg_match('/^[a-f0-9]{64}$/D',$expected))throw new InvalidArgumentException('Ungültiger Entfernungsbezug.');
        $this->pdo->exec('SET TRANSACTION ISOLATION LEVEL SERIALIZABLE');$this->pdo->beginTransaction();
        try{
            $parent=$this->authorize($actor,$tenant,$tender,true);
            $s=$this->pdo->prepare('SELECT document_id,tender_id,expected_version FROM tenant_tender_document_removals WHERE tenant_id=? AND actor_id=? AND request_key=? FOR UPDATE');$s->execute([$tenant,$actor,$request]);$prior=$s->fetch(PDO::FETCH_ASSOC);
            if($prior){if((int)$prior['document_id']!==$document||(int)$prior['tender_id']!==$tender||!hash_equals($prior['expected_version'],$expected))throw new PermissionConflict('Dieses Formular wurde bereits anders verwendet.');$this->pdo->commit();return;}
            $row=$this->removable($tenant,$tender,$document);
            if(!hash_equals(hash('sha256',json_encode([$parent,$row],JSON_THROW_ON_ERROR)),$expected))throw new PermissionConflict('Ausschreibung oder Dokument wurde geändert. Bitte neu laden.');
            $s=$this->pdo->prepare('INSERT INTO tenant_tender_document_removals(document_id,tenant_id,tender_id,actor_id,request_key,expected_version,document_snapshot) VALUES(?,?,?,?,?,?,?)');
            $s->execute([$document,$tenant,$tender,$actor,$request,$expected,json_encode($row,JSON_THROW_ON_ERROR)]);
            $this->pdo->commit();
        }catch(\Throwable $error){if($this->pdo->inTransaction())$this->pdo->rollBack();throw $error;}
    }
    private function readBytes(int $tender,array $row): string
    {
            $relative=(string)$row['storage_path'];
            if(!preg_match('~\A'.$tender.'/[^/\\\\\x00]+\z~D',$relative)||in_array(basename($relative),['.','..'],true))throw new DomainException('Ungültige Dateizuordnung.');
            $path=$this->directory($tender,false).'/'.basename($relative);
            if(is_link($path)||!is_file($path)||realpath($path)!==$path)throw new DomainException('Datei nicht verfügbar.');
            $size=(int)$row['size_bytes'];if($size<1||$size>self::LIMIT||filesize($path)!==$size)throw new DomainException('Dateigröße ist ungültig.');
            $handle=fopen($path,'rb');if(!$handle)throw new DomainException('Datei nicht lesbar.');
            try{$bytes=stream_get_contents($handle,self::LIMIT+1);}finally{fclose($handle);}
            if(!is_string($bytes)||strlen($bytes)!==$size||($row['sha256']!==null&&!hash_equals($row['sha256'],hash('sha256',$bytes))))throw new DomainException('Datei wurde verändert.');
        return $bytes;
    }
    private function directory(int $tender,bool $create): string
    {
        $root=realpath($this->root);if(!$root)throw new DomainException('Projektverzeichnis fehlt.');
        foreach(['storage','tender_documents',(string)$tender] as $part){
            $root.='/'.$part;if(is_link($root))throw new DomainException('Dateiverknüpfungen sind nicht zulässig.');
            if(!is_dir($root)&&$create&&!mkdir($root,0700))throw new \RuntimeException('Dokumentenverzeichnis konnte nicht angelegt werden.');
            if(!is_dir($root)||realpath($root)!==$root)throw new DomainException('Dokumentenverzeichnis fehlt.');
        }
        return $root;
    }
}
