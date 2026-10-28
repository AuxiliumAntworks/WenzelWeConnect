<?php
declare(strict_types=1);
namespace App\Services\Toll;
use App\Services\{CountryDisplayService,PaginationService};

final class TariffPresentation
{
    public static function page(array $input,OfficialTariffs $store): array
    {
        $countries=[];foreach(SourceCatalog::coverage() as $code=>$coverage)$countries[$code]=CountryDisplayService::name($code);asort($countries,SORT_NATURAL|SORT_FLAG_CASE);
        $country=is_string($input['country']??null)&&isset($countries[$input['country']])?$input['country']:'DE';
        $sources=array_filter(SourceCatalog::sources(),fn($s)=>$s['country']===$country);
        $sourceId=is_string($input['source']??null)&&isset($sources[$input['source']])?$input['source']:(array_key_first($sources)??'');
        $search=is_string($input['q']??null)?mb_substr(trim($input['q']),0,120):'';
        $snapshot=$sourceId!==''?$store->read($sourceId):null;$data=$snapshot['data']??null;$rows=[];
        foreach ($data['rates']??[] as $rate) {
            $dimensions=self::dimensions($rate['dimensions']);$amount=str_replace('.',',',$rate['amount']).' '.$rate['currency'].' / '.self::unit($rate['unit']);
            if($search!==''&&!str_contains(mb_strtolower($dimensions.' '.$amount),mb_strtolower($search)))continue;
            $rows[]=['dimensions'=>$dimensions,'amount'=>$amount,'tax'=>self::tax($rate['tax_treatment'])];
        }
        $pagination=PaginationService::state($input,count($rows),25);$rows=array_slice($rows,$pagination['offset'],$pagination['per_page']);
        $today=(new \DateTimeImmutable('now',new \DateTimeZone('Europe/Vienna')))->format('Y-m-d');
        $period=$data===null?'Kein Tarifstand verfügbar':(($data['valid_from']>$today)?'Zukünftiger Tarifstand':(($data['valid_to']!==null&&$data['valid_to']<$today)?'Abgelaufener Tarifstand':($data['valid_to']===null?'Kein veröffentlichtes Enddatum':'Datum liegt im veröffentlichten Gültigkeitszeitraum')));
        return compact('countries','country','sources','sourceId','search','snapshot','data','rows','pagination','period')+['ready'=>$store->ready()];
    }
    public static function sourceLabel(array $source): string
    {
        $labels=['pl-as'=>'A/S','pl-g'=>'G/GP','nl'=>'01.09.–31.12.2026','nl-rdw-2026-base'=>'01.07.–31.08.2026','nl-rdw-2026-reduced'=>'01.09.–31.12.2026','nl-rdw-2027'=>'2027','tr-1'=>'15 Temmuz / FSM','tr-2'=>'Osmangazi','tr-3'=>'Yavuz Sultan Selim','tr-4'=>'1915 Çanakkale'];
        return $source['publisher'].(isset($labels[$source['id']])?' · '.$labels[$source['id']]:'');
    }
    public static function dimensions(array $dimensions): string
    {
        $labels=['vehicle'=>'Fahrzeug','region'=>'Gebiet','weight_band'=>'Gewicht','weight_axle_band'=>'Gewicht / Achsen','weight_kg_band'=>'Gewicht (kg)','axles'=>'Achsen','euro_class'=>'Euro-Klasse','co2_class'=>'CO₂-Klasse','levy_band'=>'Levy-Gruppe','road_class'=>'Straßenklasse','vehicle_class'=>'Fahrzeugklasse','bridge'=>'Brücke'];
        $values=['truck'=>'Lkw','Wallonië (excl. btw)'=>'Wallonien','Vlaanderen'=>'Flandern','Brussel - autosnelweg'=>'Brüssel · Autobahnen','Brussel - binnenstedelijk gebied*'=>'Brüssel · Stadtstraßen*','ZEV'=>'Emissionsfrei (ZEV)'];$out=[];
        foreach($dimensions as $key=>$value)$out[]=($labels[$key]??$key).': '.($values[(string)$value]??(string)$value);
        return implode(' · ',$out);
    }
    private static function unit(string $unit): string {return ['km'=>'km','day'=>'Tag','week'=>'Woche','month'=>'Monat','year'=>'Jahr','crossing'=>'Überfahrt'][$unit]??$unit;}
    private static function tax(string $tax): string {return ['excludes_20_percent_vat'=>'zzgl. 20 % USt.','excludes_vat'=>'zzgl. USt.','includes_vat'=>'inkl. USt.','not_subject_to_vat'=>'nicht umsatzsteuerpflichtig','not_stated_in_table'=>'Steuerbehandlung in der Quelle nicht angegeben'][$tax]??$tax;}
    public static function timestamp(?string $date): string
    {
        if($date===null)return 'Nicht angegeben';
        return (new \DateTimeImmutable($date,new \DateTimeZone('UTC')))->setTimezone(new \DateTimeZone('Europe/Vienna'))->format('d.m.Y H:i').' Uhr (Wien)';
    }
    public static function date(?string $date): string {return $date===null?'Enddatum nicht angegeben':implode('.',array_reverse(explode('-',$date)));}
}
