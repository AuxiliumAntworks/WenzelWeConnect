<?php

namespace App\Services;

use PDO;
use RuntimeException;
use Throwable;

final class PublicRequestDetailRenderer
{
    public static function render(PDO $pdo,int $leadId): string { $transport=TransportOrderDetailRenderer::render($pdo,$leadId); if($transport!==null)return $transport; $r=\App\Services\PublicRequestRepository::detail($pdo,$leadId); if(!$r)return ''; $yn=['yes'=>'Ja','no'=>'Nein','unknown'=>'Unbekannt']; $fmt=static fn($v,$dec=2)=>$v!==null&&$v!==''?number_format((float)$v,$dec,',','.'):'';
        $block=function(string $title,array $rows): string { $out='<div class="uk-width-1-2@m"><h4>'.e($title).'</h4><dl class="uk-description-list">'; foreach($rows as $k=>$v){$out.='<dt>'.e($k).'</dt><dd>'.($v!==''&&$v!==null?nl2br(e((string)$v)):'—').'</dd>'; } return $out.'</dl></div>'; };
        $pickup=trim((string)($r['pickup_street']??'').' · '.(string)($r['pickup_zip']??'').' '.(string)($r['pickup_city']??'').' · '.(string)($r['pickup_country']??''),' ·');
        $delivery=trim((string)($r['delivery_street']??'').' · '.(string)($r['delivery_zip']??'').' '.(string)($r['delivery_city']??'').' · '.(string)($r['delivery_country']??''),' ·');
        $dimensions=implode(' · ',array_filter([($r['length_cm']??'')!==''?'L '.$fmt($r['length_cm']).' cm':'',($r['width_cm']??'')!==''?'B '.$fmt($r['width_cm']).' cm':'',($r['height_cm']??'')!==''?'H '.$fmt($r['height_cm']).' cm':'']));
        $internalContext=InternalTransportRequestContext::forLead($pdo,$leadId);
        $requestKind=\App\Services\PublicRequestFormatter::kindLabel((string)($r['request_kind']??'request'));
        $html='<div class="uk-card uk-card-default uk-card-body w-card uk-margin-bottom"><div class="w-actionbar uk-margin-remove"><div><h3 class="uk-margin-remove">Formular-Daten</h3><div class="w-small w-muted">'.($internalContext ? 'Intern erfasste Transportdaten zum ausgewählten Kunden.' : 'Extern eingegangene Kundendaten. Noch keine geprüften Kundenstammdaten.').'</div></div><span class="uk-label w-badge-inactive">'.($internalContext ? 'Interne ' : 'Öffentliche ').e($requestKind).'</span></div><div class="uk-grid-small uk-margin-small-top" uk-grid>';
        $html.=$block('Kontakt',['Art'=>$requestKind,'Firma'=>$r['company_name']??'','Ansprechpartner'=>$r['contact_name']??'','E-Mail'=>$r['email']??'','Telefon'=>$r['phone']??'','UID'=>$r['uid_number']??'']);
        $html.=$block('Route',(!empty($r['goods_return']) ? ['Warenrückholung'=>'Ja'] : []) + ['Leistung'=>\App\Services\PublicRequestFormatter::serviceLabel((string)($r['service_type']??'')),'Abholung'=>$pickup,'Abholfirma'=>$r['pickup_company']??'','Abholequipment'=>\App\Services\PublicRequestFormatter::equipmentLabel((string)($r['pickup_equipment']??'')),'Abholtermin'=>\App\Services\PublicRequestFormatter::datetimeLines($r['pickup_date']??'', $r['pickup_time_window']??''),'Lieferung'=>$delivery,'Empfängerart'=>\App\Services\PublicRequestFormatter::customerTypeLabel((string)($r['delivery_customer_type']??'company')),'Lieferfirma'=>$r['delivery_company']??'','Telefon Empfänger'=>$r['delivery_phone']??'','Aviso'=>\App\Services\PublicRequestFormatter::avisoLabel($r),'Lieferequipment'=>\App\Services\PublicRequestFormatter::equipmentLabel((string)($r['delivery_equipment']??'')),'Liefertermin'=>(($r['delivery_date_mode']??'specific')==='regular' ? 'Regellaufzeit'.(!empty($r['delivery_time_window'])?"\n".(string)$r['delivery_time_window']:'') : \App\Services\PublicRequestFormatter::datetimeLines($r['delivery_date']??'', $r['delivery_time_window']??''))]);
        $html.=$block('Sendung',(($r['service_type']??'') === 'ftl' && empty($r['load_items']) && empty($r['package_count']) ? [] : ['Lademittel'=>(int)($r['package_count']??1).' × '.\App\Services\PublicRequestFormatter::packageLabel((string)($r['package_type']??'')),'Gewicht kg'=>$fmt($r['weight_kg']??0),'Stapelbar'=>$yn[(string)($r['stackable']??'unknown')]??'Unbekannt','Gefahrgut'=>!empty($r['dangerous_goods'])?'Ja':'Nein','Maße'=>$dimensions,'Lademeter'=>$fmt($r['loading_meter']??'',3),'Volumen m³'=>$fmt($r['volume_m3']??'',3),]) + ['Warenwert EUR'=>$fmt($r['goods_value']??''),'Ware'=>$r['goods_description']??'']);
        $html.=$block('Zusatzinfos',['Frequenz'=>\App\Services\PublicRequestFormatter::frequencyLabel((string)($r['frequency']??'')),'Zielpreis/Budget'=>$r['target_price']??'','Aktueller Dienstleister'=>$r['current_forwarder']??'','Telefonkontakt'=>!empty($r['phone_contact_requested'])?'Ja':'Nein','Bemerkung'=>$r['notes']??'']);
        if (!empty($r['load_items'])) { $html.=$block('Ladungspositionen',['Positionen'=>PublicRequestFormatter::loadItemsText((array)$r['load_items']),'Gesamtgewicht kg'=>$fmt($r['weight_kg']??0)]); }
        if (!empty($r['selected_services'])) { $html.=$block('Gewählte Leistungen',['Preisliste'=>'Version '.(int)($r['price_list_version']??0),'Leistungen'=>PublicRequestFormatter::selectedServicesText((array)$r['selected_services']),'Gesamt'=>number_format((float)($r['selected_service_total']??0),2,',','.').' '.(string)($r['selected_service_currency']??'EUR')]); }
        return $html.'</div></div>'; }
}
