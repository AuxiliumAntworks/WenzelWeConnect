<?php
declare(strict_types=1);
namespace App\Services;

use DomainException;

/** Geometric completeness only: a continuous line still requires operational route review. */
final class IntermodalRailGeometry
{
    public const MAX_POINT_GAP_KM = 5.0;

    public static function gaps(array $coords): array
    {
        $gaps=[];$previous=null;
        foreach ($coords as $index=>$point) {
            if (!is_array($point) || count($point)<2 || !is_numeric($point[0]) || !is_numeric($point[1])
                || abs((float)$point[0])>90 || abs((float)$point[1])>180) {
                $gaps[]=['index'=>$index,'km'=>null];$previous=null;continue;
            }
            if ($previous !== null) {
                $km=IntermodalMapService::haversineKm((float)$previous[0],(float)$previous[1],(float)$point[0],(float)$point[1]);
                if ($km>self::MAX_POINT_GAP_KM) { $gaps[]=['index'=>$index,'km'=>$km]; }
            }
            $previous=$point;
        }
        return $gaps;
    }

    public static function complete(array $coords): bool
    {
        return count($coords)>=2 && self::gaps($coords)===[];
    }

    public static function requireComplete(array $coords): void
    {
        $gaps=self::gaps($coords);
        if (count($coords)<2 || $gaps) {
            $largest=max(array_merge([0],array_column($gaps,'km')));
            throw new DomainException('Schienenverlauf unvollständig: '.count($gaps).' Lücke(n)'.($largest>0?' bis '.number_format($largest,1,',','.').' km':'').'. Bitte einen durchgehenden Gleisverlauf laden; die Punkte dürfen höchstens 5 km auseinanderliegen.');
        }
    }
}
