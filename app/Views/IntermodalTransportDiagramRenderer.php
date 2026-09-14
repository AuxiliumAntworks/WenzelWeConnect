<?php
declare(strict_types=1);
namespace App\Views;

use App\Core\Database;
use App\Services\IntermodalDiagramAssetService;

final class IntermodalTransportDiagramRenderer
{
    public static function html(array $relations): string
    {
        $icons=IntermodalDiagramAssetService::icons(Database::pdo());
        $color=static function(string $key,string $default): string {
            $value=function_exists('design_setting_value')?\design_setting_value($key,$default):$default;
            return preg_match('/^#[a-f0-9]{6}$/i',$value)?$value:$default;
        };
        $theme=['dark'=>$color('color_background_dark','#111429'),'primary'=>$color('color_primary','#82bc21')];
        $margin=static fn(string $side): float=>max(0,min(70,(float)(function_exists('offer_setting_value')?\offer_setting_value('pdf_margin_'.$side.'_mm','15'):15)));
        $width=210-$margin('left')-$margin('right');
        $diagrams=[];
        foreach (array_values($relations) as $index=>$relation) {
            $sender=array_values($relation['sender_stops'] ?? []);
            $recipient=array_values($relation['recipient_stops'] ?? []);
            $stations=[
                self::station('Beladestelle',$sender[0] ?? [],max(0,count($sender)-1)),
                self::station('Terminal Vorlauf',$relation['from_terminal'] ?? []),
                self::station('Terminal Nachlauf',$relation['to_terminal'] ?? []),
                self::station('Entladestelle',$recipient?end($recipient):[],max(0,count($recipient)-1)),
            ];
            $diagrams[]=(new ViewRenderer())->render('intermodal/transport-diagram-pdf',compact('stations','index','icons','theme','width'));
        }
        return implode('',$diagrams);
    }

    private static function station(string $label,array $row,int $additional=0): array
    {
        $place=trim(trim((string)($row['zip'] ?? '')).' '.trim((string)($row['city'] ?? '')));
        $country=strtoupper(trim((string)($row['country'] ?? $row['country_code'] ?? '')));
        return [
            'label'=>$label,'name'=>trim((string)($row['name'] ?? '')),
            'street'=>trim((string)($row['street'] ?? '')),
            'place'=>implode(' · ',array_filter([$country,$place],static fn($v)=>$v!=='')),
            'additional'=>$additional,
        ];
    }
}
