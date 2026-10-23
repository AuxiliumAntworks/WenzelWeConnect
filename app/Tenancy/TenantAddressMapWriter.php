<?php
declare(strict_types=1);
namespace App\Tenancy;

use App\Auth\SysadminAccess;
use App\Core\DatabaseSchema;
use App\Services\{AddressMapImageService,AddressMapService,AddressMapSnapshotService};
use DomainException;
use LogicException;
use PDO;
use RuntimeException;
use Throwable;

/** Internal write boundary. HTTP callers must verify workspace/form signature and CSRF first. */
final class TenantAddressMapWriter
{
    public function __construct(private readonly PDO $pdo, private readonly string $projectRoot) {}

    public function save(int $actor,int $tenant,int $customer,int $map,string $expected,string $request,
        string $title,array $rows,?array $source=null,?callable $tileLoader=null): array
    {
        $title=trim($title);
        if ($title==='' || mb_strlen($title)>180) throw new DomainException('Bitte einen Kartennamen mit höchstens 180 Zeichen eingeben.');
        $rows=AddressMapSnapshotService::normalize($rows);
        $source=$this->source($rows,$source);
        $json=json_encode(['version'=>2,'rows'=>$rows,'source'=>$source],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
        $hash=hash('sha256',json_encode([$customer,$map,$expected,$title,$json],JSON_THROW_ON_ERROR));
        $result=$this->preflight($actor,$tenant,$customer,$map,$expected,$request,'save',$hash);
        if (isset($result['receipt'])) return $result['receipt'];
        // Tile requests and rendering run without database locks. Re-authorize and check version afterwards.
        $png=(new AddressMapImageService())->render($rows,$tileLoader);
        $files=new TenantAddressMapFiles($this->projectRoot);$created=$files->create($tenant,$png);unset($png);
        return $this->write($actor,$tenant,$customer,$map,$expected,$request,'save',$hash,$title,$json,$created);
    }

    public function delete(int $actor,int $tenant,int $customer,int $map,string $expected,string $request): array
    {
        if ($map<1) throw new DomainException('Gespeicherte Karte nicht gefunden.');
        $hash=hash('sha256',json_encode([$customer,$map,$expected],JSON_THROW_ON_ERROR));
        $result=$this->preflight($actor,$tenant,$customer,$map,$expected,$request,'delete',$hash);
        if (isset($result['receipt'])) return $result['receipt'];
        return $this->write($actor,$tenant,$customer,$map,$expected,$request,'delete',$hash,'','',null);
    }

    /** For the approved old-form review only: current live authority/version; performs no mutation. */
    public function review(int $actor,int $tenant,int $customer,int $map,string $action='save'): array
    {
        $this->ready($actor,$tenant,$customer,$map,$action);
        $this->pdo->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ, READ ONLY');$this->pdo->beginTransaction();
        try {
            $this->authority($actor,$tenant,$customer,$action,false);
            $row=$map>0?$this->map($tenant,$customer,$map,false):null;
            $result=['id'=>$map,'version'=>$row?TenantAddressMapReader::version($row):'new'];
            $this->pdo->commit();return $result;
        } catch(Throwable $e) { if($this->pdo->inTransaction())$this->pdo->rollBack();throw $e; }
    }

    private function preflight(int $actor,int $tenant,int $customer,int $map,string $expected,string $request,string $action,string $hash): array
    {
        $this->ready($actor,$tenant,$customer,$map,$action);
        if (!preg_match('/^[a-f0-9]{32}$/D',$request) || ($map===0?$expected!=='new':!preg_match('/^[a-f0-9]{64}$/D',$expected))) {
            throw new DomainException('Kartenstand fehlt. Eingaben erhalten und Aktion am aktuellen Stand erneut bestätigen.');
        }
        $this->pdo->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ, READ ONLY');$this->pdo->beginTransaction();
        try {
            $this->authority($actor,$tenant,$customer,$action,false);
            $receipt=$this->receipt($actor,$tenant,$request,$action,$hash);
            if ($receipt!==null) { $this->pdo->commit();$this->cleanup($receipt['cleanup']);return ['receipt'=>$receipt['result']]; }
            $row=$map>0?$this->map($tenant,$customer,$map,false):null;
            $this->sameVersion($row,$expected);
            if($row)$this->references($tenant,$map,$action==='delete',false);
            $this->pdo->commit();return [];
        } catch(Throwable $e) { if($this->pdo->inTransaction())$this->pdo->rollBack();throw $e; }
    }

    private function write(int $actor,int $tenant,int $customer,int $map,string $expected,string $request,string $action,string $hash,string $title,string $json,?array $created): array
    {
        $files=new TenantAddressMapFiles($this->projectRoot);$committing=false;$oldFile=null;$cleanOld=false;
        try {
            $this->pdo->exec('SET TRANSACTION ISOLATION LEVEL SERIALIZABLE');$this->pdo->beginTransaction();
            $this->authority($actor,$tenant,$customer,$action,true);
            $receipt=$this->receipt($actor,$tenant,$request,$action,$hash);
            if ($receipt!==null) {
                $this->pdo->rollBack();
                if($created&&!$files->removeOwned($created))error_log('Address map retry file cleanup required.');
                $this->cleanup($receipt['cleanup']);return $receipt['result'];
            }
            $old=$map>0?$this->map($tenant,$customer,$map,true):null;
            $this->sameVersion($old,$expected);
            if($old){
                $this->references($tenant,$map,$action==='delete',true);
                $oldFile=$files->existing($tenant,(string)$old['image_name']);
                $q=$this->pdo->prepare('SELECT id FROM customer_address_maps WHERE image_name=? AND id<>? LIMIT 1 FOR UPDATE');
                $q->execute([$old['image_name'],$map]);$cleanOld=$q->fetchColumn()===false;
            }
            if($action==='delete'){
                $q=$this->pdo->prepare('DELETE FROM customer_address_maps WHERE id=? AND tenant_id=? AND customer_id=?');$q->execute([$map,$tenant,$customer]);
                if($q->rowCount()!==1)throw new PermissionConflict('Die Karte konnte nicht eindeutig gelöscht werden.');
                $result=['id'=>$map,'deleted'=>true];
            }else{
                if($old){
                    $q=$this->pdo->prepare('UPDATE customer_address_maps SET title=?,rows_json=?,image_name=? WHERE id=? AND tenant_id=? AND customer_id=?');
                    $q->execute([$title,$json,$created['image_name'],$map,$tenant,$customer]);
                    if($q->rowCount()!==1)throw new PermissionConflict('Die Karte konnte nicht aktualisiert werden.');
                }else{
                    $q=$this->pdo->prepare('INSERT INTO customer_address_maps(tenant_id,customer_id,title,rows_json,image_name,created_by,created_at) VALUES(?,?,?,?,?,?,NOW())');
                    $q->execute([$tenant,$customer,$title,$json,$created['image_name'],$actor]);$map=(int)($this->pdo instanceof \App\Core\AuditedPDO && $this->pdo->auditEnabled()
                        ? $this->pdo->lastInsertIdForTable('customer_address_maps') : $this->pdo->lastInsertId());
                    if($map<1)throw new RuntimeException('Karte konnte nicht eindeutig gespeichert werden.');
                }
                $result=['id'=>$map,'version'=>TenantAddressMapReader::version($this->map($tenant,$customer,$map,true))];
            }
            if($created&&!hash_equals($created['sha256'],hash('sha256',$files->read($tenant,$created['image_name']))))throw new RuntimeException('Kartendatei wurde vor Abschluss verändert.');
            $this->authority($actor,$tenant,$customer,$action,true);
            $q=$this->pdo->prepare('INSERT INTO audit_logs(user_id,event_type,entity_type,entity_id,old_data,new_data,created_at) VALUES(?,?,?,?,?,?,NOW())');
            $q->execute([$actor,'customer.address_map.'.($action==='delete'?'deleted':'saved'),'customer',(string)$customer,
                $old?json_encode(['map_id'=>$map,'version'=>TenantAddressMapReader::version($old)],JSON_THROW_ON_ERROR):null,
                json_encode(['tenant_id'=>$tenant,'map_id'=>$map,'request_key'=>$request,'payload_sha256'=>$hash,'result'=>$result],JSON_THROW_ON_ERROR)]);
            $q=$this->pdo->prepare('INSERT INTO tenant_address_map_write_receipts(tenant_id,actor_id,request_key,action_code,customer_id,map_id,payload_sha256,result_json,cleanup_json) VALUES(?,?,?,?,?,?,?,?,?)');
            $q->execute([$tenant,$actor,$request,$action,$customer,$map,$hash,json_encode($result,JSON_THROW_ON_ERROR),$cleanOld&&$oldFile?json_encode($oldFile,JSON_THROW_ON_ERROR):null]);
            $committing=true;$this->pdo->commit();
        }catch(Throwable $e){
            $rolledBack=false;
            try{if($this->pdo->inTransaction())$rolledBack=$this->pdo->rollBack();}
            catch(Throwable){$committing=true;}
            if(!$committing&&$created&&($rolledBack||!$this->pdo->inTransaction())&&!$files->removeOwned($created))error_log('Address map rollback file cleanup required.');
            if($committing){
                error_log('Address map outcome unknown: tenant='.$tenant.' actor='.$actor.' request='.$request.' new_file='.($created['image_name']??'none'));
                throw new PermissionConflict('Speicherabschluss ungeklärt. Eingaben und Auftrag erhalten; zuerst den aktuellen Kartenstand prüfen.',0,$e);
            }
            throw $e;
        }
        // Export readers hold a shared owning-row lock until bytes are captured. New readers see the new row.
        if($cleanOld&&$oldFile)$this->cleanup($oldFile);
        return $result;
    }

    private function ready(int $actor,int $tenant,int $customer,int $map,string $action): void
    {
        if(!OfferReadMode::enabled()||!TenantWorkspace::enabled())throw new DomainException('Mandanten-Angebotsbetrieb ist nicht freigegeben.');
        if(min($actor,$tenant,$customer)<1||$map<0||!in_array($action,['save','delete'],true))throw new DomainException('Ungültiger Kartenbezug.');
        if($this->pdo->inTransaction())throw new LogicException('Kartenschreiben benötigt eine eigene Transaktion.');
        $columns=DatabaseSchema::columns($this->pdo,'customer_address_maps');
        foreach(['id','tenant_id','customer_id','title','rows_json','image_name','created_by','created_at']as$column)if(!isset($columns[$column]))throw new DomainException('Karten-Mandantenschema fehlt.');
        if(!DatabaseSchema::tableExists($this->pdo,'tenant_address_map_write_receipts'))throw new DomainException('Karten-Wiederholschutz fehlt. Migration 462 prüfen.');
    }

    private function authority(int $actor,int $tenant,int $customer,string $action,bool $lock): void
    {
        if($lock)SysadminAccess::allows($this->pdo,$actor,true);
        (new TenantAddressMapAccess($this->pdo))->require($actor,$tenant,'action.address_map.'.$action);
        $q=$this->pdo->prepare('SELECT id FROM customers WHERE id=?'.($lock?' FOR UPDATE':''));$q->execute([$customer]);
        if(!$q->fetchColumn())throw new DomainException('Bitte einen vorhandenen Kunden auswählen.');
    }

    private function map(int $tenant,int $customer,int $map,bool $lock): array
    {
        $q=$this->pdo->prepare('SELECT m.*,c.name customer_name FROM customer_address_maps m JOIN customers c ON c.id=m.customer_id WHERE m.id=? AND m.tenant_id=? AND m.customer_id=?'.($lock?' FOR UPDATE':''));
        $q->execute([$map,$tenant,$customer]);return $q->fetch(PDO::FETCH_ASSOC)?:throw new DomainException('Gespeicherte Karte nicht gefunden.');
    }

    private function sameVersion(?array $row,string $expected): void
    {
        if(($row?TenantAddressMapReader::version($row):'new')!==$expected)throw new PermissionConflict('Die Karte wurde zwischenzeitlich geändert. Eingaben erhalten und aktuellen Stand vergleichen.');
    }

    private function receipt(int $actor,int $tenant,string $request,string $action,string $hash): ?array
    {
        $q=$this->pdo->prepare('SELECT action_code,customer_id,map_id,payload_sha256,result_json,cleanup_json FROM tenant_address_map_write_receipts WHERE tenant_id=? AND actor_id=? AND request_key=?');$q->execute([$tenant,$actor,$request]);$row=$q->fetch(PDO::FETCH_ASSOC);
        if(!$row)return null;
        if($row['action_code']!==$action||!hash_equals($row['payload_sha256'],$hash))throw new PermissionConflict('Kartenauftrag wurde bereits anders verwendet.');
        $result=json_decode($row['result_json'],true,32,JSON_THROW_ON_ERROR);
        if($action==='save'){
            $current=$this->map($tenant,(int)$row['customer_id'],(int)$row['map_id'],false);
            if(TenantAddressMapReader::version($current)!==$result['version'])throw new PermissionConflict('Die bereits gespeicherte Karte wurde inzwischen geändert. Bitte aktuellen Stand prüfen.');
        }
        return ['result'=>$result,'cleanup'=>$row['cleanup_json']===null?null:json_decode($row['cleanup_json'],true,32,JSON_THROW_ON_ERROR)];
    }

    private function cleanup(?array $file): void
    {
        if($file===null)return;
        try{
            $q=$this->pdo->prepare('SELECT id FROM customer_address_maps WHERE image_name=? LIMIT 1');$q->execute([$file['image_name']]);
            if($q->fetchColumn()!==false)return;
            if(!(new TenantAddressMapFiles($this->projectRoot))->removeOwned($file))throw new RuntimeException('File identity changed or deletion failed');
        }catch(Throwable){error_log('Address map committed; obsolete image cleanup required: tenant='.$file['tenant_id'].' image='.$file['image_name']);}
    }

    private function references(int $tenant,int $map,bool $delete,bool $lock): void
    {
        foreach(['offer','lead']as$kind){
            if(!DatabaseSchema::tableExists($this->pdo,$kind.'_address_maps'))continue;
            // Aggregate only linked parents; no limit reducing the existing editable scope.
            $q=$this->pdo->prepare('SELECT COUNT(*) uses_count,COALESCE(SUM(p.tenant_id IS NULL OR p.tenant_id<>?),0) invalid_count FROM '.$kind.'_address_maps a LEFT JOIN '.$kind.'s p ON p.id=a.'.$kind.'_id WHERE a.map_id=?'.($lock?' FOR UPDATE':''));
            $q->execute([$tenant,$map]);$refs=$q->fetch(PDO::FETCH_ASSOC);
            if($delete&&(int)$refs['uses_count']>0)throw new DomainException($kind==='offer'?'Die Karte wird in einem Angebot verwendet. Bitte zuerst dort unter „Dokumente“ entfernen.':'Die Karte wird in einem Lead verwendet. Bitte zuerst dort unter „Dokumente“ die Zuordnung entfernen.');
            if((int)$refs['invalid_count']>0)throw new DomainException('Mandantenbezug einer Kartenzuordnung ist ungültig.');
        }
    }

    private function source(array $rows,?array $source): array
    {
        if($source===null)return AddressMapSnapshotService::sourceTable($rows);
        if(!is_string($source['text']??null)||!is_string($source['default_country']??null))throw new DomainException('Ungültige Rohdaten der Karte.');
        $source=['text'=>$source['text'],'default_country'=>AddressMapService::country($source['default_country'])];
        $parsed=(new AddressMapService())->parse($source['text'],$source['default_country']);
        $fields=static fn($row)=>array_intersect_key($row,array_flip(['label','street','zip','city','country_code']));
        if(array_map($fields,$parsed)!==array_map($fields,$rows))throw new DomainException('Die Tabelle wurde geändert. Bitte zuerst „Auf Karte anzeigen“ ausführen.');
        return $source;
    }
}
