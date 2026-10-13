<?php
declare(strict_types=1);
namespace App\Tenancy;

use App\Services\OfferBlockDataService;
use App\Services\OfferBlockEditorRegistry;
use App\Views\OfferBlockRenderer;
use DomainException;

/** Structured saved scales only. An explicitly cleared scale never reloads defaults. */
final class TenantOfferPdfScale
{
    public function prepare(array $block,array $data): array
    {
        if(OfferBlockEditorRegistry::kind($block)!=='scale')throw new DomainException('Kein PDF-Staffelbaustein.');
        $raw=$block['library_default_data_json']??$block['default_data_json']??'';$defaults=[];
        if($raw!==''){
            try{$defaults=json_decode($raw,true,64,JSON_THROW_ON_ERROR);}catch(\JsonException $error){throw new DomainException('Ungültiger Staffel-Vorlagenstand.',0,$error);}
            if(!is_array($defaults))throw new DomainException('Ungültiger Staffel-Vorlagenstand.');
        }
        $touched=$data['scale_rows_touched']??false;
        if(!in_array($touched,[true,false,0,1,'0','1'],true))throw new DomainException('Ungültiger Staffel-Bearbeitungsstand.');
        $keys=['scale_headers','source_url','adjustment_timing','free_fields'];
        if(!$touched)$keys[]='scale_rows';
        foreach($keys as $key)if((!isset($data[$key])||$data[$key]===''||$data[$key]===[])&&array_key_exists($key,$defaults))$data[$key]=$defaults[$key];
        if(strlen(json_encode($data,JSON_THROW_ON_ERROR))>2*1024*1024)throw new DomainException('Staffeldaten sind zu groß.');
        $rows=$data['scale_rows']??[];$headers=$data['scale_headers']??[];
        if(!is_array($rows)||!array_is_list($rows)||!is_array($headers)||!array_is_list($headers))throw new DomainException('Legacy-Staffeltext ist noch nicht angeschlossen.');
        foreach($headers as $header)if(!is_scalar($header)||trim((string)$header)==='')throw new DomainException('Ungültige Staffelüberschrift.');
        foreach($rows as $row){
            if(!is_array($row)||!array_is_list($row))throw new DomainException('Legacy-Staffelzeilen sind noch nicht angeschlossen.');
            if(count($row)===1&&is_string($row[0])&&preg_match('/^\s*\{\s*"/',$row[0]))throw new DomainException('Legacy-Editorstaffel ist noch nicht angeschlossen.');
            foreach($row as $cell)if(!is_scalar($cell)&&$cell!==null)throw new DomainException('Ungültiger Staffelwert.');
        }
        $data['scale_headers']=OfferBlockDataService::scaleHeadersForOutput(['scale_headers'=>$headers],$block);
        $data['scale_rows']=$rows;
        foreach(['source_url','adjustment_timing'] as $key)if(isset($data[$key])&&!is_scalar($data[$key]))throw new DomainException('Ungültige Staffelzusatzinfo.');
        if(isset($data['free_fields'])&&!is_array($data['free_fields']))throw new DomainException('Ungültige Staffelzusatzinfo.');
        foreach($data['free_fields']??[] as $value)if(!is_scalar($value)&&$value!==null)throw new DomainException('Ungültige Staffelzusatzinfo.');
        // Do not parse/revive a legacy pipe table as ordinary text after explicit clearing.
        $content=(string)($block['content']??'');
        if(OfferBlockDataService::scaleContentLooksLikeOnlyRows($content)&&!$rows&&!$touched)throw new DomainException('Legacy-Staffelimport muss vor PDF-Ausgabe in strukturierte Zeilen überführt werden.');
        return $data;
    }

    public function render(array $block,array $data): string
    {
        $rows=$data['scale_rows'];
        $headerDivider=OfferBlockEditorRegistry::isFuelSurcharge($block)||OfferBlockEditorRegistry::isAdditionalCosts($block)||OfferBlockEditorRegistry::isLengthSurcharge($block);
        $compactRows=OfferBlockEditorRegistry::hasCompactPdfRows($block);
        $html=$rows?(new TenantOfferPdfTable())->renderGrid($data['scale_headers'],$rows,$headerDivider,$compactRows,OfferBlockEditorRegistry::isFuelSurcharge($block),OfferBlockEditorRegistry::hasFlushLeftPdfRows($block),OfferBlockEditorRegistry::isLengthSurcharge($block)?[2]:[],OfferBlockEditorRegistry::codeValue($block)==='surcharge.svs'):'';
        if(OfferBlockEditorRegistry::isFuelSurcharge($block))$html.=OfferBlockRenderer::additionalInfoHtml($data);
        return $html;
    }
}
