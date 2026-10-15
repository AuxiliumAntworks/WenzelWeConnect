<?php
declare(strict_types=1);
namespace App\Services;
use InvalidArgumentException;

/** Separate external-location catalog; addresses are plain text, never HTML. */
final class ExternalWarehouseLocations
{
    public static function fromJson(string $raw): array
    {
        if (strlen($raw) > 200_000) throw new InvalidArgumentException('Zu viele externe Lagerortdaten.');
        try { $rows=json_decode($raw,true,32,JSON_THROW_ON_ERROR); }
        catch (\JsonException $error) { throw new InvalidArgumentException('Ungültige externe Lagerorte.',0,$error); }
        if(!is_array($rows)||!array_is_list($rows)||count($rows)>250)throw new InvalidArgumentException('Höchstens 250 externe Lagerorte sind zulässig.');
        $result=[];$seen=[];
        foreach($rows as $row){
            if(!is_array($row)||!is_string($row['name']??null)||!is_string($row['address']??null))throw new InvalidArgumentException('Name und Adresse des externen Lagerorts fehlen.');
            $name=trim($row['name']);$address=trim($row['address']);
            if($name===''||strlen($name)>1000||strlen($address)>2000||str_contains($name.$address,"\0"))throw new InvalidArgumentException('Ungültiger externer Lagerort.');
            $key=mb_strtolower($name,'UTF-8');if(isset($seen[$key]))throw new InvalidArgumentException('Der externe Lagerort „'.$name.'“ ist doppelt vorhanden.');$seen[$key]=true;
            $result[]=['name'=>$name,'address'=>$address,'delivery_hours'=>WarehouseDeliveryHours::normalize($row['delivery_hours']??null)];
        }
        return $result;
    }
}
