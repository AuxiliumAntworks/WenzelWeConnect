<?php
declare(strict_types=1);
namespace App\Services;

final class MailOfferDataService
{
    public static function note(array $review): string
    {
        $a=$review['analysis'];
        $lines=['KI-Auswertung der Kundenanfrage', $a['summary']];
        foreach($a['services'] as $service)$lines[]='Leistung: '.$service['description'];
        foreach($a['relations'] as $index=>$relation){
            $lines[]='Relation '.($index+1).' ('.$relation['type'].')';
            foreach(['sender'=>'Abholung','recipient'=>'Lieferung'] as $side=>$label){
                $stop=$relation[$side];$stop['country']=CountryDisplayService::name($stop['country']);
                $lines[]=$label.': '.implode(', ',array_filter($stop));
            }
            foreach($relation['positions'] as $p){
                $lines[]='Ladung: '.implode(' · ',array_filter([
                    $p['quantity']!==''?$p['quantity'].' '.$p['loading_unit_code']:$p['loading_unit_code'],
                    $p['length_cm']!==''?'Länge '.$p['length_cm'].' cm':'',$p['width_cm']!==''?'Breite '.$p['width_cm'].' cm':'',
                    $p['height_cm']!==''?'Höhe '.$p['height_cm'].' cm':'',$p['weight_kg']!==''?$p['weight_kg'].' kg':'',$p['description']]));
            }
            if($relation['note']!=='')$lines[]=$relation['note'];
        }
        if($a['loading_date_from']!=='')$lines[]='Ladedatum von: '.$a['loading_date_from'];
        if($a['loading_date_to']!=='')$lines[]='Ladedatum bis: '.$a['loading_date_to'];
        if($a['questions'])$lines[]="Rückfragen der Analyse:\n".implode("\n",$a['questions']);
        if($review['clarification']!=='')$lines[]="Klarstellung des Bearbeiters:\n".$review['clarification'];
        return implode("\n",array_filter($lines));
    }
    public static function relations(array $review,string $type): array
    {
        $rows=[];
        foreach($review['analysis']['relations'] as $r){
            if($r['type']!==$type)continue;
            $positions=[];
            foreach($r['positions'] as $p)$positions[]=$p+['dimensions'=>$p['length_cm']!==''&&$p['width_cm']!==''?$p['length_cm'].' × '.$p['width_cm']:'','price'=>''];
            if(!$positions)$positions=[['quantity'=>'','loading_unit_code'=>'','dimensions'=>'','height_cm'=>'','weight_kg'=>'','price'=>'']];
            $rows[]=['sender_stops'=>[$r['sender']],'recipient_stops'=>[$r['recipient']],'positions'=>$positions,'description'=>$r['note'],
                'quantity'=>'','trailer'=>'','loading_type'=>'define','loading_type_other'=>'','price'=>''];
        }
        return $rows;
    }
    public static function spotRows(array $review,array $units): array
    {
        $rows=[];
        foreach($review['analysis']['relations'] as $index=>$r){
            if($r['type']==='unknown')continue;
            // Legacy spot editors assume AT for empty countries. Keep incomplete routes in the
            // review notes until explicitly clarified instead of creating misleading spot rows.
            if($r['sender']['country']===''||$r['recipient']['country']==='')continue;
            $positions=$r['type']==='ftl'?[[]]:$r['positions'];
            foreach($positions as $p)$rows[]=[
                'spot_type'=>$r['type'],'relation_key'=>'mail_'.($index+1),
                'sender_stops'=>[$r['sender']],'recipient_stops'=>[$r['recipient']],
                'sender_country'=>$r['sender']['country'],'sender_zip'=>$r['sender']['zip'],
                'recipient_country'=>$r['recipient']['country'],'recipient_zip'=>$r['recipient']['zip'],
                'quantity'=>$p['quantity']??'','loading_unit_code'=>$p['loading_unit_code']??'',
                'loading_unit_label'=>$units[$p['loading_unit_code']??'']??'',
                'dimensions'=>!empty($p['length_cm'])&&!empty($p['width_cm'])?$p['length_cm'].' × '.$p['width_cm']:'',
                'pallet_height_cm'=>$p['height_cm']??'','weight_kg'=>$p['weight_kg']??'',
                'description'=>trim(($p['description']??'')."\n".$r['note']),'price'=>'','trailer'=>'','loading_type'=>'define',
            ];
        }
        return $rows;
    }
}
