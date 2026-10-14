<?php

namespace App\Services;

use PDO;
use RuntimeException;
use Throwable;

final class PublicRequestFormatter
{
    public static function serviceOptions(): array { return ['general_cargo'=>'Stückgut / Palettenversand','ftl_ltl'=>'Teil- & Komplettladung','warehouse'=>'Lagerlogistik','sea'=>'Seefracht','rail_intermodal'=>'Schiene / Intermodal','other'=>'Sonstiges']; }

    public static function serviceLabel(string $code): string { return \App\Services\PublicRequestFormatter::serviceOptions()[$code] ?? InternalTransportRequestFields::MODES[$code] ?? $code; }

    public static function packageLabel(string $code): string {
        $legacy = ['euro_pallet'=>'Europalette 120 × 80 cm','one_way_pallet'=>'Einwegpalette','half_pallet'=>'Eurohalbpalette 80 × 60 cm','box_pallet'=>'Gitterbox','carton'=>'Karton / Paket','custom'=>'Sondermaß'];
        if (isset($legacy[$code])) { return $legacy[$code]; }
        try { return \App\Services\LoadEquipmentCatalogService::labels(\App\Core\Database::pdo())[$code] ?? $code; } catch (Throwable) { return $code; }
    }

    public static function equipmentOptions(): array { return ['ramp'=>'Rampe','forklift'=>'Stapler','tail_lift'=>'Ladebordwand benötigt','crane'=>'Kran / Sondergerät','other'=>'Sonstiges']; }

    public static function equipmentNormalize(string $code): string { $code=trim($code); return isset(\App\Services\PublicRequestFormatter::equipmentOptions()[$code]) ? $code : ''; }

    public static function equipmentLabel(string $code): string { return $code==='' ? '' : (\App\Services\PublicRequestFormatter::equipmentOptions()[$code] ?? $code); }

    public static function quarterTimeNormalize(string $time): string {
        $time=trim($time);
        if (!preg_match('/^((?:[01]\\d|2[0-3])):(00|15|30|45)(?::00)?$/', $time, $match)) { return ''; }
        return $match[1].':'.$match[2];
    }

    public static function frequencyLabel(string $code): string { return [''=>'','once'=>'Einmalige Anfrage','daily'=>'Täglich','weekly'=>'Wöchentlich','monthly'=>'Monatlich','irregular'=>'Unregelmäßig','open'=>'Noch offen'][$code] ?? $code; }

    public static function kindLabel(string $code): string { return ['request'=>'Anfrage','order'=>'Bestellung'][$code] ?? 'Anfrage'; }

    public static function deliveryDateModeLabel(string $mode): string { return $mode === 'regular' ? 'Regellaufzeit' : 'Spezielles Lieferdatum'; }

    public static function customerTypeLabel(string $code): string { return ['company'=>'Firmenkunde','private'=>'Privatkunde'][$code] ?? 'Firmenkunde'; }

    public static function parseViesAddress(string $address, string $countryCode = ''): array {
        $address = \App\Services\VatRegistryValueService::displayNormalizeAddress($address);
        $lines = array_values(array_filter(array_map('trim', preg_split('/\R+/', trim($address)) ?: []), static fn($v) => $v !== ''));
        $street = '';
        $zip = '';
        $city = '';
        foreach (array_reverse($lines) as $line) {
            if (preg_match('/\b(\d{4,6})\b\s*(.*)$/u', $line, $m)) {
                $zip = trim($m[1]);
                $city = trim($m[2]);
                break;
            }
        }
        $streetParts = [];
        foreach ($lines as $line) {
            if ($zip !== '' && preg_match('/\b'.preg_quote($zip, '/').'\b/u', $line)) { continue; }
            $streetParts[] = $line;
        }
        $street = trim(implode(', ', $streetParts));
        return ['street'=>$street, 'zip'=>$zip, 'city'=>$city, 'country_code'=>strtoupper(substr($countryCode, 0, 2))];
    }

    public static function datetimeLines(mixed $date, mixed $window): string { $lines=[];$date=trim((string)$date);$window=trim((string)$window);if($date!=='')$lines[]=$date;if($window!==''){foreach(preg_split('/\s*·\s*|\R/u',$window) ?: [] as $part){$part=trim((string)$part);if($part!=='')$lines[]=$part;}} return implode("\n",$lines); }

    public static function avisoLabel(array $r): string { $type=PublicRequestTransitTimeService::normalizeAvisoType((string)($r['delivery_aviso_type'] ?? ''), !empty($r['delivery_aviso_requested'])); return PublicRequestTransitTimeService::avisoLabel($type); }

    public static function loadItemsText(array $items): string
    {
        $lines=[];
        foreach ($items as $item) {
            $label=(string)($item['custom_label'] ?: self::packageLabel((string)($item['package_type'] ?? '')));
            $dims=array_filter([$item['length_cm']??null,$item['width_cm']??null,$item['height_cm']??null],static fn($v): bool=>$v!==null&&$v!=='');
            $line=(int)($item['quantity']??0).' × '.$label.' · '.number_format((float)($item['weight_per_colli_kg']??0),2,',','.').' kg je Colli';
            if(count($dims)===3){$line.=' · '.implode(' × ',array_map(static fn($v): string=>number_format((float)$v,2,',','.'),$dims)).' cm';}
            if(!empty($item['goods_description'])){$line.=' · '.(string)$item['goods_description'];}
            $lines[]=$line;
        }
        return implode("\n",$lines);
    }

    public static function selectedServicesText(array $items): string
    {
        $lines=[];
        foreach($items as $item){$lines[]=(string)$item['title'].' · '.number_format((float)($item['line_total']??$item['unit_price']??0),2,',','.').' '.(string)($item['currency']??'EUR');}
        return implode("\n",$lines);
    }

    public static function summary(array $r): string { $lines=[];$yn=['yes'=>'Ja','no'=>'Nein','unknown'=>'Unbekannt'];$fmt=static fn($v,$dec=2)=>$v!==null&&$v!==''?number_format((float)$v,$dec,',','.'):'';
    $requestKind=\App\Services\PublicRequestFormatter::kindLabel((string)($r['request_kind']??'request'));$lines[]=($r['request_origin'] ?? '') === 'internal' ? 'Interne Transportanfrage' : 'Externe '.$requestKind.' über öffentliches Formular';$lines[]='';$lines[]='Kontakt';$lines[]='Firma: '.(string)($r['company_name']??'');$lines[]='Ansprechpartner: '.(string)($r['contact_name']??'');$lines[]='E-Mail: '.(string)($r['email']??'');$lines[]='Telefon: '.(string)($r['phone']??'');if(!empty($r['uid_number']))$lines[]='UID: '.(string)$r['uid_number'];$lines[]='';$lines[]='Art: '.$requestKind;$lines[]='Leistung: '.\App\Services\PublicRequestFormatter::serviceLabel((string)($r['service_type']??''));$lines[]='';
    if (!empty($r['goods_return'])) { $lines[]='Warenrückholung: Ja'; }
    if (!empty($r['driver_photo_names'])) { $lines[]='Fotos für Fahrerinstruktionen: '.implode(', ', $r['driver_photo_names']); }
    $lines[]='Abholung: '.trim((string)($r['pickup_zip']??'').' '.(string)($r['pickup_city']??'').', '.CountryDisplayService::name((string)($r['pickup_country']??''))); if(!empty($r['pickup_company']))$lines[]='Abholfirma: '.(string)$r['pickup_company']; if(!empty($r['pickup_street']))$lines[]='Abholstraße: '.(string)$r['pickup_street']; if(!empty($r['pickup_equipment']))$lines[]='Abholequipment: '.\App\Services\PublicRequestFormatter::equipmentLabel((string)$r['pickup_equipment']); if(!empty($r['pickup_date'])||!empty($r['pickup_time_window']))$lines[]='Abholtermin:'."\n".\App\Services\PublicRequestFormatter::datetimeLines($r['pickup_date']??'', $r['pickup_time_window']??'');
    $lines[]='Lieferung: '.trim((string)($r['delivery_zip']??'').' '.(string)($r['delivery_city']??'').', '.CountryDisplayService::name((string)($r['delivery_country']??''))); $lines[]='Empfängerart: '.\App\Services\PublicRequestFormatter::customerTypeLabel((string)($r['delivery_customer_type']??'company')); if(!empty($r['delivery_company']))$lines[]='Lieferfirma: '.(string)$r['delivery_company']; if(!empty($r['delivery_phone']))$lines[]='Telefon Empfänger: '.(string)$r['delivery_phone']; $lines[]='Aviso: '.\App\Services\PublicRequestFormatter::avisoLabel($r); if(!empty($r['delivery_street']))$lines[]='Lieferstraße: '.(string)$r['delivery_street']; if(!empty($r['delivery_equipment']))$lines[]='Lieferequipment: '.\App\Services\PublicRequestFormatter::equipmentLabel((string)$r['delivery_equipment']); if(($r['delivery_date_mode']??'specific')==='regular'){$lines[]='Liefertermin: Regellaufzeit'.(!empty($r['delivery_time_window'])?"\n".(string)$r['delivery_time_window']:'');}elseif(!empty($r['delivery_date'])||!empty($r['delivery_time_window'])){$lines[]='Liefertermin:'."\n".\App\Services\PublicRequestFormatter::datetimeLines($r['delivery_date']??'', $r['delivery_time_window']??'');}
    $lines[]='';if (($r['service_type']??'') !== 'ftl' || !empty($r['load_items']) || !empty($r['package_count'])) { $lines[]='Sendung: '.(int)($r['package_count']??1).' × '.\App\Services\PublicRequestFormatter::packageLabel((string)($r['package_type']??'')).', '.$fmt($r['weight_kg']??0).' kg';$lines[]='Stapelbar: '.($yn[(string)($r['stackable']??'unknown')]??'Unbekannt');$lines[]='Gefahrgut: '.(!empty($r['dangerous_goods'])?'Ja':'Nein');$dims=[];foreach(['length_cm'=>'Länge','width_cm'=>'Breite','height_cm'=>'Höhe'] as $k=>$label){if(($r[$k]??null)!==null&&$r[$k]!=='')$dims[]=$label.' '.$fmt($r[$k]).' cm';}if($dims)$lines[]='Maße: '.implode(' · ',$dims);if(($r['loading_meter']??null)!==null&&$r['loading_meter']!=='')$lines[]='Lademeter: '.$fmt($r['loading_meter'],3);if(($r['volume_m3']??null)!==null&&$r['volume_m3']!=='')$lines[]='Volumen: '.$fmt($r['volume_m3'],3).' m³';}if(($r['goods_value']??null)!==null&&$r['goods_value']!=='')$lines[]='Warenwert: '.$fmt($r['goods_value']).' EUR';if(!empty($r['goods_description']))$lines[]='Ware: '.(string)$r['goods_description'];$lines[]='';if(!empty($r['frequency']))$lines[]='Regelmäßigkeit: '.\App\Services\PublicRequestFormatter::frequencyLabel((string)$r['frequency']);if(!empty($r['target_price']))$lines[]='Zielpreis/Budget: '.(string)$r['target_price'];if(!empty($r['current_forwarder']))$lines[]='Aktueller Dienstleister: '.(string)$r['current_forwarder'];if(!empty($r['notes']))$lines[]='Bemerkung: '.(string)$r['notes'];return implode("\n",array_values(array_filter($lines,static fn($line)=>$line!==null))); }
}
