<?php
declare(strict_types=1);
namespace App\Services\Toll;

use App\Auth\SysadminAccess;
use App\Core\DatabaseSchema;
use App\Tenancy\PermissionConflict;
use DomainException;
use PDO;
use RuntimeException;
use Throwable;

/** Shared official facts; tenant-specific internal corrections are deliberately separate. */
final class OfficialTariffs
{
    public function __construct(private readonly PDO $pdo, private readonly ?string $bundle = null) {}
    public function ready(): bool
    {
        foreach (['official_toll_tariff_versions','official_toll_tariff_sources','official_toll_tariff_audit'] as $table) {
            if (!DatabaseSchema::tableExists($this->pdo,$table)) return false;
        }
        return true;
    }
    private static function source(string $id): array
    {
        return SourceCatalog::sources()[$id] ?? throw new DomainException('Unbekannte amtliche Tarifquelle.');
    }
    /** Only after the controller has authorized settings.view for the selected tenant. No network or writes. */
    public function read(string $id): array
    {
        self::source($id);$row=false;
        if ($this->ready()) {
            $q=$this->pdo->prepare('SELECT s.revision,s.last_status,s.last_error,s.checked_at,s.successful_at,s.version_sha,v.payload_json FROM official_toll_tariff_sources s LEFT JOIN official_toll_tariff_versions v ON v.source_id=s.source_id AND v.version_sha=s.version_sha WHERE s.source_id=?');
            $q->execute([$id]);$row=$q->fetch(PDO::FETCH_ASSOC);
        }
        $result=['revision'=>(int)($row['revision']??0),'last_status'=>$row['last_status']??null,'last_error'=>$row['last_error']??null,'checked_at'=>$row['checked_at']??null,'successful_at'=>$row['successful_at']??null,'data'=>null,'origin'=>'bundle','integrity_error'=>false];
        try {
            if ($row && $row['version_sha']!==null) {
                $raw=(string)($row['payload_json']??'');
                if (!hash_equals($row['version_sha'],hash('sha256',$raw))) throw new RuntimeException('Tarifversion ist inkonsistent.');
                $result['data']=self::decode($raw,$id);$result['origin']='database';
            } else {
                $dir=$this->bundle??dirname(__DIR__,3).'/data/toll-tariffs';
                $manifest=self::file($dir.'/manifest.json',1048576);
                $record=json_decode($manifest,true,32,JSON_THROW_ON_ERROR)['sources'][$id]??null;
                if (!is_array($record)||!preg_match('/^[a-z0-9-]+-[a-f0-9]{64}\.json$/D',$record['file']??'')) throw new RuntimeException('Tarifquelle fehlt.');
                $raw=self::file($dir.'/versions/'.$record['file'],2097152);
                if (!hash_equals($record['sha256'],hash('sha256',$raw))) throw new RuntimeException('Tarifquelle ist inkonsistent.');
                $result['data']=self::decode($raw,$id);$result['successful_at']=$record['checked_at'];
            }
        } catch (Throwable) { $result['data']=null;$result['integrity_error']=true; }
        return $result;
    }
    private static function file(string $path,int $limit): string
    {
        if (!is_file($path)||is_link($path)||filesize($path)>$limit||!is_readable($path)) throw new RuntimeException('Tarifdatei nicht verfügbar.');
        $raw=file_get_contents($path);if ($raw===false) throw new RuntimeException('Tarifdatei nicht lesbar.');return $raw;
    }
    private static function decode(string $raw,string $id): array
    {
        if (strlen($raw)>2097152) throw new RuntimeException('Tarifdaten zu groß.');
        $data=json_decode($raw,true,32,JSON_THROW_ON_ERROR);
        if (!is_array($data)||($data['source_id']??null)!==$id||($data['country']??null)!==self::source($id)['country']||!is_array($data['rates']??null)||count($data['rates'])<1||count($data['rates'])>2000) throw new RuntimeException('Tarifdaten unvollständig.');
        return $data;
    }
    private function authorize(int $actor,int $tenant,bool $lock=false): void
    {
        (new TenantTollSettings($this->pdo))->authorize($actor,$tenant,'settings.edit',null,$lock);
        if (!SysadminAccess::allows($this->pdo,$actor,$lock)) throw new DomainException('Amtliche Tarife können nur aktive globale Sysadmins aktualisieren.');
    }
    /** Fetch outside a transaction. Commit version, status and audit atomically after live authority recheck. */
    public function refresh(int $actor,int $tenant,string $id,int $expected,?Importer $importer=null): bool
    {
        $source=self::source($id);if (!$this->ready()) throw new RuntimeException('Bitte zuerst Migration 473 ausführen.');
        $this->authorize($actor,$tenant);
        $database=(string)$this->pdo->query('SELECT DATABASE()')->fetchColumn();
        $lock='toll:'.substr(hash('sha256',$database.'|'.$id),0,56);
        $q=$this->pdo->prepare('SELECT GET_LOCK(?,0)');$q->execute([$lock]);
        if ((int)$q->fetchColumn()!==1) throw new PermissionConflict('Diese Tarifquelle wird bereits aktualisiert. Bitte anschließend neu laden.');
        try {
            $current=$this->state($id);
            if ((int)($current['revision']??0)!==$expected) throw new PermissionConflict('Der Tarifstand wurde inzwischen aktualisiert. Bitte neu laden.');
            $data=null;$failure=null;$evidence=[];$raw=null;$sha=null;
            try {
                $data=($importer??new Importer())->source($source);$bytes=0;$originals=$data['evidence'];$data['evidence']=[];
                foreach ($originals as $document) {
                    $bytes+=strlen($document['body']);if ($bytes>3145728) throw new RuntimeException('Die Quellbelege überschreiten das Webimport-Limit von 3 MiB.');
                    $hash=hash('sha256',$document['body']);$meta=['url'=>$document['url'],'sha256'=>$hash,'content_type'=>$document['content_type']];
                    $data['evidence'][]=$meta;$evidence[]=$meta+['body_base64'=>base64_encode($document['body'])];
                }
                $raw=json_encode($data,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR);self::decode($raw,$id);$sha=hash('sha256',$raw);
            } catch (Throwable $error) { $failure=mb_substr($error->getMessage(),0,500); }
            $this->pdo->beginTransaction();
            try {
                $this->authorize($actor,$tenant,true);
                $current=$this->state($id,true);$previous=$current['version_sha']??null;
                if ((int)($current['revision']??0)!==$expected) throw new PermissionConflict('Der Tarifstand wurde inzwischen aktualisiert. Bitte neu laden.');
                if ($failure===null) {
                    $q=$this->pdo->prepare('SELECT version_sha FROM official_toll_tariff_versions WHERE source_id=? AND version_sha=?');$q->execute([$id,$sha]);
                    if (!$q->fetchColumn()) $this->pdo->prepare('INSERT INTO official_toll_tariff_versions(source_id,version_sha,payload_json,evidence_json,created_by,created_at) VALUES(?,?,?,?,?,UTC_TIMESTAMP(6))')->execute([$id,$sha,$raw,json_encode($evidence,JSON_THROW_ON_ERROR),$actor]);
                }
                $result=$failure!==null?'error':($previous===$sha?'unchanged':'imported');$next=$failure===null?$sha:$previous;
                $this->pdo->prepare('INSERT INTO official_toll_tariff_sources(source_id,version_sha,revision,last_status,last_error,checked_at,successful_at) VALUES(?,?,?,?,?,UTC_TIMESTAMP(6),IF(?=1,UTC_TIMESTAMP(6),NULL)) ON DUPLICATE KEY UPDATE version_sha=VALUES(version_sha),revision=VALUES(revision),last_status=VALUES(last_status),last_error=VALUES(last_error),checked_at=UTC_TIMESTAMP(6),successful_at=IF(?=1,UTC_TIMESTAMP(6),successful_at)')->execute([$id,$next,$expected+1,$result,$failure,$failure===null?1:0,$failure===null?1:0]);
                $this->pdo->prepare('INSERT INTO official_toll_tariff_audit(source_id,actor_id,previous_sha,version_sha,result,error_message,occurred_at) VALUES(?,?,?,?,?,?,UTC_TIMESTAMP(6))')->execute([$id,$actor,$previous,$next,$result,$failure]);
                $this->pdo->commit();return $failure===null;
            } catch (Throwable $error) {if ($this->pdo->inTransaction())$this->pdo->rollBack();throw $error;}
        } finally {$this->pdo->prepare('SELECT RELEASE_LOCK(?)')->execute([$lock]);}
    }
    private function state(string $id,bool $lock=false): array|false
    {
        $q=$this->pdo->prepare('SELECT revision,version_sha FROM official_toll_tariff_sources WHERE source_id=?'.($lock?' FOR UPDATE':''));$q->execute([$id]);return $q->fetch(PDO::FETCH_ASSOC);
    }
}
