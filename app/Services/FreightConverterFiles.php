<?php
declare(strict_types=1);
namespace App\Services;

use DomainException;
use PDO;
use RuntimeException;
use Throwable;

/** Originals are opaque files outside the public document root; never executed or served inline. */
final class FreightConverterFiles
{
    public function __construct(private readonly PDO $pdo,private readonly ?string $directory=null) {}
    private function root(): string
    {
        $root=$this->directory??dirname(__DIR__,2).'/storage/freight_converter';
        if (!is_dir($root) && !mkdir($root,0700,true) && !is_dir($root)) throw new RuntimeException('Dateiverzeichnis nicht verfügbar.');
        return $root;
    }
    public function upload(int $actor,array &$session,int $owner,string $name,$input): array
    {
        $store=new FreightConverterStore($this->pdo);$store->scope($actor,$session,$owner);$store->ready();
        if (!is_resource($input) || strlen($name)>255 || $name!==basename(str_replace('\\','/',$name)) || preg_match('/[\x00-\x1f\x7f]/',$name) || !preg_match('/\.(pdf|xlsx|xls|xlsm|csv|tsv|msg|eml)$/iD',$name)) throw new \InvalidArgumentException('Ungültige Originaldatei.');
        $stored=bin2hex(random_bytes(32));$path=$this->root().'/'.$stored;
        $output=fopen($path,'xb');if (!$output) throw new RuntimeException('Datei konnte nicht gespeichert werden.');
        chmod($path,0600);$keep=false;
        try {
            $size=stream_copy_to_stream($input,$output,FreightConverterStore::MAX_FILE+1);
            if ($size===false || $size<1 || $size>FreightConverterStore::MAX_FILE) throw new \InvalidArgumentException('Je Datei sind maximal 25 MB erlaubt.');
            if(!fflush($output)||(function_exists('fsync')&&!fsync($output)))throw new RuntimeException('Originaldatei konnte nicht dauerhaft geschrieben werden.');fclose($output);$output=null;
            $sha=hash_file('sha256',$path);
            $this->pdo->beginTransaction();
            $scope=$store->scope($actor,$session,$owner,true);$tenant=$scope['tenant'];$owner=$scope['owner'];
            // Serialize duplicate content and its metadata for this owner.
            $this->pdo->prepare("INSERT INTO freight_converter_states (tenant_id,user_id,payload_json) VALUES (?,?,'{}') ON DUPLICATE KEY UPDATE user_id=VALUES(user_id)")->execute([$tenant,$owner]);
            $q=$this->pdo->prepare('SELECT id,original_name FROM freight_converter_files WHERE tenant_id=? AND user_id=? AND sha256=?');
            $q->execute([$tenant,$owner,$sha]);$existing=$q->fetch(PDO::FETCH_ASSOC);
            if($existing){$this->pdo->commit();return ['id'=>(int)$existing['id'],'name'=>$existing['original_name'],'duplicate'=>true];}
            $this->pdo->prepare('INSERT INTO freight_converter_files (tenant_id,user_id,actor_id,original_name,stored_name,sha256,file_size) VALUES (?,?,?,?,?,?,?)')->execute([$tenant,$owner,$actor,$name,$stored,$sha,$size]);
            $id=(int)($this->pdo instanceof \App\Core\AuditedPDO && $this->pdo->auditEnabled() ? $this->pdo->lastInsertIdForTable('freight_converter_files') : $this->pdo->lastInsertId());
            $this->pdo->prepare('INSERT INTO freight_converter_events (tenant_id,user_id,actor_id,request_key,request_hash,event_type,initials,payload_json,result_json) VALUES (?,?,?,?,?,?,?,?,?)')->execute([$tenant,$owner,$actor,bin2hex(random_bytes(16)),$sha,'file.stored',$store->initials($actor),json_encode(['fileId'=>$id,'sha256'=>$sha,'size'=>$size],JSON_THROW_ON_ERROR),'{}']);
            // Once COMMIT is attempted, an unknown connection outcome must never delete a possibly committed original.
            $keep=true;$this->pdo->commit();return ['id'=>$id,'name'=>$name,'duplicate'=>false];
        } catch(Throwable $e){if($this->pdo->inTransaction())$this->pdo->rollBack();throw $e;}
        finally {if(is_resource($output))fclose($output);if(!$keep && is_file($path))unlink($path);}
    }
    public function listing(int $actor,array &$session,int $owner,int $before=0): array
    {
        $store=new FreightConverterStore($this->pdo);$scope=$store->scope($actor,$session,$owner);$store->ready();
        $s=$this->pdo->prepare('SELECT id,original_name,file_size,created_at FROM freight_converter_files WHERE tenant_id=? AND user_id=? AND (?=0 OR id<?) ORDER BY id DESC LIMIT 50');
        $s->execute([$scope['tenant'],$scope['owner'],$before,$before]);return $s->fetchAll(PDO::FETCH_ASSOC);
    }
    public function file(int $actor,array &$session,int $owner,int $id): array
    {
        $store=new FreightConverterStore($this->pdo);$scope=$store->scope($actor,$session,$owner);$store->ready();
        $s=$this->pdo->prepare('SELECT original_name,stored_name,file_size,sha256 FROM freight_converter_files WHERE id=? AND tenant_id=? AND user_id=?');
        $s->execute([$id,$scope['tenant'],$scope['owner']]);$file=$s->fetch(PDO::FETCH_ASSOC);
        if (!$file || !preg_match('/^[a-f0-9]{64}$/D',$file['stored_name'])) throw new DomainException('Datei nicht verfügbar.');
        $file['path']=$this->root().'/'.$file['stored_name'];
        if (is_link($file['path']) || !is_file($file['path'])) throw new RuntimeException('Originaldatei fehlt im Serverarchiv.');
        return $file;
    }
}
