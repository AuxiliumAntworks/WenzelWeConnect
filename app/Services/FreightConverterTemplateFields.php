<?php
declare(strict_types=1);
namespace App\Services;

/** Display provenance for the versioned parser paths; does not change conversion rules. */
final class FreightConverterTemplateFields
{
    public static function display(array $template): array
    {
        $editable=FreightConverterTemplates::fields($template);$fields=[];
        foreach(['name','signatur','signaturAlle','auftraggeberGp','customerId'] as $key)if(isset($editable[$key]))$fields[$key]=$editable[$key]+['wide'=>$key==='signaturAlle'||($key==='name'&&!isset($editable['signatur']))];
        foreach(FreightConverterDocumentTemplates::KEYS as $key){
            $fixed=isset($editable['fest__'.$key])?'fest__'.$key:(isset($editable['regel__'.$key])?'regel__'.$key:null);
            if($fixed){$fields[$fixed]=$editable[$fixed]+['output'=>$key,'status'=>'Fester Wert'];continue;}
            [$status,$value]=self::source($template,$key);
            $fields['display__'.$key]=['label'=>FreightConverterTemplates::label($key),'required'=>false,'disabled'=>true,'status'=>$status,'displayValue'=>$value,'output'=>$key];
        }
        return $fields;
    }
    private static function source(array $t,string $key): array
    {
        $kind=$t['quelle']??'pdf';$rule=$t['regeln'][$key]??[];
        if($kind==='ergaenzung')return [in_array($key,['ladedatum','entladedatum','entladezeit','gewicht'],true)?'Aus Import · Ergänzungsdatei':'Nicht verwendet',''];
        if(($t['nachbearbeitung']??'')==='pengg'&&in_array($key,['ladedatum','entladedatum','entladezeit','gewicht'],true))return ['Aus Import · ergänzende Excel-Datei',''];
        if($kind==='pdf'&&in_array($key,['adr','fixtermin'],true))return ['Aus Import',''];
        if($kind==='pdf'&&$rule&&($rule['typ']??'')!=='leer')return [($rule['typ']??'')==='werktage'?'Aus Import berechnet':'Aus Import',''];
        if($kind==='bleidispo'&&in_array($key,['ladedatum','entladedatum','abrechnungsreferenz'],true))return ['Aus Import',''];
        if($kind==='pbdispo'){
            if($key==='entladedatum')return ['Aus Import berechnet',''];
            if(in_array($key,['ladedatum','ladenummer','abrechnungsreferenz'],true))return ['Aus Import',''];
        }
        if($kind==='lieferplan'){
            if(in_array($key,['entladestelle','entladeort'],true))return ['Aus Import · Zielzuordnung',''];
            if(in_array($key,['ladedatum','ladezeit','entladedatum','entladezeit'],true))return ['Aus Import',''];
        }
        if($kind==='allgemeinExcel'){
            if($key==='palettentausch')return ['Programmstandard','Nein'];
            if(in_array($key,['ladestelle','ladeort','entladestelle','entladeort','ladedatum','ladezeit','entladedatum','entladezeit','ladenummer','entladenummer','abrechnungsreferenz','adr','gewicht','auftraggeber','fixtermin'],true))return ['Aus Import',''];
        }
        $derived=['absender'=>'Ladestelle','absenderort'=>'Ladeadresse','empfaenger'=>'Entladestelle','empfaengerort'=>'Entladeadresse'];
        if(isset($derived[$key]))return ['Aus '.$derived[$key],''];
        return ['Nicht verwendet',''];
    }
}
