<?php
declare(strict_types=1);
namespace App\Tenancy;

use App\Services\OfferBlockEditorRegistry;
use App\Views\ViewRenderer;
use DomainException;

/** Receives a block hydrated by TenantOfferPdfStructure, never loads live template defaults. */
final class TenantOfferPdfTable
{
    public function render(array $block,array $data): string
    {
        if(OfferBlockEditorRegistry::kind($block)!=='table'||OfferBlockEditorRegistry::isFreightMatrix($block))throw new DomainException('Kein allgemeiner PDF-Tabellenbaustein.');
        $raw=$block['library_default_data_json']??$block['default_data_json']??'';$defaults=[];
        if($raw!==''){
            try{$defaults=json_decode($raw,true,64,JSON_THROW_ON_ERROR);}catch(\JsonException $error){throw new DomainException('Ungültiger Tabellen-Vorlagenstand.',0,$error);}
            if(!is_array($defaults))throw new DomainException('Ungültiger Tabellen-Vorlagenstand.');
        }
        // Preserve the existing table default policy, using captured values only.
        // A table row list saved in the offer (table_rows_touched) stays as saved, even when empty.
        foreach(!empty($data['table_rows_touched'])?['table_headers']:['table_headers','table_rows'] as $key){
            if((!array_key_exists($key,$data)||$data[$key]===null||$data[$key]===''||$data[$key]===[])&&array_key_exists($key,$defaults))$data[$key]=$defaults[$key];
        }
        return $this->renderGrid($data['table_headers']??[],$data['table_rows']??[],OfferBlockEditorRegistry::isAdditionalCosts($block)||OfferBlockEditorRegistry::isLengthSurcharge($block),OfferBlockEditorRegistry::hasCompactPdfRows($block),false,OfferBlockEditorRegistry::hasFlushLeftPdfRows($block),OfferBlockEditorRegistry::isLengthSurcharge($block)?[2]:[]);
    }

    public function renderGrid(mixed $headers,mixed $rows,bool $headerDivider = false,bool $compactRows = false,bool $fuelNotesFullWidth = false,bool $flushLeft = false,array $rightAlignedColumns = [],bool $headerRowDivider = false): string
    {
        if(!is_array($headers)||!array_is_list($headers)||!is_array($rows)||!array_is_list($rows)||count($headers)>32||count($rows)>2000)throw new DomainException('Ungültige oder zu große PDF-Tabelle.');
        if(!$headers){if($rows)throw new DomainException('Tabellenüberschriften fehlen.');return '';}
        $bytes=0;
        $cell=static function(mixed $value)use(&$bytes):string{
            if((!is_scalar($value)&&$value!==null)||(is_float($value)&&!is_finite($value)))throw new DomainException('Ungültiger PDF-Tabellenwert.');
            $value=(string)$value;$bytes+=strlen($value);
            if(strlen($value)>20000||$bytes>2*1024*1024||!mb_check_encoding($value,'UTF-8'))throw new DomainException('Ungültiger oder zu großer PDF-Tabellenwert.');
            return $value;
        };
        $headers=array_map($cell,$headers);
        foreach($rows as &$row){
            if(!is_array($row)||!array_is_list($row))throw new DomainException('PDF-Tabellenzeile passt nicht zu den Spalten.');
            // 27.11.2026 (Wenzel-Umschaltung): wie im bisherigen Weg (offers/blocks/table-pdf gibt nur Spalten mit Überschrift aus)
            // werden überzählige Zellen nicht ausgegeben statt die PDF-Erstellung abzubrechen; Werte werden weiter geprüft.
            $row=array_pad(array_slice(array_map($cell,$row),0,count($headers)),count($headers),'');
        }unset($row);
        return (new ViewRenderer())->render('offers/blocks/table-pdf',compact('headers','rows','headerDivider','headerRowDivider','compactRows','fuelNotesFullWidth','flushLeft','rightAlignedColumns'));
    }
}
