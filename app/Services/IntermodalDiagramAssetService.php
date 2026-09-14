<?php
declare(strict_types=1);
namespace App\Services;

use PDO;
use Throwable;

/** Local, reusable PDF icons. No remote image requests during PDF generation. */
final class IntermodalDiagramAssetService
{
    public const DEFINITIONS = [
        'truck'=>['asset'=>'pdf_intermodal_truck_icon_asset','file'=>'pdf_intermodal_truck_icon_file','label'=>'Intermodal: LKW-Symbol'],
        'train'=>['asset'=>'pdf_intermodal_train_icon_asset','file'=>'pdf_intermodal_train_icon_file','label'=>'Intermodal: Lok-Symbol'],
    ];

    public static function defaultPath(string $mode): string
    {
        return dirname(__DIR__, 2).'/public/assets/pdf/intermodal/'.($mode==='train'?'train':'truck').'.svg';
    }

    public static function icons(PDO $pdo): array
    {
        $icons=[];
        foreach (self::DEFINITIONS as $mode=>$definition) {
            $path=null;
            try {
                $stmt=$pdo->prepare('SELECT file_path FROM branding_assets WHERE asset_key=:key AND is_active=1 LIMIT 1');
                $stmt->execute([':key'=>$definition['asset']]);
                $relative=$stmt->fetchColumn();
                $candidate=is_string($relative)?realpath(dirname(__DIR__,2).'/'.$relative):false;
                $root=realpath(dirname(__DIR__,2).'/storage/branding');
                if ($candidate && $root && str_starts_with($candidate,$root.DIRECTORY_SEPARATOR) && is_readable($candidate)) { $path=$candidate; }
            } catch (Throwable) { /* Installations without custom branding use bundled icons. */ }
            $icons[$mode]=self::image($path) ?? self::image(self::defaultPath($mode));
        }
        return $icons;
    }

    /** Size icons proportionally within the same 7 x 7 mm box. */
    private static function image(?string $path): ?array
    {
        if (!$path || !is_file($path) || filesize($path)>1048576) { return null; }
        if (strtolower(pathinfo($path,PATHINFO_EXTENSION))==='svg') {
            try {
                $doc=new \DOMDocument();
                $doc->loadXML(SvgSanitizer::sanitizeFile($path),LIBXML_NONET);
                $svg=$doc->documentElement;
                $box=preg_split('/[\s,]+/',trim($svg->getAttribute('viewBox')));
                $w=count($box)===4?(float)$box[2]:(float)$svg->getAttribute('width');
                $h=count($box)===4?(float)$box[3]:(float)$svg->getAttribute('height');
            } catch (Throwable) { return null; }
        } else {
            $size=@getimagesize($path);
            if (!$size || !in_array($size[2],[IMAGETYPE_PNG,IMAGETYPE_JPEG,IMAGETYPE_WEBP],true)) { return null; }
            [$w,$h]=$size;
        }
        if ($w<=0 || $h<=0) { return null; }
        $scale=7/max($w,$h);
        return ['path'=>$path,'width'=>round($w*$scale,3),'height'=>round($h*$scale,3)];
    }
}
