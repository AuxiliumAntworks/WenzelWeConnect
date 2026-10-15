<?php
declare(strict_types=1);
namespace App\Services;


/** PDF-only lookup: keep the existing location selection and saved order address intact. */
final class OfferWarehouseDeliveryHours
{
    public static function text(string $location, ?array $catalog = null, bool $external = false): string
    {
        if(trim($location)==='')return '';
        $groups=OfferWarehouseLocations::catalog($catalog);
        $selected=OfferWarehouseCatalogService::locationByName($location,$groups[$external?'external':'internal']);
        return self::format($selected['delivery_hours']??null);
    }

    public static function format(mixed $value): string
    {
        $hours=WarehouseDeliveryHours::normalize($value);
        $lines=[];
        foreach(WarehouseDeliveryHours::DAYS as $day=>$label){
            if($hours[$day]===null)continue;
            $windows=array_map(static fn(array $window):string=>$window['from'].'–'.$window['to'],$hours[$day]);
            $lines[]=$label.': '.($windows?implode(', ',$windows).' Uhr':'geschlossen');
        }
        return implode("\n",$lines);
    }
}
