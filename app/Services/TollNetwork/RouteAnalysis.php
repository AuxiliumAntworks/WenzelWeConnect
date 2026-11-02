<?php
declare(strict_types=1);
namespace App\Services\TollNetwork;

use App\Services\RouteAreas\BoundaryIndex;
use RuntimeException;
use Throwable;

/** Identifies supported actual motorway edges, never multiplies country kilometres. */
final class RouteAnalysis
{
    public static function safe(array $route, ?string $date): array
    {
        if ($date === null || $date === '') return ['status'=>'date_required', 'sections'=>[], 'message'=>'Für die Mautnetzprüfung bitte das Fahrtdatum angeben.', 'toll_calculation_ready'=>false];
        try {
            $root = dirname(__DIR__, 3);
            return self::analyse($route, $date, new BoundaryIndex($root.'/data/route-areas/boundaries'), new RoadIndex($root.'/data/toll-network/roads'));
        } catch (Throwable $error) {
            error_log('Route toll network unavailable: '.get_class($error));
            return ['status'=>'unavailable', 'sections'=>[], 'message'=>'Die Mautnetzprüfung ist nicht verfügbar. Es wird kein Mautpreis aus den Länderentfernungen geschätzt.', 'toll_calculation_ready'=>false];
        }
    }
    public static function analyse(array $route, string $date, BoundaryIndex $boundaries, RoadIndex $roads): array
    {
        $d = \DateTimeImmutable::createFromFormat('!Y-m-d', $date);
        if (!$d || $d->format('Y-m-d') !== $date) throw new RuntimeException('Ungültiges Fahrtdatum.');
        $c = $route['geometry']['coordinates'] ?? null;
        $legs = $route['legs'] ?? null;
        if (($route['geometry']['type'] ?? null) !== 'LineString' || !is_array($c) || count($c)<2 || count($c)>100001 || !is_array($legs) || count($legs)!==1) throw new RuntimeException('Vollständiger Routenverlauf erforderlich.');
        foreach ($c as $p) if (!is_array($p) || count($p)!==2 || !self::finite($p[0]) || !self::finite($p[1]) || abs($p[0])>180 || abs($p[1])>90) throw new RuntimeException('Ungültige Koordinaten.');
        $meters = $legs[0]['annotation']['distance'] ?? null;
        if (!is_array($meters) || count($meters)!==count($c)-1 || !self::finite($route['distance'] ?? null) || $route['distance']<=0 || $route['distance']>100000000) throw new RuntimeException('Abschnittslängen fehlen.');
        foreach ($meters as $m) if (!self::finite($m) || $m<0 || $m>10000000) throw new RuntimeException('Ungültige Abschnittslänge.');
        $sum = array_sum($meters);
        if ($sum<=0 || abs($sum-$route['distance'])>max(1.0, count($meters)*0.00001)) throw new RuntimeException('Abschnittssumme weicht ab.');
        $total = (int)round($route['distance']);
        $progress = 0.0; $assigned = 0; $sections = []; $countries = []; $sources = []; $pieces = [];
        foreach ($meters as $i=>$length) {
            if ($length<=0) continue;
            foreach ($boundaries->split($c[$i], $c[$i+1]) as $part) {
                $area = $part['area'] ?? null;
                $match = $roads->match($c[$i], $c[$i+1], $area, $date);
                $progress += $length * $part['fraction'];
                $next = (int)round($progress / $sum * $total);
                $m = $next-$assigned; $start = $assigned; $assigned = $next;
                // Keep even sub-metre unresolved pieces: they must break link inference.
                $pieces[] = ['area'=>$area, 'match'=>$match, 'distance_m'=>$m, 'start_m'=>$start, 'end_m'=>$next];
                if (count($pieces)>200000) throw new RuntimeException('Zu viele Mautabschnitte.');
            }
        }
        // Only a continuous run of exactly identified motorway links may be joined.
        // NL Art. 2(1)(a): both ends join charged roads. Flanders Annex 2 includes ramps.
        for ($i=0,$n=count($pieces); $i<$n; $i++) {
            if ($pieces[$i]['match']['status']!=='link_candidate') continue;
            $j=$i; $area=$pieces[$i]['area'];
            while ($j+1<$n && $pieces[$j+1]['area']===$area && $pieces[$j+1]['match']['status']==='link_candidate') $j++;
            $before=$i>0 && $pieces[$i-1]['area']===$area && $pieces[$i-1]['match']['status']==='tolled_network';
            $after=$j+1<$n && $pieces[$j+1]['area']===$area && $pieces[$j+1]['match']['status']==='tolled_network';
            $confirmed=$area==='BE-VLG' ? ($before||$after) : ($area==='NL' && $before&&$after);
            for ($k=$i;$k<=$j;$k++) {
                if ($confirmed) $pieces[$k]['match']['status']='tolled_network';
                else $pieces[$k]['match']=['status'=>'unresolved','road'=>null,'source_id'=>null];
            }
            $i=$j;
        }
        // Internal costing decision, separate from the proven road-network status.
        // Apply it only when the *whole* remaining BE-VLG/NL distance is short,
        // small relative to each area, and anchored by a proven tolled section.
        $eligibleAreas = ['BE-VLG'=>true, 'NL'=>true];
        $areaMeters = []; $paidMeters = []; $unresolvedMeters = [];
        foreach ($pieces as $piece) {
            if ($piece['distance_m'] <= 0 || !isset($eligibleAreas[$piece['area'] ?? ''])) continue;
            $area = $piece['area'];
            $areaMeters[$area] = ($areaMeters[$area] ?? 0) + $piece['distance_m'];
            if ($piece['match']['status'] === 'tolled_network') $paidMeters[$area] = ($paidMeters[$area] ?? 0) + $piece['distance_m'];
            if ($piece['match']['status'] === 'unresolved') $unresolvedMeters[$area] = ($unresolvedMeters[$area] ?? 0) + $piece['distance_m'];
        }
        $assumeShortRemainder = $roads->supportsDate($date) && array_sum($unresolvedMeters) > 0
            && array_sum($unresolvedMeters) <= 500;
        foreach ($unresolvedMeters as $area=>$meters) {
            if (($paidMeters[$area] ?? 0) === 0 || $meters > ($areaMeters[$area] ?? 0) / 100) {
                $assumeShortRemainder = false;
                break;
            }
        }
        if ($assumeShortRemainder) {
            foreach ($pieces as &$piece) {
                if (isset($eligibleAreas[$piece['area'] ?? '']) && $piece['match']['status'] === 'unresolved') {
                    $piece['match'] = ['status'=>'assumed_tolled', 'road'=>null, 'source_id'=>null];
                }
            }
            unset($piece);
        }
        foreach ($pieces as $piece) {
            ['area'=>$area, 'match'=>$match, 'distance_m'=>$m, 'start_m'=>$start, 'end_m'=>$next]=$piece;
            if ($m===0) continue;
            $country=$area===null ? '?' : (str_starts_with($area,'BE') ? 'BE' : $area);
            $countries[$country]??=['country'=>$country,'distance_m'=>0,'tolled_network_m'=>0,'zero_rate_network_m'=>0,'assumed_tolled_m'=>0,'unresolved_m'=>0];
            $countries[$country]['distance_m']+=$m;
            $bucket = match ($match['status']) { 'tolled_network'=>'tolled_network_m', 'zero_rate_network'=>'zero_rate_network_m', 'assumed_tolled'=>'assumed_tolled_m', default=>'unresolved_m' };
            $countries[$country][$bucket]+=$m;
            $last=count($sections)-1;
            if ($last>=0 && $sections[$last]['area']===$area && $sections[$last]['status']===$match['status'] && $sections[$last]['road']===$match['road'] && $sections[$last]['source_id']===$match['source_id']) {
                $sections[$last]['distance_m']+=$m; $sections[$last]['end_m']=$next;
            } else {
                $sections[]=['area'=>$area,'status'=>$match['status'],'road'=>$match['road'],'source_id'=>$match['source_id'],'start_m'=>$start,'end_m'=>$next,'distance_m'=>$m];
            }
            if (isset($match['source_url'])) $sources[$match['source_id']]=$match['source_url'];
        }
        if ($assigned!==$total) throw new RuntimeException('Unvollständige Abschnittsaufteilung.');
        $unresolved = array_sum(array_column($countries, 'unresolved_m'));
        $proven = array_sum(array_column($countries, 'tolled_network_m'));
        $assumed = array_sum(array_column($countries, 'assumed_tolled_m'));
        foreach ($countries as &$country) $country['calculation_tollable_m'] = $country['tolled_network_m'] + $country['assumed_tolled_m'];
        unset($country);
        return ['status'=>$unresolved>0 ? 'partial' : ($assumed>0 ? 'estimated' : 'identified'), 'date'=>$date,
            'version'=>hash('sha256', 'toll-network-4|'.$roads->version().'|'.$boundaries->version()),
            'distance_m'=>$total, 'tolled_network_m'=>$proven, 'assumed_tolled_m'=>$assumed,
            'calculation_tollable_m'=>$proven+$assumed, 'zero_rate_network_m'=>array_sum(array_column($countries, 'zero_rate_network_m')), 'unresolved_m'=>$unresolved,
            'countries'=>array_values($countries), 'sections'=>$sections, 'sources'=>$sources,
            'method'=>$assumed>0 ? 'exact_network_plus_bounded_internal_costing_assumption' : 'exact_osrm_edges_official_references_and_registry_crosscheck',
            'message'=>!$roads->supportsDate($date) ? 'Für dieses Fahrtdatum liegt noch kein geprüfter Mautnetzstand vor. Alle Abschnitte bleiben ungeklärt; es wird keine Mautfreiheit oder Mautsumme angenommen.' : ($assumed>0 ? 'Interne Kalkulationsannahme: Kurze ungeklärte Abschnitte werden im jeweiligen Land als mautpflichtig angesetzt. Die Annahme ist kein Nachweis einer amtlichen Mautpflicht und keine vollständige Preisberechnung. Weitere ungeklärte Abschnitte bleiben gesondert ausgewiesen.' : 'Teilabdeckung: geprüfte Autobahnabschnitte und zusätzlich anhand amtlicher Straßenregister bestätigte Straßen mit Nulltarif. Nicht zuordenbare Straßen/Auffahrten, Sondermaut und weitere Länder bleiben ungeklärt; ungeklärt bedeutet nicht mautfrei.'),
            'attribution'=>$roads->attribution(), 'toll_calculation_ready'=>false];
    }
    private static function finite(mixed $n): bool { return (is_int($n)||is_float($n)) && is_finite((float)$n); }
}
