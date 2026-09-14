<?php
declare(strict_types=1);
namespace App\Services;

use App\Core\DatabaseSchema;
use DomainException;
use PDO;
use RuntimeException;
use Throwable;

/** Saved maps are immutable: later customer edits cannot change an offer's map. */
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

    public function root(): string { return $this->storageRoot ?? dirname(__DIR__,2).'/storage/customer_address_maps'; }

    public function imagePath(array $map): string
    {
        $name=(string)($map['image_name']??'');
        if (!preg_match('/^[a-f0-9]{48}\.png$/D',$name)) throw new RuntimeException('Ungültige Kartendatei.');
        $root=realpath($this->root()); $path=realpath($this->root().'/'.$name);
        if (!$root || !$path || !str_starts_with($path,$root.DIRECTORY_SEPARATOR) || !is_file($path)) throw new RuntimeException('Die gespeicherte Kartendatei fehlt.');
        return $path;
    }

    public function save(PDO $pdo,int $customerId,string $title,array $rows,int $actorId,?callable $tileLoader=null): int
    {
        if (!self::ready($pdo)) throw new DomainException('Bitte zuerst die Datenbankmigration 319 ausführen.');
        $stmt=$pdo->prepare('SELECT id FROM customers WHERE id=:id'); $stmt->execute([':id'=>$customerId]);
        if (!$stmt->fetchColumn()) throw new DomainException('Bitte einen vorhandenen Kunden auswählen.');
        $title=trim($title);
        if ($title==='' || mb_strlen($title)>180) throw new DomainException('Bitte einen Kartennamen mit höchstens 180 Zeichen eingeben.');
        $rows=self::normalize($rows);
        $png=(new AddressMapImageService())->render($rows,$tileLoader);
        $root=$this->root();
        if (!is_dir($root) && !mkdir($root,0770,true) && !is_dir($root)) throw new RuntimeException('Kartenspeicher konnte nicht angelegt werden.');
        $name=bin2hex(random_bytes(24)).'.png'; $path=$root.'/'.$name;
        try {
            if (file_put_contents($path,$png,LOCK_EX)!==strlen($png)) throw new RuntimeException('Kartendatei konnte nicht gespeichert werden.');
            chmod($path,0660);
            $stmt=$pdo->prepare('INSERT INTO customer_address_maps (customer_id,title,rows_json,image_name,created_by,created_at) VALUES (:customer,:title,:rows,:image,:actor,NOW())');
            $stmt->execute([':customer'=>$customerId,':title'=>$title,':rows'=>json_encode($rows,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE),':image'=>$name,':actor'=>$actorId]);
            return (int)$pdo->lastInsertId();
        } catch (Throwable $e) { if(is_file($path))unlink($path); throw $e; }
    }

    public function forCustomer(PDO $pdo,int $customerId): array
    {
        if (!self::ready($pdo)) return [];
        $stmt=$pdo->prepare('SELECT id,customer_id,title,created_at FROM customer_address_maps WHERE customer_id=:customer ORDER BY created_at DESC,id DESC');
        $stmt->execute([':customer'=>$customerId]); return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function find(PDO $pdo,int $id): array
    {
        if (!self::ready($pdo)) throw new DomainException('Bitte zuerst die Datenbankmigration 319 ausführen.');
        $stmt=$pdo->prepare('SELECT m.*,c.name customer_name FROM customer_address_maps m JOIN customers c ON c.id=m.customer_id WHERE m.id=:id');
        $stmt->execute([':id'=>$id]); $map=$stmt->fetch(PDO::FETCH_ASSOC);
        if (!$map) throw new DomainException('Gespeicherte Karte nicht gefunden.');
        $map['rows']=json_decode($map['rows_json'],true,32,JSON_THROW_ON_ERROR); unset($map['rows_json']);
        return $map;
    }

    public function forOffer(PDO $pdo,int $offerId): array
    {
        if (!self::ready($pdo)) return [];
        $stmt=$pdo->prepare('SELECT m.*,c.name customer_name FROM offer_address_maps a JOIN customer_address_maps m ON m.id=a.map_id JOIN customers c ON c.id=m.customer_id WHERE a.offer_id=:offer ORDER BY a.created_at,m.id');
        $stmt->execute([':offer'=>$offerId]); $maps=$stmt->fetchAll(PDO::FETCH_ASSOC);
        foreach($maps as &$map){$map['rows']=json_decode($map['rows_json'],true,32,JSON_THROW_ON_ERROR);unset($map['rows_json']);}unset($map);
        return $maps;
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
            $map=$this->find($pdo,$mapId);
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
