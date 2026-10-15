<?php
declare(strict_types=1);
namespace App\Services;
use App\Core\Database;
use InvalidArgumentException;

/** Catalog and saved selection adapter. A missing array denotes the old single-location format. */
final class OfferWarehouseLocations
{
    public static function catalog(?array $captured=null): array
    {
        if($captured!==null)return ['internal'=>$captured['locations']??[],'external'=>$captured['external_locations']??[]];
        $pdo=Database::optionalPdo();
        if($pdo&&TenantWarehouseCatalogReader::active($pdo)){
            return ['internal'=>WarehouseDeliveryHours::locationsFromJson(TenantWarehouseCatalogReader::read($pdo,'warehouse_logistics_locations_json','[]')),
                'external'=>ExternalWarehouseLocations::fromJson(TenantWarehouseCatalogReader::read($pdo,'warehouse_logistics_external_locations_json','[]'))];
        }
        return ['internal'=>OfferWarehouseCatalogService::locationRows(),'external'=>[]];
    }

    public static function selected(array $data,string $group='internal'): array
    {
        $key=$group==='external'?'warehouse_external_locations':'warehouse_locations';
        if(array_key_exists($key,$data))return self::normalize($data[$key],$group);
        if($group==='external'||trim((string)($data['warehouse_location']??''))==='')return [];
        return [['name'=>trim((string)$data['warehouse_location']),'order_email'=>(string)($data['warehouse_order_email']??''),
            'order_email_name'=>(string)($data['warehouse_order_email_name']??''),'show_order_email'=>true,'show_booking_email'=>true]];
    }

    public static function normalize(mixed $rows,string $group): array
    {
        if(!is_array($rows)||!array_is_list($rows)||count($rows)>250)throw new InvalidArgumentException('Ungültige Lagerortauswahl.');
        $result=[];$seen=[];
        foreach($rows as $row){
            if(!is_array($row)||!is_string($row['name']??null)||trim($row['name'])===''||strlen($row['name'])>1000||str_contains($row['name'],"\0"))throw new InvalidArgumentException('Ungültiger gewählter Lagerort.');
            $name=trim($row['name']);$key=mb_strtolower($name,'UTF-8');if(isset($seen[$key]))continue;$seen[$key]=true;
            $entry=['name'=>$name];
            foreach($group==='external'?['address']:['order_email','order_email_name'] as $field){
                $value=$row[$field]??'';if(!is_string($value)||strlen($value)>2000||str_contains($value,"\0"))throw new InvalidArgumentException('Ungültige Lagerortangabe.');$entry[$field]=$value;
            }
            if($group==='internal'&&$entry['order_email']!==''&&$entry['order_email_name']==='')$entry['order_email_name']='Auftragsbuchung '.$name;
            if($group==='internal')foreach(['show_order_email','show_booking_email'] as $flag){
                $value=$row[$flag]??true;if(!is_bool($value)&&!in_array($value,[0,1,'0','1'],true))throw new InvalidArgumentException('Ungültige Auftragsmail-Anzeige.');$entry[$flag]=(bool)$value;
            }
            $result[]=$entry;
        }
        return $result;
    }

    public static function fromPost(array $post,array $existing): array
    {
        if(!array_key_exists('warehouse_locations_present',$post)){
            $preserved=[];
            foreach(['warehouse_locations','warehouse_external_locations'] as $key)if(array_key_exists($key,$existing))$preserved[$key]=$existing[$key];
            // An already open old form may update its single location, but never erase later added choices.
            if(isset($preserved['warehouse_locations'])&&array_key_exists('warehouse_location',$post)){
                $name=trim((string)$post['warehouse_location']);$old=(string)($existing['warehouse_location']??'');
                if($name!==$old)throw new \DomainException('Die Lagerauswahl wurde inzwischen erweitert. Bitte den Baustein neu laden; weitere Lagerorte bleiben erhalten.');
            }
            return $preserved;
        }
        $catalog=self::catalog();$result=[];
        foreach(['internal'=>'warehouse_locations','external'=>'warehouse_external_locations'] as $group=>$key){
            $names=$post[$key]??[];
            if(!is_array($names)||!array_is_list($names)||count($names)>250)throw new InvalidArgumentException('Ungültige Lagerortauswahl.');
            $old=self::selected($existing,$group);$selected=[];
            foreach($names as $name){
                if(!is_string($name))throw new InvalidArgumentException('Ungültiger Lagerort.');
                $match=OfferWarehouseCatalogService::locationByName($name,$catalog[$group]);
                $previous=OfferWarehouseCatalogService::locationByName($name,$old);
                if(!$match&&!$previous)throw new InvalidArgumentException('Der gewählte Lagerort ist für diesen Mandanten nicht verfügbar.');
                $row=$previous??$match;
                if($group==='internal')foreach(['show_order_email'=>'warehouse_email_pdf','show_booking_email'=>'warehouse_email_contact'] as $flag=>$field){
                    $enabled=$post[$field]??[];if(!is_array($enabled))throw new InvalidArgumentException('Ungültige Auftragsmail-Anzeige.');
                    $row[$flag]=in_array($name,$enabled,true);
                }
                $selected[]=$row;
            }
            $result[$key]=self::normalize($selected,$group);
        }
        return $result;
    }
}
