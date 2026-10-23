<?php
declare(strict_types=1);
namespace App\Tenancy;

use App\Core\DatabaseSchema;
use App\Services\AddressMapSnapshotService;
use DomainException;
use PDO;
use RuntimeException;
use Throwable;

/** Captures attached maps without retaining all PNGs in memory or holding locks during rendering. */
final class TenantLeadPdfMaps
{
    public function __construct(private readonly PDO $pdo,private readonly string $projectRoot) {}

    /** The callback receives the captured PDF context and a single-pass iterable of map/image pairs. */
    public function withCaptured(int $actor,int $tenant,int $leadId,callable $render): mixed
    {
        if(!LeadTenantMode::enabled()||!TenantWorkspace::enabled())throw new DomainException('Mandanten-Leadbetrieb ist nicht freigegeben.');
        if($this->pdo->inTransaction())throw new \LogicException('Lead-Karten benötigen eine eigene Lesetransaktion.');
        $access=new LeadRecordAccess($this->pdo,$actor,$tenant);
        $spool=null;$offsets=[];$context=null;
        $this->pdo->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ, READ ONLY');
        $this->pdo->beginTransaction();
        try{
            $access->requireRecord($leadId,false,true);
            $q=$this->pdo->prepare('SELECT tenant_id FROM leads WHERE id=? AND tenant_id=? LOCK IN SHARE MODE');
            $q->execute([$leadId,$tenant]);
            if(!$q->fetchColumn())throw new DomainException('Lead-Mandant wurde inzwischen geändert.');
            $columns=DatabaseSchema::columns($this->pdo,'customer_address_maps');
            if(!isset($columns['tenant_id']))throw new DomainException('Mandantenbindung der Karten ist noch nicht vorbereitet.');
            $q=$this->pdo->prepare('SELECT a.map_id,m.id,m.tenant_id,m.customer_id,m.title,m.rows_json,m.image_name,c.name customer_name
                FROM lead_address_maps a LEFT JOIN customer_address_maps m ON m.id=a.map_id
                LEFT JOIN customers c ON c.id=m.customer_id
                WHERE a.lead_id=? ORDER BY a.created_at,m.id LOCK IN SHARE MODE');
            $q->execute([$leadId]);
            $files=new TenantAddressMapFiles($this->projectRoot);
            while($row=$q->fetch(PDO::FETCH_ASSOC)){
                if(!$row['id']||(int)$row['tenant_id']!==$tenant||$row['customer_name']===null){
                    throw new DomainException('Adresskarte gehört nicht zum Lead-Mandanten.');
                }
                // Historical same-tenant attachments survive later lead customer changes.
                $stored=json_decode($row['rows_json'],true,32,JSON_THROW_ON_ERROR);
                if(!is_array($stored)||!is_array($stored['rows']??$stored))throw new DomainException('Ungültige gespeicherte Kartendaten.');
                $map=['id'=>(int)$row['id'],'tenant_id'=>$tenant,'customer_id'=>(int)$row['customer_id'],
                    'title'=>$row['title'],'customer_name'=>$row['customer_name'],
                    'rows'=>AddressMapSnapshotService::normalize($stored['rows']??$stored)];
                $png=$files->read($tenant,(string)$row['image_name']);
                $json=json_encode($map,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
                if($spool===null){
                    $spool=tmpfile();
                    if($spool===false)throw new RuntimeException('Temporäre Kartenaufnahme konnte nicht angelegt werden.');
                }
                $offset=ftell($spool);
                if($offset===false)throw new RuntimeException('Temporäre Kartenaufnahme ist nicht verfügbar.');
                $this->write($spool,$json);$this->write($spool,$png);
                $offsets[]=[$offset,strlen($json),strlen($png)];
                unset($png,$json,$map,$stored);
            }
            if($offsets)$context=(new TenantAddressMapPdfContext($this->pdo))->capture($tenant);
            if($spool!==null&&!fflush($spool))throw new RuntimeException('Temporäre Kartenaufnahme konnte nicht abgeschlossen werden.');
            $this->pdo->commit();
            // File owner locks are released before mPDF work; the private spool is now immutable.
            $result=$render($context,$this->maps($spool,$offsets));
            $access->requireRecord($leadId,false,true);
            return $result;
        }catch(Throwable $error){
            if($this->pdo->inTransaction())$this->pdo->rollBack();
            throw $error;
        }finally{
            if(is_resource($spool))fclose($spool);
        }
    }

    private function write($stream,string $bytes): void
    {
        for($offset=0,$length=strlen($bytes);$offset<$length;){
            $count=fwrite($stream,substr($bytes,$offset,65536));
            if($count===false||$count===0)throw new RuntimeException('Temporäre Kartenaufnahme konnte nicht vollständig geschrieben werden.');
            $offset+=$count;
        }
    }

    private function maps($stream,array $offsets): \Generator
    {
        foreach($offsets as [$offset,$jsonLength,$imageLength]){
            if(!is_resource($stream)||fseek($stream,$offset)!==0)throw new RuntimeException('Temporäre Kartenaufnahme ist nicht lesbar.');
            $json=stream_get_contents($stream,$jsonLength);
            $png=stream_get_contents($stream,$imageLength);
            if(!is_string($json)||strlen($json)!==$jsonLength||!is_string($png)||strlen($png)!==$imageLength){
                throw new RuntimeException('Temporäre Kartenaufnahme ist unvollständig.');
            }
            yield ['map'=>json_decode($json,true,512,JSON_THROW_ON_ERROR),'image'=>$png];
        }
    }
}
