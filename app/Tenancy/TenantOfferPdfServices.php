<?php
declare(strict_types=1);
namespace App\Tenancy;

use App\Services\OfferBlockEditorRegistry;
use App\Services\OfferServiceOptionsService;
use App\Views\ViewRenderer;
use DomainException;

/** Explicit saved service values only; never expands a live service catalog or linked price. */
final class TenantOfferPdfServices
{
    public function items(array $block,array $data): array
    {
        if(OfferBlockEditorRegistry::isAdditionalServices($block)&&!OfferServiceOptionsService::additionalServicesUseOfferSnapshot($data))throw new DomainException('Zusatzleistungen benötigen einen gespeicherten Angebotsstand.');
        $items=$data['service_options']??null;
        if(!is_array($items)||!array_is_list($items)||count($items)>500)throw new DomainException('Gespeicherte PDF-Leistungen fehlen oder sind ungültig.');
        if(!$items&&!empty($data['selected_service_id']))throw new DomainException('Ausgewählter Leistungskatalog ist noch nicht im PDF-Stand aufgelöst.');
        if(strlen(json_encode($items,JSON_THROW_ON_ERROR))>2*1024*1024)throw new DomainException('PDF-Leistungsstand ist zu groß.');
        foreach($items as &$item){
            if(!is_array($item))throw new DomainException('Ungültige PDF-Leistung.');
            if(isset($item['service_type'])&&(!is_string($item['service_type'])||!array_key_exists($item['service_type'],\App\Services\OfferServiceCatalogService::typeOptions())))throw new DomainException('Ungültige PDF-Leistungstypkategorie.');
            foreach(['title','description','transit_time','price_note','price_value','minimum_value','price_mode'] as $field){
                if(isset($item[$field])&&(!is_scalar($item[$field])||!mb_check_encoding((string)$item[$field],'UTF-8')))throw new DomainException('Ungültiger PDF-Leistungswert.');
            }
            $link=$item['linked_service_option_id']??0;
            if(!in_array($link,[null,'',0,'0'],true)&&filter_var($link,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]])===false)throw new DomainException('Ungültiger Leistungsbezug.');
            $item['linked_service_option_id']=(int)$link;
            $item['scale_rows']=(new TenantOfferPdfServiceScales())->rows($item);
            unset($item['scale_json']);
            $item['price_mode']=$item['price_mode']??'absolute';
            if(!OfferServiceOptionsService::priceModeAllowed($item['price_mode'], \App\Services\OfferServiceParameterTexts::snapshot($item['price_texts'] ?? null)))throw new DomainException('Ungültiger PDF-Leistungspreistyp.');
            // 27.11.2026 (Wenzel-Umschaltung, alle Mandanten): Textwerte wie „15,00 €“ gibt der bisherige Weg unverändert aus
            // (OfferServiceOptionsService::priceToTwoDecimals); Typ- und UTF-8-Prüfung oben bleiben.
            foreach(['price_value','minimum_value'] as $field){
                $value=trim((string)($item[$field]??''));$numeric=str_replace([' ', ','],['','.'],$value);
                if($value!==''&&is_numeric($numeric)&&!is_finite((float)$numeric))throw new DomainException('Ungültiger PDF-Leistungspreis.');
            }
            if(!in_array($item['included']??false,[false,true,0,1,'0','1'],true))throw new DomainException('Ungültiger Leistungsstatus.');
            $countries=$item['countries']??[];
            if(!is_array($countries)||!array_is_list($countries))throw new DomainException('Ungültige Leistungsländer.');
            foreach($countries as &$country){
                if(!is_string($country)||!preg_match('/^[A-Z]{2}$/D',strtoupper(trim($country))))throw new DomainException('Ungültiges Leistungsland.');
                $country=strtoupper(trim($country));
            }unset($country);
            $item['countries']=array_values(array_unique($countries));
            if(trim((string)($item['title']??''))==='')throw new DomainException('Gespeicherte Leistungsbezeichnung fehlt.');
        }unset($item);
        return $items;
    }

    public function render(array $stand,array $block,array $items): string
    {
        TenantOfferPdfLayout::assertStand($stand);if(!$items)return '';
        $countryOptions=$stand['destination_countries']??[];
        foreach($items as $item)foreach($item['countries'] as $code)if(!isset($countryOptions[$code])||!is_string($countryOptions[$code])||trim($countryOptions[$code])==='')throw new DomainException('Erfasster Leistungs-Ländername fehlt.');
        $references=$stand['service_references']??null;
        foreach($items as $item){
            $id=(int)($item['linked_service_option_id']??0);if(!$id)continue;
            if(!is_array($references)||(int)($references['tenant_id']??0)!==(int)$stand['tenant_id']
                ||(int)($references['items'][$id]['id']??0)!==$id||!is_string($references['items'][$id]['title']??null)||trim($references['items'][$id]['title'])==='')throw new DomainException('Freigegebener Leistungsbezug fehlt im PDF-Stand.');
        }
        $priceLabelRenderer=static function(array $item)use($references):string{
            $id=(int)($item['linked_service_option_id']??0);
            $label=$id?'zzgl. '.trim($references['items'][$id]['title']):trim((string)($item['price_note']??''));
            return \App\Views\OfferServiceOptionsRenderer::priceLabel($item,$label);
        };
        $typography=TenantOfferPdfSettings::typography($stand);
        $capturedBaseFontSize=$typography['base'];$capturedDescriptionFontSize=$typography['description'];
        $descriptionRenderer=fn(string $description)=>(new TenantOfferPdfText())->render($description,$stand);
        $scaleRenderer=fn(array $item,float $base,float $small,bool $transit=false)=>(new TenantOfferPdfServiceScales())->chunks($item,$base,$small,$transit);
        return (new ViewRenderer())->render('offers/service-options/pdf',compact('block','items','countryOptions','capturedBaseFontSize','capturedDescriptionFontSize','descriptionRenderer','scaleRenderer','priceLabelRenderer'));
    }
}
