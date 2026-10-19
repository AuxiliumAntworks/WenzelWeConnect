<?php
declare(strict_types=1);
namespace App\Services;

use App\Core\DatabaseSchema;
use App\Tenancy\{TenantScopeReadFilter,PermissionConflict};
use PDO;
use DomainException;
use InvalidArgumentException;

/** Immutable files, explicitly editable usage years, tenant-bound customer archive. */
final class CustomerTenderOriginals
{
    public const LIMIT = 64 * 1024 * 1024;
    public function __construct(private PDO $pdo, private string $root) {}

    public function ready(): bool
    {
        foreach (['customer_tender_originals','customer_tender_original_years','customer_tender_original_events'] as $table) {
            if (!DatabaseSchema::cachedTableExists($this->pdo, $table)) return false;
        }
        return true;
    }

    private function requireReady(): void
    {
        if (!$this->ready()) throw new DomainException('Die Originaldokumentablage ist noch nicht verfügbar.');
    }

    public static function years(mixed $input): array
    {
        if (!is_string($input) || strlen($input)>1000) throw new InvalidArgumentException('Verwendungsjahre sind ungültig.');
        $parts = preg_split('/[\s,;]+/', trim($input), -1, PREG_SPLIT_NO_EMPTY);
        if (!$parts || count($parts)>100) throw new InvalidArgumentException('Mindestens ein Verwendungsjahr mit vier Ziffern angeben.');
        foreach ($parts as $part) if (!preg_match('/^[1-9][0-9]{3}$/D', $part)) throw new InvalidArgumentException('Verwendungsjahre einzeln mit vier Ziffern angeben, z. B. 2026, 2027.');
        $years=array_values(array_unique(array_map('intval',$parts))); sort($years,SORT_NUMERIC); return $years;
    }

    public function authorize(int $actor,int $tenant,int $customer,bool $write=false): array
    {
        $this->requireReady();
        $scope=TenantScopeReadFilter::forUser($actor,$tenant,'documents','original_', $write?3:2);
        $s=$this->pdo->prepare('SELECT c.id,c.name FROM customers c WHERE c.id=:customer AND '.$scope['where'].($write?' FOR UPDATE':''));
        $s->execute([':customer'=>$customer]+$scope['params']);
        return $s->fetch(PDO::FETCH_ASSOC) ?: throw new DomainException('Kein Zugriff auf die Originaldokumente dieses Kunden im Arbeitsmandanten.');
    }

    public function listing(int $actor,int $tenant,int $customer): array
    {
        $this->authorize($actor,$tenant,$customer);
        $scope=TenantScopeReadFilter::forUser($actor,$tenant,'documents','original_');
        $s=$this->pdo->prepare("SELECT d.id,d.original_name,d.size_bytes,d.sha256,d.revision,d.created_at,
            (SELECT GROUP_CONCAT(y.usage_year ORDER BY y.usage_year SEPARATOR ', ') FROM customer_tender_original_years y WHERE y.document_id=d.id) AS years
            FROM customer_tender_originals d WHERE d.tenant_id=:tenant AND d.customer_id=:customer AND ".$scope['where'].' ORDER BY d.id DESC');
        $s->execute([':tenant'=>$tenant,':customer'=>$customer]+$scope['params']);return $s->fetchAll(PDO::FETCH_ASSOC);
    }

    public function document(int $actor,int $tenant,int $customer,int $document,bool $lock=false): array
    {
        $this->requireReady();
        $scope=TenantScopeReadFilter::forUser($actor,$tenant,'documents','original_');
        $s=$this->pdo->prepare('SELECT d.* FROM customer_tender_originals d WHERE d.id=:id AND d.tenant_id=:tenant AND d.customer_id=:customer AND '.$scope['where'].($lock?' FOR UPDATE':''));
        $s->execute([':id'=>$document,':tenant'=>$tenant,':customer'=>$customer]+$scope['params']);
        $row=$s->fetch(PDO::FETCH_ASSOC) ?: throw new DomainException('Originaldokument nicht verfügbar.');
        $s=$this->pdo->prepare('SELECT usage_year FROM customer_tender_original_years WHERE document_id=? ORDER BY usage_year');$s->execute([$document]);
        $row['years']=array_map('intval',$s->fetchAll(PDO::FETCH_COLUMN));return $row;
    }

    public function download(int $actor,int $tenant,int $customer,int $document): array
    {
        $row=$this->document($actor,$tenant,$customer,$document);
        return ['name'=>$row['original_name'],'bytes'=>$this->bytes($row)];
    }

    public function bytes(array $row): string
    {
        $key=(string)$row['storage_key'];
        if (!preg_match('/^[a-f0-9]{48}$/D',$key)) throw new DomainException('Ungültiger Dokumentpfad.');
        $dir=$this->directory(false);$path=$dir.'/'.$key.'.bin';
        if (is_link($path)||!is_file($path)||realpath(dirname($path))!==$dir) throw new DomainException('Originaldatei nicht verfügbar.');
        $bytes=file_get_contents($path,false,null,0,self::LIMIT+1);
        if (!is_string($bytes)||strlen($bytes)!==(int)$row['size_bytes']||!hash_equals($row['sha256'],hash('sha256',$bytes))) throw new DomainException('Originaldatei ist beschädigt oder wurde verändert.');
        return $bytes;
    }

    public function upload(int $actor,int $tenant,int $customer,string $request,array $files,mixed $years): array
    {
        $years=self::years($years);$manifest=[];$total=0;
        if (!$files||count($files)>20) throw new InvalidArgumentException('Bitte 1 bis 20 Dateien auswählen.');
        foreach ($files as &$file) {
            if (!is_array($file)||!is_string($file['name']??null)||!is_string($file['bytes']??null)) throw new InvalidArgumentException('Ungültiger Upload.');
            $file['name']=UploadFilename::normalize($file['name']);$size=strlen($file['bytes']);$total+=$size;
            if (!$size||$total>self::LIMIT) throw new InvalidArgumentException('Die Dateien dürfen zusammen maximal 64 MiB groß und nicht leer sein.');
            $file['mime']=(new \finfo(FILEINFO_MIME_TYPE))->buffer($file['bytes']);
            if (!in_array($file['mime'],['application/pdf','image/jpeg','image/png','image/webp','text/plain','text/csv','application/zip','application/vnd.openxmlformats-officedocument.wordprocessingml.document','application/vnd.openxmlformats-officedocument.spreadsheetml.sheet','application/msword','application/vnd.ms-excel'],true)) throw new InvalidArgumentException('Dateityp ist nicht zugelassen.');
            $file['hash']=hash('sha256',$file['bytes']);$manifest[]=[$file['name'],$file['hash']];
        } unset($file);
        $payload=self::payload([$customer,$years,$manifest]);$created=[];
        $this->begin();
        try {
            $this->authorize($actor,$tenant,$customer,true);
            $prior=$this->replay($actor,$tenant,$customer,$request,$payload,'uploaded');
            if ($prior!==null) {$this->pdo->commit();return $prior['document_ids'];}
            $ids=[];
            foreach ($files as $file) {
                $key=bin2hex(random_bytes(24));$path=$this->directory(true).'/'.$key.'.bin';$created[]=$path;
                $h=fopen($path,'xb');if (!$h) throw new \RuntimeException('Originaldatei konnte nicht gespeichert werden.');
                try {if (fwrite($h,$file['bytes'])!==strlen($file['bytes'])||!fflush($h)) throw new \RuntimeException('Originaldatei unvollständig gespeichert.');} finally {fclose($h);}
                if (!chmod($path,0440)) throw new \RuntimeException('Dateischutz konnte nicht gesetzt werden.');
                $s=$this->pdo->prepare('INSERT INTO customer_tender_originals(tenant_id,customer_id,original_name,storage_key,mime_type,size_bytes,sha256,created_by) VALUES(?,?,?,?,?,?,?,?)');
                $s->execute([$tenant,$customer,$file['name'],$key,$file['mime'],strlen($file['bytes']),$file['hash'],$actor]);$id=CustomerDocumentInsertId::last($this->pdo,'customer_tender_originals');$ids[]=$id;
                $this->writeYears($id,$years);
            }
            $this->event($actor,$tenant,$customer,$request,$payload,'uploaded',['document_ids'=>$ids,'years'=>$years,'files'=>$manifest]);
            $this->pdo->commit();return $ids;
        } catch (\Throwable $e) {
            if ($this->pdo->inTransaction()) $this->pdo->rollBack();
            // Preserve files when a commit outcome cannot be established. Never delete referenced bytes.
            foreach ($created as $path) {
                try {
                    $s=$this->pdo->prepare('SELECT COUNT(*) FROM customer_tender_originals WHERE storage_key=?');
                    $s->execute([pathinfo($path,PATHINFO_FILENAME)]);
                    if (!(int)$s->fetchColumn()&&is_file($path)) unlink($path);
                } catch (\Throwable) {}
            }
            throw $e;
        }
    }

    public function updateYears(int $actor,int $tenant,int $customer,int $document,int $expected,string $request,mixed $input): void
    {
        $years=self::years($input);$payload=self::payload([$customer,$document,$expected,$years]);$this->begin();
        try {
            $this->authorize($actor,$tenant,$customer,true);
            if ($this->replay($actor,$tenant,$customer,$request,$payload,'years_updated')!==null) {$this->pdo->commit();return;}
            $row=$this->document($actor,$tenant,$customer,$document,true);
            if ((int)$row['revision']!==$expected) throw new PermissionConflict('Die Verwendungsjahre wurden inzwischen geändert. Bitte neu laden.');
            $this->pdo->prepare('DELETE FROM customer_tender_original_years WHERE document_id=?')->execute([$document]);$this->writeYears($document,$years);
            $this->pdo->prepare('UPDATE customer_tender_originals SET revision=revision+1 WHERE id=?')->execute([$document]);
            $this->event($actor,$tenant,$customer,$request,$payload,'years_updated',['document_id'=>$document,'before'=>$row['years'],'after'=>$years]);$this->pdo->commit();
        } catch (\Throwable $e) {if ($this->pdo->inTransaction()) $this->pdo->rollBack();throw $e;}
    }

    public function replay(int $actor,int $tenant,int $customer,string $request,string $payload,string $type): ?array
    {
        if (!preg_match('/^[a-f0-9]{32}$/D',$request)) throw new InvalidArgumentException('Ungültiger Formularbezug.');
        $s=$this->pdo->prepare('SELECT customer_id,payload_hash,event_type,details_json FROM customer_tender_original_events WHERE tenant_id=? AND actor_id=? AND request_key=? FOR UPDATE');$s->execute([$tenant,$actor,$request]);$row=$s->fetch(PDO::FETCH_ASSOC);
        if (!$row) return null;
        if ((int)$row['customer_id']!==$customer||$row['event_type']!==$type||!hash_equals($row['payload_hash'],$payload)) throw new PermissionConflict('Dieses Formular wurde bereits anders verwendet.');
        return json_decode($row['details_json'],true,512,JSON_THROW_ON_ERROR);
    }

    public function event(int $actor,int $tenant,int $customer,string $request,string $payload,string $type,array $details): void
    {
        if (!$this->pdo->inTransaction()) throw new \LogicException('Audit requires transaction.');
        $this->pdo->prepare('INSERT INTO customer_tender_original_events(tenant_id,customer_id,actor_id,event_type,request_key,payload_hash,details_json) VALUES(?,?,?,?,?,?,?)')->execute([$tenant,$customer,$actor,$type,$request,$payload,json_encode($details,JSON_THROW_ON_ERROR)]);
    }
    public static function payload(array $data): string {return hash('sha256',json_encode($data,JSON_THROW_ON_ERROR));}
    private function writeYears(int $document,array $years): void
    {
        $s=$this->pdo->prepare('INSERT INTO customer_tender_original_years(document_id,usage_year) VALUES(?,?)');foreach ($years as $year) $s->execute([$document,$year]);
    }
    private function begin(): void
    {
        if ($this->pdo->inTransaction()) throw new \LogicException('Independent transaction required.');
        $this->pdo->exec('SET TRANSACTION ISOLATION LEVEL SERIALIZABLE');$this->pdo->beginTransaction();
    }
    private function directory(bool $create): string
    {
        $storage=$this->root.'/storage';$path=$storage.'/customer_tender_originals';
        if (is_link($storage)||is_link($path)) throw new DomainException('Unsicherer Dokumentpfad.');
        if ($create&&!is_dir($path)&&!mkdir($path,0700,true)&&!is_dir($path)) throw new \RuntimeException('Dokumentablage nicht verfügbar.');
        $real=realpath($path);if (!$real||$real!==realpath($storage).'/customer_tender_originals') throw new DomainException('Dokumentablage nicht verfügbar.');return $real;
    }
}
