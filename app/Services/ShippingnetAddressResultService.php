<?php
declare(strict_types=1);
namespace App\Services;

use RuntimeException;

final class ShippingnetAddressResultService
{
    public const LABELS=['matched'=>'Zugeordnet','branch'=>'Niederlassungsvorschlag','manual'=>'Manuelle Zuordnung erforderlich','excluded'=>'Ausgeschlossen','error'=>'Zeile fehlerhaft'];
    public static function category(string $category): string
    {
        if ($category!=='' && !isset(self::LABELS[$category])) throw new RuntimeException('Unbekannte Ergebniskategorie.');
        return $category;
    }
    public static function page(array $indices,int $page): array
    {
        $total=count($indices);$pages=max(1,(int)ceil($total/50));$page=max(1,min($pages,$page));
        return ['filtered_rows'=>$total,'pages'=>$pages,'page'=>$page,'indices'=>array_slice($indices,($page-1)*50,50)];
    }
    public static function index(array $rows): array
    {
        $index=array_fill_keys(array_keys(self::LABELS),[]);
        foreach ($rows as $offset=>$row) if (isset($index[$row['status']])) $index[$row['status']][]=$offset;
        return $index;
    }
}
