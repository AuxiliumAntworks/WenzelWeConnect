<?php
declare(strict_types=1);
namespace App\Services\RouteAreas;
use RuntimeException;

/** Immutable, locally prepared boundaries. No geocoding or external calls per point. */
final class BoundaryIndex
{
    private array $manifest;
    private array $index;
    private array $tiles = [];
    private int $gridWork = 0;
    public function __construct(private readonly string $directory)
    {
        $this->manifest = $this->read('manifest.json', 1048576);
        if (($this->manifest['schema'] ?? null) !== 1) throw new RuntimeException('Unbekannter Grenzdatenstand.');
        $this->index = $this->read('index.json', 1048576, $this->manifest['files']['index.json'] ?? '');
    }
    public function version(): string { return hash_file('sha256', $this->directory.'/manifest.json'); }
    public function sourceNote(): string
    {
        $years=[]; $regions=[];
        foreach ($this->manifest['sources']??[] as $source) {
            if ($source['code']==='BE-regions') $regions=$source['versions']??[];
            elseif (isset($source['http_last_modified'])) {
                $time=strtotime($source['http_last_modified']);
                if ($time!==false) $years[gmdate('Y',$time)]=true;
            }
        }
        $dates=array_keys($years);sort($dates);
        return 'Ländergrenzen: OSM-Extrakte, Dateistand '.($dates?implode(', ',$dates):'nicht angegeben').'. Belgische Regionsgrenzen: amtliche Versionen '.($regions?implode(', ',array_unique(array_values($regions))):'nicht angegeben').'. Straßenart Brüssel: OSM-Straßengeometrie; fehlende Zuordnung bleibt unbekannt.';
    }
    private function read(string $file, int $limit, ?string $hash = null): array
    {
        $path = $this->directory.'/'.$file;
        if (!is_file($path) || filesize($path) > $limit) throw new RuntimeException('Grenzdaten fehlen oder sind zu groß.');
        $raw = file_get_contents($path);
        if ($raw === false || ($hash !== null && !hash_equals($hash, hash('sha256', $raw)))) throw new RuntimeException('Grenzdaten sind unvollständig.');
        $data = json_decode($raw, true, 32, JSON_THROW_ON_ERROR);
        if (!is_array($data)) throw new RuntimeException('Ungültige Grenzdaten.');
        return $data;
    }
    private function tile(float $x, float $y): array|string
    {
        $key = (int)floor($x).'_'.(int)floor($y);
        $value = $this->index[$key] ?? null;
        if ($value === null) return [];
        if ($value !== '@') return $value;
        if (!isset($this->tiles[$key])) {
            // Small request-local cache bounds memory on long international routes.
            if (count($this->tiles) >= 4) array_shift($this->tiles);
            $name = 'tiles/'.$key.'.json';
            $this->tiles[$key] = $this->read($name, 4194304, $this->manifest['files'][$name] ?? '');
        }
        $sx=min(9,max(0,(int)floor(($x-floor($x))*10))); $sy=min(9,max(0,(int)floor(($y-floor($y))*10)));
        return $this->tiles[$key]['cells'][$sx.'_'.$sy]??[];
    }
    /** Fractions of one original OSRM edge, split at every crossed boundary. */
    public function split(array $a, array $b): array
    {
        $dx = $b[0]-$a[0]; $dy = $b[1]-$a[1]; $grid = [0.0, 1.0];
        $this->gridWork += 1+(int)ceil(abs($dx)*10)+(int)ceil(abs($dy)*10);
        if ($this->gridWork>200000) throw new RuntimeException('Routengeometrie überschreitet das Auswertungslimit.');
        foreach ([[$a[0],$b[0],$dx],[$a[1],$b[1],$dy]] as [$start,$end,$delta]) {
            if (abs($delta) < 1e-15) continue;
            for ($n=(int)floor(min($start,$end)*10)+1; $n<max($start,$end)*10; $n++) $grid[]=($n/10-$start)/$delta;
        }
        sort($grid, SORT_NUMERIC); $out=[];
        for ($g=0; $g<count($grid)-1; $g++) {
            $lo=$grid[$g]; $hi=$grid[$g+1]; if ($hi-$lo<1e-12) continue;
            $mid=($lo+$hi)/2; $tile=$this->tile($a[0]+$mid*$dx,$a[1]+$mid*$dy);
            if (is_string($tile)) { $out[]=['area'=>$tile,'fraction'=>$hi-$lo]; continue; }
            $cuts=[$lo,$hi];
            foreach ($tile as $polygons) foreach ($polygons as $rings) foreach ($rings as $ring) {
                for ($i=1,$n=count($ring);$i<$n;$i++) {
                    $c=$ring[$i-1]; $d=$ring[$i];
                    if (max($c[0],$d[0])<min($a[0],$b[0]) || min($c[0],$d[0])>max($a[0],$b[0]) || max($c[1],$d[1])<min($a[1],$b[1]) || min($c[1],$d[1])>max($a[1],$b[1])) continue;
                    $ex=$d[0]-$c[0]; $ey=$d[1]-$c[1]; $den=$dx*$ey-$dy*$ex;
                    if (abs($den)<1e-16) continue;
                    $cx=$c[0]-$a[0]; $cy=$c[1]-$a[1]; $t=($cx*$ey-$cy*$ex)/$den; $u=($cx*$dy-$cy*$dx)/$den;
                    if ($t>$lo+1e-12 && $t<$hi-1e-12 && $u>=-1e-10 && $u<=1+1e-10) $cuts[]=$t;
                }
            }
            sort($cuts,SORT_NUMERIC);
            for ($i=0;$i<count($cuts)-1;$i++) {
                $fraction=$cuts[$i+1]-$cuts[$i]; if ($fraction<1e-12) continue;
                $t=($cuts[$i]+$cuts[$i+1])/2;
                $out[]=['area'=>self::locate($tile,[$a[0]+$t*$dx,$a[1]+$t*$dy]),'fraction'=>$fraction];
            }
        }
        return $out;
    }
    private static function locate(array $areas, array $point): ?string
    {
        $matches=[];
        foreach ($areas as $code=>$polygons) foreach ($polygons as $rings) {
            if (self::ring($rings[0],$point)===0) continue;
            $hole=false; foreach (array_slice($rings,1) as $r) if (self::ring($r,$point)>0) { $hole=true; break; }
            if (!$hole) { $matches[$code]=true; break; }
        }
        // Official Belgian boundaries take precedence over neighbouring OSM extracts.
        $belgian=array_values(array_filter(array_keys($matches),static fn($s)=>str_starts_with($s,'BE-')));
        if (count($belgian)===1) return $belgian[0];
        if (count($belgian)>1) return 'BE'; // Regional boundary is not assigned arbitrarily.
        return count($matches)===1 ? array_key_first($matches) : null;
    }
    /** 0 outside, 1 inside, 2 on boundary. Holes remain excluded. */
    private static function ring(array $ring, array $p): int
    {
        $inside=false; $x=$p[0]; $y=$p[1];
        for ($i=1,$n=count($ring);$i<$n;$i++) {
            [$ax,$ay]=$ring[$i-1]; [$bx,$by]=$ring[$i];
            $cross=($x-$ax)*($by-$ay)-($y-$ay)*($bx-$ax);
            if (abs($cross)<1e-12 && $x>=min($ax,$bx)-1e-10 && $x<=max($ax,$bx)+1e-10 && $y>=min($ay,$by)-1e-10 && $y<=max($ay,$by)+1e-10) return 2;
            if (($ay>$y)!==($by>$y) && $x<($bx-$ax)*($y-$ay)/($by-$ay)+$ax) $inside=!$inside;
        }
        return $inside?1:0;
    }
}
