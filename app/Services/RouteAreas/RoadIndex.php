<?php
declare(strict_types=1);
namespace App\Services\RouteAreas;
use RuntimeException;

/** Exact geometry matching avoids lossy large OSM node IDs in some OSRM JSON responses. */
final class RoadIndex
{
    private array $manifest;
    private array $cache=[];
    public function __construct(private readonly string $directory)
    {
        $path=$directory.'/manifest.json';
        if (!is_file($path)||filesize($path)>1048576) throw new RuntimeException('Straßendaten fehlen.');
        $this->manifest=json_decode(file_get_contents($path),true,16,JSON_THROW_ON_ERROR);
    }
    public function timestamp(): ?string { return $this->manifest['osm_timestamp']??null; }
    public function classify(array $a,array $b,bool $endpointFragment = false): ?string
    {
        $ends=[sprintf('%.6f,%.6f',$a[0],$a[1]),sprintf('%.6f,%.6f',$b[0],$b[1])];sort($ends,SORT_STRING);$key=implode('|',$ends);
        $file=(int)floor(($a[0]+$b[0])/2*10).'_'.(int)floor(($a[1]+$b[1])/2*10).'.json';
        if (!isset($this->manifest['files'][$file])) return null;
        if (!isset($this->cache[$file])) {
            if (count($this->cache)>=2) array_shift($this->cache);
            $path=$this->directory.'/'.$file;
            if (!is_file($path)||filesize($path)>8388608) throw new RuntimeException('Straßendaten unvollständig.');
            $raw=file_get_contents($path);
            if (!hash_equals($this->manifest['files'][$file],hash('sha256',$raw))) throw new RuntimeException('Straßendaten inkonsistent.');
            $this->cache[$file]=json_decode($raw,true,8,JSON_THROW_ON_ERROR);
        }
        $kind=$this->cache[$file][$key]??null;
        if (in_array($kind,['motorway','urban'],true)) return $kind;
        if (!$endpointFragment) return null;
        // OSRM snaps start/end inside a road edge. Match only that contained fragment;
        // 0.2 m accounts for the six-decimal-degree response precision, not nearby roads.
        $matches=[];
        foreach ($this->cache[$file] as $geometry=>$candidate) {
            if (!in_array($candidate,['motorway','urban'],true)) continue;
            $ends=explode('|',$geometry); $c=array_map('floatval',explode(',',$ends[0])); $d=array_map('floatval',explode(',',$ends[1]));
            if (self::onSegment($a,$c,$d) && self::onSegment($b,$c,$d)) $matches[$candidate]=true;
        }
        return count($matches)===1?array_key_first($matches):null;
    }
    private static function onSegment(array $p,array $a,array $b): bool
    {
        if ($p[0]<min($a[0],$b[0])-0.000003 || $p[0]>max($a[0],$b[0])+0.000003 || $p[1]<min($a[1],$b[1])-0.000002 || $p[1]>max($a[1],$b[1])+0.000002) return false;
        $scale=111320*cos(deg2rad($p[1]));$dx=($b[0]-$a[0])*$scale;$dy=($b[1]-$a[1])*111320;
        $px=($p[0]-$a[0])*$scale;$py=($p[1]-$a[1])*111320;$square=$dx*$dx+$dy*$dy;
        if ($square<=0) return false;
        $t=max(0,min(1,($px*$dx+$py*$dy)/$square));
        return ($px-$t*$dx)**2+($py-$t*$dy)**2<=0.04;
    }

}
