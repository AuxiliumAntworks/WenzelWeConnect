<?php
declare(strict_types=1);
namespace App\Services;

use RuntimeException;

/** Bounded static tile composition; no browser screenshot or address transmission. */
final class AddressMapImageService
{
    public static function groups(array $rows): array
    {
        $groups=[];
        foreach($rows as $row) if($row['status']==='located') {
            $key=$row['lat'].','.$row['lng'];
            if(!isset($groups[$key]))$groups[$key]=['number'=>count($groups)+1,'lat'=>$row['lat'],'lng'=>$row['lng'],'lines'=>[]];
            $groups[$key]['lines'][]=$row['line'];
        }
        return array_values($groups);
    }

    public function plan(array $rows): array
    {
        $points=self::groups($rows);if(!$points)throw new RuntimeException('Keine Kartenpunkte vorhanden.');
        $w=1200;$h=720;$pad=45;
        for($z=12;$z>=0;$z--){
            $xs=[];$ys=[];
            foreach($points as &$p){[$p['px'],$p['py']]=IntermodalMapService::webMercatorPixel($p['lat'],$p['lng'],$z);$xs[]=$p['px'];$ys[]=$p['py'];}unset($p);
            if(max($xs)-min($xs)<=$w-2*$pad && max($ys)-min($ys)<=$h-2*$pad)break;
        }
        return ['w'=>$w,'h'=>$h,'zoom'=>$z,'originX'=>(min($xs)+max($xs)-$w)/2,'originY'=>(min($ys)+max($ys)-$h)/2,'points'=>$points];
    }

    public function render(array $rows,?callable $tileLoader=null): string
    {
        if(!function_exists('imagecreatetruecolor'))throw new RuntimeException('Die PHP-Erweiterung GD wird für den Kartenexport benötigt.');
        $plan=$this->plan($rows);extract($plan);$n=2**$zoom;$jobs=[];
        for($tx=(int)floor($originX/256);$tx<=(int)floor(($originX+$w-1)/256);$tx++){
            for($ty=(int)floor($originY/256);$ty<=(int)floor(($originY+$h-1)/256);$ty++){
                if($ty>=0 && $ty<$n){$x=(($tx%$n)+$n)%$n;$jobs[]=[$zoom,$x,$ty,$tx];}
            }
        }
        $tiles=($tileLoader ?? [IntermodalMapService::class,'osmFetchTiles'])(array_map(fn($j)=>array_slice($j,0,3),$jobs));
        $canvas=imagecreatetruecolor($w,$h);
        $background=imagecolorallocate($canvas,234,237,242);imagefill($canvas,0,0,$background);
        foreach($jobs as [$z,$x,$y,$tx]){
            $bytes=$tiles[$z.'_'.$x.'_'.$y]??'';$tile=$bytes!==''?@imagecreatefromstring($bytes):false;
            if(!$tile || imagesx($tile)!==256 || imagesy($tile)!==256)throw new RuntimeException('Die Kartengrundlage konnte nicht vollständig geladen werden. Bitte erneut versuchen.');
            imagecopy($canvas,$tile,(int)round($tx*256-$originX),(int)round($y*256-$originY),0,0,256,256);
        }
        $green=imagecolorallocate($canvas,130,188,33);$dark=imagecolorallocate($canvas,17,20,41);
        foreach($points as $p){
            $x=(int)round($p['px']-$originX);$y=(int)round($p['py']-$originY);$label=(string)$p['number'];
            $radius=max(13,(int)ceil(strlen($label)*imagefontwidth(4)/2)+4);
            imagefilledellipse($canvas,$x,$y,2*$radius+4,2*$radius+4,$dark);imagefilledellipse($canvas,$x,$y,2*$radius,2*$radius,$green);
            imagestring($canvas,4,$x-(int)(strlen($label)*imagefontwidth(4)/2),$y-8,$label,$dark);
        }
        ob_start();imagepng($canvas,null,6);$png=ob_get_clean();
        if(!is_string($png) || $png==='')throw new RuntimeException('Kartenbild konnte nicht erzeugt werden.');
        return $png;
    }
}
