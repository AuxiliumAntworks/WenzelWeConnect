<?php
declare(strict_types=1);
namespace App\Services;

use DomainException;

/** Geometric completeness only: a continuous line still requires operational route review. */
final class IntermodalRailGeometry
{
    public const MAX_POINT_GAP_KM = 5.0;
    public const MAX_TERMINAL_OFFSET_KM = 3.0;

    public static function gaps(array $coords): array
    {
        $gaps=[];$previous=null;
        foreach ($coords as $index=>$point) {
            if (!is_array($point) || count($point)<2 || !is_numeric($point[0]) || !is_numeric($point[1])
                || !is_finite((float)$point[0]) || !is_finite((float)$point[1])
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

    /** Preserve the source geometry; terminal offsets are measured, never bridged. */
    public static function terminalOffsets(array $coords, array $from, array $to): array
    {
        self::requireComplete($coords);
        $first=$coords[0];$last=$coords[count($coords)-1];
        $offsets=[
            'from_m'=>1000*IntermodalMapService::haversineKm($from[0],$from[1],$first[0],$first[1]),
            'to_m'=>1000*IntermodalMapService::haversineKm($to[0],$to[1],$last[0],$last[1]),
        ];
        if (max($offsets)>self::MAX_TERMINAL_OFFSET_KM*1000) {
            throw new DomainException('Die Streckenenden liegen mehr als 3 km vom gewählten Terminal entfernt. Eine automatische Annäherung ist hier nicht eindeutig genug; bitte die Terminalposition prüfen.');
        }
        return $offsets;
    }

    public static function requireComplete(array $coords): void
    {
        if (count($coords)<2) {
            throw new DomainException('Es wurde kein durchgehender Gleisverlauf gefunden. Bitte einen Verlauf importieren oder die Terminalpositionen prüfen.');
        }
        $gaps=self::gaps($coords);
        if ($gaps) {
            $largest=max(array_merge([0],array_column($gaps,'km')));
            throw new DomainException('Schienenverlauf unvollständig: '.count($gaps).' Lücke(n)'.($largest>0?' bis '.number_format($largest,1,',','.').' km':'').'. Bitte einen durchgehenden Gleisverlauf laden; die Punkte dürfen höchstens 5 km auseinanderliegen.');
        }
    }
}
