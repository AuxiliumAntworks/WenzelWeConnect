<?php
declare(strict_types=1);
namespace App\Services;

use App\Core\DatabaseSchema;
use DomainException;
use PDO;
use RuntimeException;
use Throwable;

/** Saved customer maps retain their identity when explicitly edited in the map tool. */
final class AddressMapSnapshotService
{
    public function __construct(private ?string $storageRoot = null) {}

    public static function ready(PDO $pdo): bool
    {
        return DatabaseSchema::tableExists($pdo, 'customer_address_maps') && DatabaseSchema::tableExists($pdo, 'offer_address_maps');
    }

    public static function normalize(array $input): array
    {
        if (!$input || !array_is_list($input) || count($input) > AddressMapService::MAX_ROWS) throw new DomainException('Bitte zuerst eine Adresskarte erstellen.');
        $rows=[]; $lines=[]; $service=new AddressMapService();
        foreach ($input as $item) {
            if (!is_array($item)) throw new DomainException('Ungültige Adresszeile.');
            foreach (['line','label','street','zip','city','country_code','status','message','lat','lng'] as $key) {
                if (isset($item[$key]) && !is_scalar($item[$key])) throw new DomainException('Ungültiger Adresswert.');
            }
            $line=(int)($item['line']??0);
            if ($line<1 || isset($lines[$line])) throw new DomainException('Ungültige oder doppelte Zeilennummer.');
            $lines[$line]=true;
            $row=$service->row($item,$line,'');
            $row['status']='not_found';
            $row['message']=mb_substr((string)($item['message']??'Nicht eingezeichnet'),0,500);
            if (($item['status']??'')==='located') {
                $lat=$item['lat']??null; $lng=$item['lng']??null;
                if (!is_numeric($lat) || !is_numeric($lng) || !is_finite((float)$lat) || !is_finite((float)$lng) || abs((float)$lat)>85.05112878 || abs((float)$lng)>180 || $row['country_code']==='') throw new DomainException('Ungültige Kartenposition.');
                $row['status']='located'; $row['lat']=(float)$lat; $row['lng']=(float)$lng;
            }
            $rows[]=$row;
        }
        if (!array_filter($rows,fn($r)=>$r['status']==='located')) throw new DomainException('Die Karte enthält noch keine eingezeichneten Punkte.');
        return $rows;
    }

    /** Original editable TSV/CSV plus its default country; legacy maps reconstruct a table. */
    public static function sourceTable(array $rows): array
    {
        $stream=fopen('php://temp','r+');
        try {
            fputcsv($stream,['Land','PLZ','Ort','Name des Standortes','Straße'],"\t",'"','');
            foreach($rows as $row)fputcsv($stream,[$row['country_code']?:'?', $row['zip'],$row['city'],$row['label'],$row['street']],"\t",'"','');
            rewind($stream);return ['text'=>(string)stream_get_contents($stream),'default_country'=>'AT'];
        }finally{fclose($stream);}
    }

    private static function sourceData(array $rows,?array $source): array
    {
        if($source===null)return self::sourceTable($rows);
        if(!is_string($source['text']??null) || !is_string($source['default_country']??null))throw new DomainException('Ungültige Rohdaten der Karte.');
        $source=['text'=>$source['text'],'default_country'=>AddressMapService::country($source['default_country'])];
        $parsed=(new AddressMapService())->parse($source['text'],$source['default_country']);
        $fields=static fn($row)=>array_intersect_key($row,array_flip(['label','street','zip','city','country_code']));
        if(array_map($fields,$parsed)!==array_map($fields,$rows))throw new DomainException('Die Tabelle wurde geändert. Bitte zuerst „Auf Karte anzeigen“ ausführen.');
        return $source;
    }

    private static function unpack(array $map): array
    {
        $stored=json_decode($map['rows_json'],true,32,JSON_THROW_ON_ERROR);
        $map['rows']=isset($stored['rows'])?$stored['rows']:$stored;
        $map['source']=$stored['source']??self::sourceTable($map['rows']);
        unset($map['rows_json']);return $map;
    }

    public function exportData(PDO $pdo,int $mapId,string $title,array $rows,int $customerId=0): array
    {
        if($mapId>0)return $this->find($pdo,$mapId);
        $map=['title'=>mb_substr(trim($title),0,180)?:'Adresskarte','rows'=>self::normalize($rows),'customer_name'=>''];
        if($customerId>0){
            $stmt=$pdo->prepare('SELECT name FROM customers WHERE id=:id');$stmt->execute([':id'=>$customerId]);$name=$stmt->fetchColumn();
            if($name===false)throw new DomainException('Der ausgewählte Kunde wurde nicht gefunden.');
            $map['customer_id']=$customerId;$map['customer_name']=(string)$name;
        }
        return $map;
    }

    public function root(): string { return $this->storageRoot ?? dirname(__DIR__,2).'/storage/customer_address_maps'; }

    public function imagePath(array $map): string
    {
        $name=(string)($map['image_name']??'');
        if (!preg_match('/^[a-f0-9]{48}\.png$/D',$name)) throw new RuntimeException('Ungültige Kartendatei.');
        $root=realpath($this->root()); $path=realpath($this->root().'/'.$name);
        if (!$root || !$path || !str_starts_with($path,$root.DIRECTORY_SEPARATOR) || !is_file($path)) throw new RuntimeException('Die gespeicherte Kartendatei fehlt.');
        return $path;
    }

    public function save(PDO $pdo,int $customerId,string $title,array $rows,int $actorId,?callable $tileLoader=null,?array $source=null,int $mapId=0): int
    {
        if (!self::ready($pdo)) throw new DomainException('Bitte zuerst die Datenbankmigration 319 ausführen.');
        $stmt=$pdo->prepare('SELECT id FROM customers WHERE id=:id'); $stmt->execute([':id'=>$customerId]);
        if (!$stmt->fetchColumn()) throw new DomainException('Bitte einen vorhandenen Kunden auswählen.');
        if ($mapId<0) throw new DomainException('Ungültige Karten-ID.');
        if ($mapId>0 && (int)$this->find($pdo,$mapId)['customer_id']!==$customerId) throw new DomainException('Die Karte gehört nicht zu diesem Kunden.');
        $title=trim($title);
        if ($title==='' || mb_strlen($title)>180) throw new DomainException('Bitte einen Kartennamen mit höchstens 180 Zeichen eingeben.');
        $rows=self::normalize($rows);
        $source=self::sourceData($rows,$source);
        $png=(new AddressMapImageService())->render($rows,$tileLoader);
        $root=$this->root();
        if (!is_dir($root) && !mkdir($root,0770,true) && !is_dir($root)) throw new RuntimeException('Kartenspeicher konnte nicht angelegt werden.');
        $name=bin2hex(random_bytes(24)).'.png'; $path=$root.'/'.$name;
        $oldPath=null;
        try {
            if (file_put_contents($path,$png,LOCK_EX)!==strlen($png)) throw new RuntimeException('Kartendatei konnte nicht gespeichert werden.');
            chmod($path,0660);
            $json=json_encode(['version'=>2,'rows'=>$rows,'source'=>$source],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
            $pdo->beginTransaction();
            if ($mapId>0) {
                $existing=$this->find($pdo,$mapId,true);
                if ((int)$existing['customer_id']!==$customerId) throw new DomainException('Die Karte gehört nicht zu diesem Kunden.');
                if (!preg_match('/^[a-f0-9]{48}\.png$/D',(string)$existing['image_name'])) throw new RuntimeException('Ungültige Kartendatei.');
                if (is_file($root.'/'.$existing['image_name'])) $oldPath=$this->imagePath($existing);
                $stmt=$pdo->prepare('UPDATE customer_address_maps SET title=:title,rows_json=:rows,image_name=:image WHERE id=:id AND customer_id=:customer');
                $stmt->execute([':title'=>$title,':rows'=>$json,':image'=>$name,':id'=>$mapId,':customer'=>$customerId]);
                if ($stmt->rowCount()!==1) throw new RuntimeException('Die Karte konnte nicht aktualisiert werden.');
            } else {
                $stmt=$pdo->prepare('INSERT INTO customer_address_maps (customer_id,title,rows_json,image_name,created_by,created_at) VALUES (:customer,:title,:rows,:image,:actor,NOW())');
                $stmt->execute([':customer'=>$customerId,':title'=>$title,':rows'=>$json,':image'=>$name,':actor'=>$actorId]);
                $mapId=(int)($pdo instanceof \App\Core\AuditedPDO && $pdo->auditEnabled()
                    ? $pdo->lastInsertIdForTable('customer_address_maps') : $pdo->lastInsertId());
                if($mapId<1)throw new RuntimeException('Die Karte konnte nicht eindeutig gespeichert werden.');
            }
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            if (is_file($path)) unlink($path);
            throw $e;
        }
        if ($oldPath && is_file($oldPath) && !unlink($oldPath)) error_log('Address map updated; old image cleanup required for map '.$mapId.': '.basename($oldPath));
        return $mapId;
    }

    public function forCustomer(PDO $pdo,int $customerId): array
    {
        if (!self::ready($pdo)) return [];
        $stmt=$pdo->prepare('SELECT id,customer_id,title,created_at FROM customer_address_maps WHERE customer_id=:customer ORDER BY created_at DESC,id DESC');
        $stmt->execute([':customer'=>$customerId]); return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function find(PDO $pdo,int $id,bool $forUpdate=false): array
    {
        if (!self::ready($pdo)) throw new DomainException('Bitte zuerst die Datenbankmigration 319 ausführen.');
        $lock=$forUpdate && $pdo->getAttribute(PDO::ATTR_DRIVER_NAME)==='mysql'?' FOR UPDATE':'';
        $stmt=$pdo->prepare('SELECT m.*,c.name customer_name FROM customer_address_maps m JOIN customers c ON c.id=m.customer_id WHERE m.id=:id'.$lock);
        $stmt->execute([':id'=>$id]); $map=$stmt->fetch(PDO::FETCH_ASSOC);
        if (!$map) throw new DomainException('Gespeicherte Karte nicht gefunden.');
        return self::unpack($map);
    }

    public function forOffer(PDO $pdo,int $offerId): array
    {
        if (!self::ready($pdo)) return [];
        $stmt=$pdo->prepare('SELECT m.*,c.name customer_name FROM offer_address_maps a JOIN customer_address_maps m ON m.id=a.map_id JOIN customers c ON c.id=m.customer_id WHERE a.offer_id=:offer ORDER BY a.created_at,m.id');
        $stmt->execute([':offer'=>$offerId]); $maps=$stmt->fetchAll(PDO::FETCH_ASSOC);
        return array_map(self::unpack(...),$maps);
    }

    public function forLead(PDO $pdo,int $leadId): array
    {
        if (!self::ready($pdo) || !DatabaseSchema::tableExists($pdo,'lead_address_maps')) return [];
        $stmt=$pdo->prepare('SELECT m.*,c.name customer_name FROM lead_address_maps a JOIN customer_address_maps m ON m.id=a.map_id JOIN customers c ON c.id=m.customer_id WHERE a.lead_id=:lead ORDER BY a.created_at,m.id');
        $stmt->execute([':lead'=>$leadId]);
        return array_map(self::unpack(...),$stmt->fetchAll(PDO::FETCH_ASSOC));
    }

    /** Referenced maps remain available to historical offers. Files are staged for rollback. */
    public function deleteForCustomer(PDO $pdo,int $mapId,int $customerId): void
    {
        if(!self::ready($pdo))throw new DomainException('Bitte zuerst die Datenbankmigration 319 ausführen.');
        $path=null;$staged=null;$pdo->beginTransaction();
        try {
            $map=$this->find($pdo,$mapId,true);
            if((int)$map['customer_id']!==$customerId)throw new DomainException('Die Karte gehört nicht zu diesem Kunden.');
            $lock=$pdo->getAttribute(PDO::ATTR_DRIVER_NAME)==='mysql'?' FOR UPDATE':'';
            $used=$pdo->prepare('SELECT offer_id FROM offer_address_maps WHERE map_id=:map LIMIT 1'.$lock);$used->execute([':map'=>$mapId]);
            if($used->fetchColumn()!==false)throw new DomainException('Die Karte wird in einem Angebot verwendet. Bitte zuerst dort unter „Dokumente“ entfernen.');
            if(DatabaseSchema::tableExists($pdo,'lead_address_maps')){
                $used=$pdo->prepare('SELECT lead_id FROM lead_address_maps WHERE map_id=:map LIMIT 1'.$lock);$used->execute([':map'=>$mapId]);
                if($used->fetchColumn()!==false)throw new DomainException('Die Karte wird in einem Lead verwendet. Bitte zuerst dort unter „Dokumente“ die Zuordnung entfernen.');
            }
            if(!preg_match('/^[a-f0-9]{48}\.png$/D',(string)$map['image_name']))throw new RuntimeException('Ungültige Kartendatei.');
            if(is_file($this->root().'/'.$map['image_name'])){
                $path=$this->imagePath($map);$staged=$path.'.delete-'.bin2hex(random_bytes(8));
                if(!rename($path,$staged))throw new RuntimeException('Die Kartendatei konnte nicht zum Löschen vorbereitet werden.');
            }
            $stmt=$pdo->prepare('DELETE FROM customer_address_maps WHERE id=:id AND customer_id=:customer');
            $stmt->execute([':id'=>$mapId,':customer'=>$customerId]);
            if($stmt->rowCount()!==1)throw new RuntimeException('Die Karte konnte nicht eindeutig gelöscht werden.');
            $pdo->commit();
        }catch(Throwable $e){
            if($pdo->inTransaction())$pdo->rollBack();
            if($staged && is_file($staged) && $path && !rename($staged,$path))error_log('Address map deletion rollback: image restore failed for map '.$mapId);
            throw $e;
        }
        if($staged && is_file($staged) && !unlink($staged))error_log('Address map deleted; staged image cleanup required for map '.$mapId.': '.basename($staged));
    }

    public function assign(PDO $pdo,int $offerId,int $mapId,int $actorId,bool $remove=false): void
    {
        if (!self::ready($pdo)) throw new DomainException('Bitte zuerst die Datenbankmigration 319 ausführen.');
        $pdo->beginTransaction();
        try {
            $lock=$pdo->getAttribute(PDO::ATTR_DRIVER_NAME)==='mysql'?' FOR UPDATE':'';
            $stmt=$pdo->prepare('SELECT * FROM offers WHERE id=:id'.$lock);$stmt->execute([':id'=>$offerId]);$offer=$stmt->fetch(PDO::FETCH_ASSOC);
            if (!$offer || !empty($offer['deleted_at'])) throw new DomainException('Angebot nicht gefunden.');
            if (OfferStatusService::isEditLocked((string)($offer['status']??'draft')) || OfferEditLockService::isSentLocked($offer)) throw new DomainException('Das Angebot ist für Änderungen gesperrt.');
            $map=$this->find($pdo,$mapId,true);
            if (!$remove && (int)$offer['customer_id']!==(int)$map['customer_id']) throw new DomainException('Die Karte gehört zu einem anderen Kunden.');
            $stmt=$pdo->prepare('DELETE FROM offer_address_maps WHERE offer_id=:offer AND map_id=:map');$stmt->execute([':offer'=>$offerId,':map'=>$mapId]);
            if (!$remove) {
                $this->imagePath($map);
                $stmt=$pdo->prepare('INSERT INTO offer_address_maps (offer_id,map_id,created_by,created_at) VALUES (:offer,:map,:actor,NOW())');
                $stmt->execute([':offer'=>$offerId,':map'=>$mapId,':actor'=>$actorId]);
            }
            $pdo->prepare('UPDATE offers SET updated_at=NOW() WHERE id=:id')->execute([':id'=>$offerId]);
            $pdo->commit();
        } catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
    }
}
