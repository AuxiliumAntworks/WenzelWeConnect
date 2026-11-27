<?php
declare(strict_types=1);
namespace App\Tenancy;

use App\Services\OfferFreightSpotService;
use App\Services\OfferFreightTourService;
use App\Services\SpotPriceRequestService;
use App\Views\OfferFreightSpotRenderer;
use DomainException;

/** Pure adapter for captured Spot/LTL/FTL rows and tours. */
final class TenantOfferPdfFreightSpot
{
    private const MAX_JSON_BYTES = 2_000_000;
    private const MAX_ROWS = 500;
    private const MAX_TOURS = 100;
    private const MAX_STOPS = 100;
    private const MAX_TEXT_BYTES = 200_000;

    public function data(array $block): array
    {
        return $this->prepare($block, $this->decode((string)($block['data_json'] ?? ''), 'Ungültige PDF-Spotdaten.'));
    }

    public function prepare(array $block, array $data): array
    {
        $instanceRaw=(string)($block['data_json'] ?? '');
        $this->assertJsonSize($instanceRaw);
        if($data===[]&&str_starts_with(ltrim($instanceRaw),'['))throw new DomainException('Ungültige PDF-Spotdaten.');
        $this->assertPayload($data);
        $defaultRaw=(string)($block['library_default_data_json'] ?? $block['default_data_json'] ?? '');
        $defaults=$this->decode($defaultRaw, 'Ungültige PDF-Spot-Vorlage.');
        $this->assertPayload($defaults);
        foreach([
            'spot_service_date_from','spot_service_date_to','spot_transit_time','spot_service_description',
            'spot_dispatcher_user_id','spot_dispatcher_source','spot_price_request_id',
            'spot_show_ltl_unit_prices_pdf','spot_show_ftl_unit_prices_pdf','spot_pdf_price_settings_v2',
            'spot_show_ltl_relation_total_price_pdf','spot_show_ltl_total_price_pdf','spot_show_ftl_total_price_pdf',
            'spot_pdf_total_settings_v1','spot_show_unit_prices_pdf','spot_rows','spot_tours',
        ] as $key) {
            $missing=!array_key_exists($key,$data)||$data[$key]===null||$data[$key]===''||(is_array($data[$key])&&$data[$key]===[]);
            if($missing&&array_key_exists($key,$defaults))$data[$key]=$defaults[$key];
        }
        $data['spot_rows']=OfferFreightSpotService::normalizeRows($data['spot_rows']??[]);
        $data['spot_tours']=OfferFreightTourService::normalize($data['spot_tours']??[]);
        if(count($data['spot_rows'])>self::MAX_ROWS||count($data['spot_tours'])>self::MAX_TOURS)throw new DomainException('Zu viele PDF-Spotpositionen.');
        $prices=OfferFreightSpotService::pdfPriceSettings($data);
        $totals=OfferFreightSpotService::pdfTotalSettings($data);
        $data['spot_show_ltl_unit_prices_pdf']=$prices['ltl'];
        $data['spot_show_ftl_unit_prices_pdf']=$prices['ftl'];
        $data['spot_pdf_price_settings_v2']=$prices['explicit'];
        $data['spot_show_ltl_total_price_pdf']=$totals['ltl'];
        $data['spot_show_ftl_total_price_pdf']=$totals['ftl'];
        $data['spot_pdf_total_settings_v1']=$totals['explicit'];
        $data['spot_show_unit_prices_pdf']=$prices['ltl']||$prices['ftl'];
        return $data;
    }

    public function countryCodes(array $data): array
    {
        $codes=[];
        $rows=OfferFreightSpotService::filterBusinessRows(OfferFreightSpotService::normalizeRows($data['spot_rows']??[]), []);
        foreach($rows as $row)foreach(['sender','recipient'] as $side)foreach(SpotPriceRequestService::relationStops($row,$side) as $stop)$this->addCountry($codes,$stop['country']??'');
        foreach(OfferFreightTourService::normalize($data['spot_tours']??[]) as $tour)foreach(['loading','unloading'] as $side)foreach($tour[$side] as $stop)$this->addCountry($codes,$stop['country']??'');
        $codes=array_keys($codes);sort($codes);return $codes;
    }

    public function render(array $stand, array $data): string
    {
        TenantOfferPdfLayout::assertStand($stand);
        $countries=$stand['destination_countries']??null;
        if(!is_array($countries))throw new DomainException('Erfasste PDF-Ländernamen fehlen.');
        foreach($this->countryCodes($data) as $code)if(!isset($countries[$code])||!is_string($countries[$code])||trim($countries[$code])==='')throw new DomainException('Erfasster Ländername für Spot-Fracht fehlt.');
        $layout=\App\Services\OfferPdfCoverLayout::fromStand($stand);
        return OfferFreightSpotRenderer::html($data,$countries,(string)($layout['colli_layout']??'legacy'));
    }

    private function decode(string $raw, string $message): array
    {
        $this->assertJsonSize($raw);
        if($raw==='')return [];
        try{$data=json_decode($raw,true,64,JSON_THROW_ON_ERROR);}catch(\JsonException $error){throw new DomainException($message,0,$error);}
        $trimmed=ltrim($raw);
        if(!is_array($data)||(array_is_list($data)&&$data!==[])||($data===[]&&str_starts_with($trimmed,'[')))throw new DomainException($message);
        return $data;
    }

    private function assertJsonSize(string $raw): void
    {
        if(strlen($raw)>self::MAX_JSON_BYTES)throw new DomainException('PDF-Spotdaten sind zu groß.');
    }

    private function assertPayload(array $data): void
    {
        foreach(['spot_service_date_from','spot_service_date_to','spot_transit_time','spot_service_description','spot_dispatcher_user_id','spot_dispatcher_source','spot_price_request_id','spot_show_ltl_unit_prices_pdf','spot_show_ftl_unit_prices_pdf','spot_pdf_price_settings_v2','spot_show_ltl_relation_total_price_pdf','spot_show_ltl_total_price_pdf','spot_show_ftl_total_price_pdf','spot_pdf_total_settings_v1','spot_show_unit_prices_pdf'] as $key){
            if(array_key_exists($key,$data)&&!is_scalar($data[$key])&&$data[$key]!==null)throw new DomainException('Ungültiges PDF-Spotfeld: '.$key);
        }
        $this->assertRows($data['spot_rows']??[],self::MAX_ROWS,['sender_stops','recipient_stops','sender_countries','recipient_countries'],'Ungültige PDF-Spotpositionen.');
        $tours=$data['spot_tours']??[];
        if(!is_array($tours)||!array_is_list($tours)||count($tours)>self::MAX_TOURS)throw new DomainException('Ungültige PDF-Spottouren.');
        foreach($tours as $tour){
            if(!is_array($tour)||array_is_list($tour))throw new DomainException('Ungültige PDF-Spottour.');
            foreach($tour as $key=>$value){
                if(in_array($key,['loading','unloading'],true))continue;
                $this->assertScalar($value,'Ungültiges PDF-Spottourfeld.');
            }
            foreach(['loading','unloading'] as $side)$this->assertRows($tour[$side]??[],self::MAX_STOPS,[],'Ungültige PDF-Spottour-Stopps.');
        }
    }

    private function assertRows(mixed $rows,int $limit,array $nested,string $message): void
    {
        if(!is_array($rows)||!array_is_list($rows)||count($rows)>$limit)throw new DomainException($message);
        foreach($rows as $row){
            if(!is_array($row)||array_is_list($row))throw new DomainException($message);
            foreach($row as $key=>$value){
                if(in_array($key,$nested,true)){
                    if(in_array($key,['sender_countries','recipient_countries'],true)){
                        if(!is_array($value)||!array_is_list($value)||count($value)>self::MAX_STOPS)throw new DomainException($message);
                        foreach($value as $country)$this->assertScalar($country,$message);
                    }else $this->assertRows($value,self::MAX_STOPS,[],$message);
                    continue;
                }
                $this->assertScalar($value,$message);
            }
        }
    }

    private function assertScalar(mixed $value,string $message): void
    {
        if(!is_scalar($value)&&$value!==null)throw new DomainException($message);
        if(is_string($value)&&strlen($value)>self::MAX_TEXT_BYTES)throw new DomainException($message);
    }

    private function addCountry(array &$codes,mixed $value): void
    {
        $code=strtoupper(trim((string)$value));
        // 27.11.2026 (Wenzel-Umschaltung, alle Mandanten): Altwerte wie „Ö“ oder „A“ druckt der bisherige Weg unverändert
        // (CountryDisplayService::name gibt den Rohwert aus); sie werden daher nicht nachgeschlagen statt abzubrechen.
        if(!preg_match('/^[A-Z]{2}$/D',$code))return;
        $codes[$code]=true;
    }
}
