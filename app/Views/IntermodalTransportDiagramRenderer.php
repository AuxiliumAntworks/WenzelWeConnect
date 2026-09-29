<?php
declare(strict_types=1);
namespace App\Views;


final class IntermodalTransportDiagramRenderer
{
    public static function html(array $relations, array $presentation): string
    {
        extract($presentation, EXTR_SKIP);
        $countries=is_array($presentation['countries']??null)?$presentation['countries']:null;
        $diagrams=[];
        foreach (array_values($relations) as $index=>$relation) {
            $sender=array_values($relation['sender_stops'] ?? []);
            $recipient=array_values($relation['recipient_stops'] ?? []);
            $stations=[
                self::station('Beladestelle',$sender[0] ?? [],max(0,count($sender)-1),$countries),
                self::station('Terminal Vorlauf',$relation['from_terminal'] ?? [],0,$countries),
                self::station('Terminal Nachlauf',$relation['to_terminal'] ?? [],0,$countries),
                self::station('Entladestelle',$recipient?end($recipient):[],max(0,count($recipient)-1),$countries),
            ];
            $diagrams[]=(new ViewRenderer())->render('intermodal/transport-diagram-pdf',compact('stations','index','icons','theme','width'));
        }
        return implode('',$diagrams);
    }

    private static function station(string $label,array $row,int $additional=0,?array $countries=null): array
    {
        $place=trim(trim((string)($row['zip'] ?? '')).' '.trim((string)($row['city'] ?? '')));
        $code=strtoupper(trim((string)($row['country'] ?? $row['country_code'] ?? '')));
        $country=$countries===null?\App\Services\CountryDisplayService::name($code):(string)($countries[$code]??'');
        return [
            'label'=>$label,'name'=>trim((string)($row['name'] ?? '')),
            'street'=>trim((string)($row['street'] ?? '')),
            'place'=>implode(' · ',array_filter([$country,$place],static fn($v)=>$v!=='')),
            'additional'=>$additional,
        ];
    }
}
