<?php
declare(strict_types=1);
namespace App\Tenancy;

use App\Views\OfferServiceOptionsRenderer;
use DomainException;

/** Strict stored service scale rows; no permissive text parsing or discarded fields. */
final class TenantOfferPdfServiceScales
{
    public function rows(array $item): array
    {
        $raw=$item['scale_rows']??$item['scale_json']??[];
        if(is_string($raw)){
            if(trim($raw)==='')return [];
            try{$raw=json_decode($raw,true,32,JSON_THROW_ON_ERROR);}catch(\JsonException $error){throw new DomainException('Leistungsstaffel benötigt strukturierte Zeilen.',0,$error);}
        }
        if(!is_array($raw)||!array_is_list($raw)||count($raw)>2000)throw new DomainException('Ungültige oder zu große Leistungsstaffel.');
        $result=[];$bytes=0;
        $aliases=['label'=>'staffel','runtime'=>'transit_time','price'=>'value','note'=>'hint'];
        foreach($raw as $row){
            if(!is_array($row)||array_diff(array_keys($row),[...array_keys($aliases),...array_values($aliases)]))throw new DomainException('Unbekannte Leistungsstaffel-Felder.');
            $clean=[];
            foreach($aliases as $key=>$alias){
                foreach([$key,$alias] as $field)if(array_key_exists($field,$row)&&(!is_scalar($row[$field])&&$row[$field]!==null))throw new DomainException('Ungültiger Leistungsstaffelwert.');
                if(isset($row[$key],$row[$alias])&&trim((string)$row[$key])!==trim((string)$row[$alias]))throw new DomainException('Widersprüchliche Leistungsstaffelwerte.');
                $value=trim((string)($row[$key]??$row[$alias]??''));$bytes+=strlen($value);
                if(strlen($value)>4000||$bytes>2*1024*1024||!mb_check_encoding($value,'UTF-8'))throw new DomainException('Ungültiger oder zu langer Leistungsstaffeltext.');
                $clean[$key]=$value;
            }
            if(implode('',$clean)!=='')$result[]=$clean;
        }
        return $result;
    }

    /** One existing three-column row per chunk keeps long scales pageable inside service tables. */
    public function chunks(array $item,float $base,float $small,bool $transit=false): array
    {
        $chunks=[];
        foreach(array_chunk($item['scale_rows']??[],3) as $rows)$chunks[]=OfferServiceOptionsRenderer::scaleRowsPdfHtml(['scale_rows'=>$rows],$base,$small,$transit);
        return $chunks;
    }
}
