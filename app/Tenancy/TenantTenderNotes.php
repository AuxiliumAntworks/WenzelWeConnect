<?php
declare(strict_types=1);
namespace App\Tenancy;

use App\Auth\SysadminAccess;
use App\Services\TenderNoteService;
use PDO;
use DomainException;
use InvalidArgumentException;
use Throwable;

/** Notes inherit the tender's tenant and configurable read/write scope. */
final class TenantTenderNotes
{
    public function __construct(private PDO $pdo,private string $storageRoot) {}
    public function authorize(int $actor,int $tenant,int $tender,bool $write=false): array
    {
        $workspace=new TenantTenderWorkspace($this->pdo);
        $row=$workspace->find($actor,$tenant,$tender,$write);
        if($write)$workspace->requireWrite($actor,$tenant);
        return $row;
    }
    public function note(int $actor,int $tenant,int $id,bool $write=false): array
    {
        $scope=TenantScopeReadFilter::forUser($actor,$tenant,'tenders','note_',$write?3:2);
        $s=$this->pdo->prepare('SELECT n.* FROM tender_notes n JOIN tenders t ON t.id=n.tender_id WHERE n.id=:id AND t.tenant_id=:tenant AND '.$scope['where'].' AND '.TenantTenderTrash::activeSql($this->pdo));
        $s->execute([':id'=>$id,':tenant'=>$tenant]+$scope['params']);
        return $s->fetch(PDO::FETCH_ASSOC)?:throw new DomainException('Notiz nicht verfügbar.');
    }
    public static function version(array $note): string
    {
        return hash('sha256',json_encode(array_map(static fn($key)=>(string)($note[$key]??''),['id','tender_id','document_id','status_code','body_html','updated_at']),JSON_THROW_ON_ERROR));
    }
    public function imageIds(int $actor,int $tenant,int $tender,int $note): array
    {
        $parent=$this->note($actor,$tenant,$note);
        if((int)$parent['tender_id']!==$tender)throw new DomainException('Falscher Notizbezug.');
        $s=$this->pdo->prepare('SELECT id FROM tender_note_images WHERE note_id=? AND tender_id=? ORDER BY id');$s->execute([$note,$tender]);return array_map('intval',$s->fetchAll(PDO::FETCH_COLUMN));
    }
    public function save(int $actor,int $tenant,int $tender,int $noteId,string $expected,string $request,string $html,string $status,int $document,array $images,bool $delete=false): int
    {
        if(!preg_match('/^[a-f0-9]{32}$/D',$request)||strlen($html)>1000000||!mb_check_encoding($html,'UTF-8')||count($images)>100||$noteId<0||$document<0||!isset(TenderNoteService::noteStatuses()[$status]))throw new InvalidArgumentException('Ungültige Notizdaten.');
        $images=array_values(array_unique(array_map(static function($value):int{$id=filter_var($value,FILTER_VALIDATE_INT);if(!$id||$id<1)throw new InvalidArgumentException('Ungültiger Bildbezug.');return $id;},$images)));
        $payload=hash('sha256',json_encode([$noteId,$expected,$html,$status,$document,$images,$delete],JSON_THROW_ON_ERROR));
        $paths=[];
        $this->pdo->exec('SET TRANSACTION ISOLATION LEVEL SERIALIZABLE');$this->pdo->beginTransaction();
        try {
            $this->authorize($actor,$tenant,$tender,true);
            $s=$this->pdo->prepare("SELECT metadata_json FROM tender_activity_log WHERE tender_id=? AND actor_user_id=? AND event_type='tender.note_write' ORDER BY id DESC");$s->execute([$tender,$actor]);
            foreach($s->fetchAll(PDO::FETCH_COLUMN) as $json){$prior=json_decode($json,true);if(($prior['request']??null)===$request){if(($prior['payload']??null)!==$payload)throw new PermissionConflict('Notizformular bereits anders verwendet.');$this->pdo->commit();return (int)$prior['note_id'];}}
            $note=$noteId?$this->note($actor,$tenant,$noteId,true):null;
            if($note&&((int)$note['tender_id']!==$tender||!hash_equals(self::version($note),$expected)))throw new PermissionConflict('Die Notiz wurde geändert. Bitte neu laden.');
            if(!$note&&($expected!==''||$delete))throw new InvalidArgumentException('Ungültiger Notizbezug.');
            if($document){
                $scope=TenantScopeReadFilter::forUser($actor,$tenant,'tenders.documents','doc_');
                $s=$this->pdo->prepare('SELECT id FROM tender_documents WHERE id=:id AND tender_id=:tender AND NOT EXISTS(SELECT 1 FROM tenant_tender_document_removals r WHERE r.document_id=tender_documents.id) AND ('.$scope['where'].' OR :existing=1)');$s->execute([':id'=>$document,':tender'=>$tender,':existing'=>(int)($document===(int)($note['document_id']??0))]+$scope['params']);if(!$s->fetchColumn())throw new DomainException('Dokumentbezug nicht verfügbar.');
            }
            $s=$this->pdo->prepare('SELECT id,note_id,uploaded_by,storage_path FROM tender_note_images WHERE tender_id=? AND (note_id=? OR (note_id IS NULL AND uploaded_by=?)) FOR UPDATE');$s->execute([$tender,$noteId,$actor]);$rows=$s->fetchAll(PDO::FETCH_ASSOC);$allowed=[];
            foreach($rows as $image){$id=(int)$image['id'];if(($noteId&&(int)$image['note_id']===$noteId)||in_array($id,$images,true))$allowed[$id]=$image;}
            if(array_diff($images,array_keys($allowed)))throw new DomainException('Bild gehört nicht zu dieser Notiz oder diesem Upload.');
            $body=TenderNoteService::noteSanitizeHtml($html,array_keys($allowed));
            if(!$delete&&!TenderNoteService::noteHasContent($body))throw new InvalidArgumentException('Bitte einen Notiztext oder ein Bild einfügen.');
            preg_match_all('/data-tender-note-image-id="(\d+)"/',$body,$matches);$used=$delete?[]:array_map('intval',$matches[1]);
            if($delete){$this->pdo->prepare('DELETE FROM tender_notes WHERE id=? AND tender_id=?')->execute([$noteId,$tender]);}
            elseif($note){$this->pdo->prepare('UPDATE tender_notes SET body_html=?,status_code=?,document_id=?,updated_by=?,updated_at=NOW(6) WHERE id=? AND tender_id=?')->execute([$body,$status,$document?:null,$actor,$noteId,$tender]);}
            else{$this->pdo->prepare('INSERT INTO tender_notes(tender_id,body_html,status_code,document_id,created_by,created_at) VALUES(?,?,?,?,?,NOW(6))')->execute([$tender,$body,$status,$document?:null,$actor]);$noteId=$this->insertId('tender_notes');}
            foreach($allowed as $id=>$image){
                if(in_array($id,$used,true))$this->pdo->prepare('UPDATE tender_note_images SET note_id=? WHERE id=? AND tender_id=?')->execute([$noteId,$id,$tender]);
                else{$this->pdo->prepare('DELETE FROM tender_note_images WHERE id=? AND tender_id=?')->execute([$id,$tender]);$paths[]=$image['storage_path'];}
            }
            $metadata=['tenant'=>$tenant,'request'=>$request,'payload'=>$payload,'note_id'=>$noteId,'operation'=>$delete?'delete':($note?'update':'create')];
            $this->audit($actor,$tender,'tender.note_write',$delete?'Notiz gelöscht':($note?'Notiz bearbeitet':'Notiz hinzugefügt'),$metadata);
            $this->pdo->commit();
        }catch(Throwable $error){if($this->pdo->inTransaction())$this->pdo->rollBack();throw $error;}
        foreach($paths as $path){try{$file=$this->path($tender,$path);if(is_file($file))unlink($file);}catch(\RuntimeException){/* inaccessible remnants stay private */}}
        return $noteId;
    }
    public function upload(int $actor,int $tenant,int $tender,string $name,string $bytes): int
    {
        if(strlen($bytes)<1||strlen($bytes)>8*1024*1024)throw new InvalidArgumentException('Das Bild darf maximal 8 MB groß sein.');
        $info=@getimagesizefromstring($bytes);$extensions=['image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp'];$mime=(new \finfo(FILEINFO_MIME_TYPE))->buffer($bytes);
        if(!$info||!isset($extensions[$mime])||($info['mime']??'')!==$mime||$info[0]*$info[1]>40000000)throw new InvalidArgumentException('Erlaubt sind gültige JPG-, PNG- und WEBP-Bilder (maximal 40 Megapixel).');
        $path=null;$commitAttempted=false;$this->pdo->exec('SET TRANSACTION ISOLATION LEVEL SERIALIZABLE');$this->pdo->beginTransaction();
        try{
            $this->authorize($actor,$tenant,$tender,true);
            foreach([$this->storageRoot,$this->storageRoot.'/'.$tender,$this->storageRoot.'/'.$tender.'/note-images'] as $dir){if(is_link($dir))throw new \RuntimeException('Unsicherer Bildordner.');if(!is_dir($dir)&&!mkdir($dir,0700,true))throw new \RuntimeException('Bildordner nicht verfügbar.');}
            $relative=$tender.'/note-images/'.bin2hex(random_bytes(18)).'.'.$extensions[$mime];$path=$this->storageRoot.'/'.$relative;
            if(file_put_contents($path,$bytes,LOCK_EX)!==strlen($bytes)||!chmod($path,0600))throw new \RuntimeException('Bild konnte nicht gespeichert werden.');
            $this->pdo->prepare('INSERT INTO tender_note_images(tender_id,note_id,original_name,storage_path,mime_type,size_bytes,uploaded_by,created_at) VALUES(?,NULL,?,?,?,?,?,NOW())')->execute([$tender,mb_substr(basename($name),0,255),$relative,$mime,strlen($bytes),$actor]);$id=$this->insertId('tender_note_images');
            $this->audit($actor,$tender,'tender.note_image','Notizbild hochgeladen',['tenant'=>$tenant,'image_id'=>$id]);$commitAttempted=true;$this->pdo->commit();return $id;
        }catch(Throwable $error){
            $rolledBack=false;if($this->pdo->inTransaction()){$this->pdo->rollBack();$rolledBack=true;}
            // A lost commit acknowledgement must never remove a possibly referenced image.
            if((!$commitAttempted||$rolledBack)&&$path&&is_file($path))unlink($path);throw $error;
        }
    }
    public function image(int $actor,int $tenant,int $id): array
    {
        $scope=TenantScopeReadFilter::forUser($actor,$tenant,'tenders','image_');
        $s=$this->pdo->prepare('SELECT i.* FROM tender_note_images i JOIN tenders t ON t.id=i.tender_id LEFT JOIN tender_notes n ON n.id=i.note_id AND n.tender_id=t.id WHERE i.id=:id AND t.tenant_id=:tenant AND (i.note_id IS NULL OR n.id IS NOT NULL) AND '.$scope['where'].' AND '.TenantTenderTrash::activeSql($this->pdo));$s->execute([':id'=>$id,':tenant'=>$tenant]+$scope['params']);$image=$s->fetch(PDO::FETCH_ASSOC)?:throw new DomainException('Bild nicht verfügbar.');
        if($image['note_id']===null){$this->authorize($actor,$tenant,(int)$image['tender_id'],true);if((int)$image['uploaded_by']!==$actor&&!SysadminAccess::allows($this->pdo,$actor))throw new DomainException('Bild nicht verfügbar.');}
        try{$path=$this->path((int)$image['tender_id'],$image['storage_path']);}catch(\RuntimeException){throw new DomainException('Bilddatei nicht verfügbar.');}
        if(filesize($path)>8*1024*1024)throw new DomainException('Bilddatei nicht verfügbar.');
        $bytes=file_get_contents($path);
        if($bytes===false||strlen($bytes)!==(int)$image['size_bytes']||!in_array($image['mime_type'],['image/jpeg','image/png','image/webp'],true)||(new \finfo(FILEINFO_MIME_TYPE))->buffer($bytes)!==$image['mime_type'])throw new DomainException('Bilddatei nicht verfügbar.');
        return ['bytes'=>$bytes,'mime'=>$image['mime_type']];
    }
    private function path(int $tender,string $relative): string
    {
        if(!preg_match('~^'.preg_quote((string)$tender,'~').'/note-images/[a-f0-9]{36}\.(jpg|png|webp)$~D',$relative))throw new \RuntimeException('Ungültiger Bildpfad.');
        $root=realpath($this->storageRoot);$path=$this->storageRoot.'/'.$relative;
        if(!$root||is_link($this->storageRoot)||is_link($this->storageRoot.'/'.$tender)||is_link(dirname($path))||is_link($path)||!is_file($path)||!str_starts_with((string)realpath($path),$root.DIRECTORY_SEPARATOR))throw new \RuntimeException('Bilddatei nicht verfügbar.');
        return $path;
    }
    private function audit(int $actor,int $tender,string $event,string $message,array $metadata): void
    {
        $this->pdo->prepare('INSERT INTO tender_activity_log(tender_id,actor_user_id,event_type,message,metadata_json,created_at) VALUES(?,?,?,?,?,NOW(6))')->execute([$tender,$actor,$event,$message,json_encode($metadata,JSON_THROW_ON_ERROR)]);
    }
    private function insertId(string $table): int
    {
        $id=(int)(method_exists($this->pdo,'lastInsertIdForTable')?$this->pdo->lastInsertIdForTable($table):$this->pdo->lastInsertId());if(!$id)throw new \RuntimeException('Speichern konnte nicht verifiziert werden.');return $id;
    }
}
