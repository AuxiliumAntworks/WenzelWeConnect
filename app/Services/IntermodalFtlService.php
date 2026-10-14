<?php
declare(strict_types=1);
namespace App\Services;

use DomainException;

/** A repeatable Intermodal block is one FTL relation with a saved rail leg. */
final class IntermodalFtlService
{
    public static function fields(array $data): array
    {
        return array_replace([
            'quantity'=>'1','trailer'=>'Standard-Planentrailer','loading_type'=>'side',
            'loading_type_other'=>'','description'=>'','price'=>'',
            'adr'=>'0','b2c'=>'0','aviso'=>'0','pallet_exchange'=>'0',
            'service_date_from'=>'','service_date_to'=>'','transit_time'=>'',
            'show_unit_price_pdf'=>true,'show_total_price_pdf'=>true,
        ],is_array($data['ftl'] ?? null)?$data['ftl']:[]);
    }

    public static function fromPost(array $data, array $post): array
    {
        if (!isset($post['intermodal_ftl_present'])) { return $data; }
        $fields=self::fields($data);
        $raw=is_array($post['intermodal_ftl'] ?? null)?$post['intermodal_ftl']:[];
        foreach ($fields as $key=>$default) {
            if (str_starts_with($key,'show_')) { $fields[$key]=!empty($raw[$key]); }
            elseif (in_array($key,['adr','b2c','aviso','pallet_exchange'],true)) { $fields[$key]=OfferFreightSpotService::boolValue($raw[$key] ?? false)?'1':'0'; }
            else { $fields[$key]=is_scalar($raw[$key] ?? null)?mb_substr(trim((string)$raw[$key]),0,500):''; }
        }
        $fields['loading_type']=FreightLoadingTypeService::normalize($fields['loading_type']);
        if ($fields['loading_type']!=='other') { $fields['loading_type_other']=''; }
        $data['ftl']=$fields;
        foreach (['pickup','delivery'] as $type) {
            $rows=$post['intermodal_additional_'.$type] ?? [];
            $data['additional_stops'][$type]=[];
            foreach (array_slice(is_array($rows)?$rows:[],0,21) as $row) {
                if (!is_array($row)) { continue; }
                $station=IntermodalOfferService::emptyStation($type);
                foreach (['name','street','zip','city','country','notes'] as $key) {
                    $station[$key]=is_scalar($row[$key] ?? null)?mb_substr(trim((string)$row[$key]),0,500):'';
                }
                if (!SpotPriceRequestService::stopHasData($station)) { continue; }
                $data['additional_stops'][$type][]=IntermodalOfferService::normalizeStation($station,$type);
            }
        }
        return $data;
    }

    public static function validate(array $data): void
    {
        if (!isset($data['ftl'])) { return; }
        $fields=self::fields($data);
        foreach (['pickup','delivery'] as $type) {
            if (count($data['additional_stops'][$type] ?? [])>20) { throw new DomainException('Höchstens 20 zusätzliche Adressen je Seite sind möglich.'); }
        }
        foreach (['quantity','price'] as $key) {
            $value=trim(str_ireplace(['EUR','€'], '', $fields[$key]));
            if ($value!=='' && !preg_match('/^-?[0-9][0-9.,\s]*$/u',$value)) { throw new DomainException('Bitte gültige Zahlen für Komplettladung-Anzahl und Positionspreis angeben.'); }
        }
        if (OfferFreightSpotService::decimalFloat($fields['quantity'])<=0) { throw new DomainException('Bitte eine positive Anzahl für die Komplettladung angeben.'); }
        if ($fields['price']!=='' && (!preg_match('/\d/u',$fields['price']) || OfferFreightSpotService::priceFloat($fields['price'])<0)) { throw new DomainException('Bitte einen gültigen, nicht negativen Komplettladung-Positionspreis angeben.'); }
        if ($fields['loading_type']==='other' && $fields['loading_type_other']==='') { throw new DomainException('Bitte die sonstige Beladungsart beschreiben.'); }
    }

    public static function roadStops(array $data, string $type): array
    {
        return array_merge([$data['stops'][$type]],(array)($data['additional_stops'][$type] ?? []));
    }

    /** Reuse FTL normalization, quantity × unit price, options and PDF formatting. */
    public static function freightData(array $data): array
    {
        $fields=self::fields($data);
        $relation=$fields+['sender_stops'=>self::roadStops($data,'pickup'),'recipient_stops'=>self::roadStops($data,'delivery')];
        return [
            'pdf_currency_prefix'=>true,
            'spot_rows'=>OfferFreightSpotService::rowsFromPost(['spot_ftl_relations'=>[$relation]],[]),
            'spot_service_date_from'=>$fields['service_date_from'],'spot_service_date_to'=>$fields['service_date_to'],
            'spot_transit_time'=>$fields['transit_time'],
            'spot_pdf_price_settings_v2'=>1,'spot_show_ftl_unit_prices_pdf'=>$fields['show_unit_price_pdf'],
            'spot_pdf_total_settings_v1'=>1,'spot_show_ftl_total_price_pdf'=>$fields['show_total_price_pdf'],
        ];
    }
}
