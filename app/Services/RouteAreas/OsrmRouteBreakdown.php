<?php
declare(strict_types=1);
namespace App\Services\RouteAreas;
use RuntimeException;
use Throwable;

final class OsrmRouteBreakdown
{
    public const ALGORITHM = 'osrm-areas-2';
    public static function directory(): string { return dirname(__DIR__,3).'/data/route-areas'; }
    public static function version(string $directory): string
    {
        foreach (['boundaries/manifest.json','brussels-road-segments/manifest.json'] as $file) {
            if (!is_file($directory.'/'.$file) || filesize($directory.'/'.$file)>1048576) throw new RuntimeException('Geodaten fehlen.');
        }
        return hash('sha256', self::ALGORITHM.hash_file('sha256',$directory.'/boundaries/manifest.json').hash_file('sha256',$directory.'/brussels-road-segments/manifest.json'));
    }
    /** Geographic failure never removes an otherwise valid existing distance result. */
    public static function safe(array $route): array
    {
        try {
            $directory=self::directory(); $version=self::version($directory);
            $saved=$route['_weconnect_areas']??null;
            if (is_array($saved) && ($saved['version']??null)===$version && in_array($saved['status']??'', ['complete','partial'],true)) return $saved;
            return self::analyse($route,new BoundaryIndex($directory.'/boundaries'),$directory,$version);
        } catch (Throwable $error) {
            error_log('Route geographic breakdown unavailable: '.get_class($error));
            return ['status'=>'unavailable','countries'=>[],'belgium'=>[],'message'=>'Die Länder-/Mautgebietsaufteilung ist nicht verfügbar. Routengeometrie und lokale Geodaten müssen geprüft werden.','toll_calculation_ready'=>false];
        }
    }
    public static function analyse(array $route, BoundaryIndex $boundaries, string $directory, string $version): array
    {
        $coordinates=$route['geometry']['coordinates']??null; $legs=$route['legs']??null;
        if (($route['geometry']['type']??null)!=='LineString' || !is_array($coordinates) || count($coordinates)<2 || count($coordinates)>100001 || !is_array($legs) || count($legs)!==1) throw new RuntimeException('Vollständige Geometrie einer Relation erforderlich.');
        foreach ($coordinates as $p) if (!is_array($p)||count($p)!==2||!self::finite($p[0])||!self::finite($p[1])||abs($p[0])>180||abs($p[1])>90) throw new RuntimeException('Ungültige Koordinaten.');
        $distances=$legs[0]['annotation']['distance']??null;
        if (!is_array($distances)||count($distances)!==count($coordinates)-1||!self::finite($route['distance']??null)||$route['distance']<=0||$route['distance']>100000000) throw new RuntimeException('Abschnittslängen fehlen.');
        foreach ($distances as $m) if (!self::finite($m)||$m<0||$m>10000000) throw new RuntimeException('Ungültige Abschnittslänge.');
        if (abs(array_sum($distances)-$route['distance'])>max(1.0,count($distances)*0.00001)) throw new RuntimeException('Abschnittssumme weicht von Gesamtroute ab.');
        $roads=null; $weights=[];
        foreach ($distances as $i=>$metres) {
            if ($metres===0||$metres===0.0) continue;
            foreach ($boundaries->split($coordinates[$i],$coordinates[$i+1]) as $part) {
                $area=$part['area']??'?';
                if ($area==='BE-BRU') {
                    $roads??=new RoadIndex($directory.'/brussels-road-segments');
                    $road=$roads->classify($coordinates[$i],$coordinates[$i+1],$i===0||$i===count($distances)-1)??'unknown';
                    $area.=':'.$road;
                }
                $weights[$area]=($weights[$area]??0)+$metres*$part['fraction'];
            }
        }
        $total=(int)round($route['distance']); $parts=self::allocate($weights,$total); $countries=[]; $belgium=[];$unknown=0;$unknownBe=0;
        foreach ($parts as $area=>$metres) {
            if ($metres===0) continue;
            $country=$area==='?'?null:(str_starts_with($area,'BE')?'BE':$area);
            $key=$country??'?';$countries[$key]??=['country'=>$country,'distance_m'=>0];$countries[$key]['distance_m']+=$metres;
            if ($country===null) $unknown+=$metres;
            if ($country==='BE') {
                [$region,$road]=array_pad(explode(':',$area,2),2,null);
                if ($region==='BE') $region=null;
                if ($road==='unknown') $road=null;
                $belgium[]=['region'=>$region,'road_type'=>$road,'distance_m'=>$metres];
                if ($region===null||($region==='BE-BRU'&&$road===null)) $unknownBe+=$metres;
            }
        }
        return ['version'=>$version,'status'=>($unknown||$unknownBe)?'partial':'complete','distance_m'=>$total,
            'countries'=>array_values($countries),'belgium'=>$belgium,'unassigned_country_m'=>$unknown,'unassigned_belgium_m'=>$unknownBe,
            'method'=>'original_osrm_edge_distance_split_at_geographic_boundaries','toll_calculation_ready'=>false,
            'message'=>'Die Aufteilung folgt der berechneten Straßenroute. Länder-/Gebietskilometer sind noch keine mautpflichtigen Kilometer.',
            'boundary_note'=>$boundaries->sourceNote(),
            'road_data_timestamp'=>$roads?->timestamp()];
    }
    private static function finite(mixed $n): bool { return (is_int($n)||is_float($n))&&is_finite((float)$n); }
    private static function allocate(array $weights,int $total): array
    {
        $sum=array_sum($weights);if ($sum<=0) throw new RuntimeException('Leere Aufteilung.');
        $out=[];$fraction=[];
        foreach ($weights as $key=>$weight) {$exact=$weight/$sum*$total;$out[$key]=(int)floor($exact);$fraction[$key]=$exact-$out[$key];}
        arsort($fraction,SORT_NUMERIC);$remaining=$total-array_sum($out);
        foreach (array_keys($fraction) as $key) {if ($remaining--<=0) break;$out[$key]++;}
        return $out;
    }
}
