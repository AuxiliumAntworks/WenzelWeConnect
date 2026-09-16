<?php
declare(strict_types=1);
namespace App\Services;
use PDO;

final class IntermodalDiagramPresentationService
{
    public static function data(PDO $pdo): array
    {
        $icons=IntermodalDiagramAssetService::icons($pdo);
        $color=static function(string $key,string $default) use ($pdo): string {
            $value=is_callable('App\\Services\\SettingsReader::design')?\App\Services\SettingsReader::design($pdo, $key,$default):$default;
            return preg_match('/^#[a-f0-9]{6}$/i',$value)?$value:$default;
        };
        $theme=['dark'=>$color('color_background_dark','#111429'),'primary'=>$color('color_primary','#82bc21')];
        $margin=static fn(string $side): float=>max(0,min(70,(float)(is_callable('App\\Services\\SettingsReader::offer')?\App\Services\SettingsReader::offer($pdo, 'pdf_margin_'.$side.'_mm','15'):15)));
        $width=210-$margin('left')-$margin('right');
        return compact('icons','theme','width');
    }
}
