<?php
declare(strict_types=1);
namespace App\Views;

use App\Services\IntermodalRelationData as RelationData;
use App\Services\OfferFreightSpotService;
use App\Services\SpotPriceRequestService;

/**
 * PDF-Ausgabe des Intermodal-Bausteins (Terminalmodus) ohne Karte und Transportdiagramm
 * (Nutzerentscheidung 05.11.2026). Gemeinsam für Wenzel- und Mandanten-PDF; Farben kommen aus
 * dem jeweiligen Design. Rich-Text-Felder werden über den übergebenen Renderer mit Variablen
 * aufgelöst, ohne Renderer nur als Editor.js-HTML.
 */
final class IntermodalRelationPdfRenderer
{
    private const LABEL='font-size:7.4pt;color:#6d7785;text-transform:uppercase;font-weight:bold;letter-spacing:.35px;';
    private const TH='border-bottom:0.35mm solid #e9edf2;padding:5px 7px;color:#7a8491;font-size:8.1pt;font-weight:bold;text-transform:uppercase;letter-spacing:.25px;';

    /** @param array{dark?:string,primary?:string} $theme */
    public static function html(array $data, array $relations, ?array $countryOptions, array $theme, ?callable $richText=null): string
    {
        $primary=self::color($theme['primary'] ?? '','#82BC21');
        $neutral=RelationData::variant($data)==='neutral';
        $html=self::intro($data);
        foreach (array_values($relations) as $index=>$relation) {
            if (!is_array($relation)) { continue; }
            $html.=self::relation($relation,$index,$neutral,$countryOptions,$primary,$richText);
        }
        return $html;
    }

    public static function plain(array $data, array $relations, ?array $countryOptions=null): string
    {
        $neutral=RelationData::variant($data)==='neutral';
        $lines=[];
        foreach (array_values($relations) as $index=>$relation) {
            if (!is_array($relation)) { continue; }
            $view=RelationData::view($relation);
            $lines[]='Relation '.($index+1).' ('.($neutral?'Neutral':'Direkt').'): '.self::route($relation,$view);
            if (!$neutral) {
                foreach (['sender'=>'Abholung','recipient'=>'Zustellung'] as $side=>$label) {
                    $stops=SpotPriceRequestService::stopsFullLabel(SpotPriceRequestService::relationStops($relation,$side),' / ',$countryOptions);
                    if ($stops!=='') { $lines[]=$label.': '.$stops; }
                }
            }
            $lines[]='Lademittel: '.($view['load_equipment_label']!=='' ? $view['load_equipment_label'] : '—').' · Anzahl: '.(trim((string)($relation['quantity'] ?? ''))?:'—');
            if ($view['transit_time']!=='') { $lines[]='Regellaufzeit: '.$view['transit_time']; }
            foreach (self::priceLines($view) as $line) { $lines[]=$line['label'].': '.$line['amount'].($line['note']!==''?' ('.$line['note'].')':''); }
            if ($view['adr']==='1' && $view['adr_text']!=='') { $lines[]='ADR: '.$view['adr_text']; }
            if (self::showFixedSlots($view)) {
                foreach (RelationData::SLOT_DIRECTIONS as $direction=>$label) {
                    $values=[];foreach (RelationData::DAYS as $day=>$dayLabel) { $values[]=$dayLabel.' '.($view['fixed_slots'][$day][$direction]!==''?$view['fixed_slots'][$day][$direction]:'–'); }
                    $lines[]='Fixplätze '.$label.': '.implode(', ',$values);
                }
            }
            if ($view['included_services']) { $lines[]='Enthaltene Leistungen: '.implode(' · ',array_map([self::class,'serviceText'],$view['included_services'])); }
            foreach (['load_securing'=>'Ladungssicherung','special_notes'=>'Besonderheiten'] as $key=>$label) {
                if ($view[$key]!=='' && editorjs_has_visible_content($view[$key])) { $lines[]=$label.': '.editorjs_plain_text($view[$key]); }
            }
        }
        return implode("\n",$lines);
    }

    private static function intro(array $data): string
    {
        $ftl=\App\Services\IntermodalFtlService::fields($data);
        $dates=trim(self::date((string)$ftl['service_date_from']).((string)$ftl['service_date_to']!=='' ? ' bis '.self::date((string)$ftl['service_date_to']) : ''));
        $transit=trim((string)$ftl['transit_time']);
        if ($dates==='' && $transit==='') { return ''; }
        $html='<table style="width:100%;border-collapse:separate;border-spacing:0;margin:0 0 8px 0;"><tr>';
        foreach (['Leistungszeitraum'=>$dates,'Regellaufzeit'=>$transit] as $label=>$value) {
            if ($value==='') { continue; }
            $html.='<td style="width:50%;padding:0 12px 7px 0;border-bottom:0.35mm solid #edf1f5;vertical-align:top;"><span style="'.self::LABEL.'">'.e($label).'</span><br><span style="font-size:10.2pt;color:#111429;font-weight:600;">'.e($value).'</span></td>';
        }
        return $html.'</tr></table>';
    }

    private static function relation(array $relation, int $index, bool $neutral, ?array $countryOptions, string $primary, ?callable $richText): string
    {
        $view=RelationData::view($relation);
        $html='<div style="margin:14px 0 9px 0;">';
        // Nur der kleine Kopf bleibt zusammen; Tabellen darunter dürfen umbrechen.
        $html.='<div style="page-break-inside:avoid;">';
        $html.='<table style="width:100%;border-collapse:separate;border-spacing:0;margin:0;background:#f4f7f9;font-size:10pt;border-top:0.9mm solid '.$primary.';"><tr>';
        $html.='<td style="padding:7px 9px;vertical-align:middle;"><span style="font-size:7.6pt;color:#6d7785;text-transform:uppercase;letter-spacing:.45px;font-weight:bold;">'.e('Relation '.str_pad((string)($index+1),2,'0',STR_PAD_LEFT).' · Intermodal '.($neutral?'Neutral':'Direkt')).'</span><br>';
        $html.='<span style="font-size:11.2pt;color:#111429;font-weight:700;line-height:1.3;">'.e(self::route($relation,$view)).'</span></td></tr></table>';
        if (!$neutral) {
            $sender=SpotPriceRequestService::stopsFullLabel(SpotPriceRequestService::relationStops($relation,'sender'),"\n",$countryOptions);
            $recipient=SpotPriceRequestService::stopsFullLabel(SpotPriceRequestService::relationStops($relation,'recipient'),"\n",$countryOptions);
            $html.='<table style="width:100%;border-collapse:separate;border-spacing:0;margin:0 0 7px 0;font-size:8.9pt;line-height:1.38;border-left:0.25mm solid #e1e6ec;border-right:0.25mm solid #e1e6ec;border-bottom:0.25mm solid #e1e6ec;"><tr>';
            $html.='<td style="width:46%;padding:8px 9px;vertical-align:top;"><span style="'.self::LABEL.'">Abgang / Abholung</span><br><span style="color:#111429;font-weight:bold;">'.($sender!==''?nl2br(e($sender)):'—').'</span></td>';
            $html.='<td style="width:8%;padding:8px 2px;vertical-align:middle;text-align:center;color:'.$primary.';font-size:15pt;font-weight:bold;">&#8594;</td>';
            $html.='<td style="width:46%;padding:8px 9px;vertical-align:top;"><span style="'.self::LABEL.'">Ziel / Zustellung</span><br><span style="color:#111429;font-weight:bold;">'.($recipient!==''?nl2br(e($recipient)):'—').'</span></td>';
            $html.='</tr></table>';
        }
        $html.='</div>';
        $html.=self::details($relation,$view);
        $html.=self::prices($view);
        $html.=self::fixedSlots($relation,$view);
        if ($view['included_services']) {
            $html.='<p style="margin:7px 0 0 0;font-size:9.3pt;line-height:1.42;color:#202634;"><span style="'.self::LABEL.'">Enthaltene Leistungen</span><br>'.e(implode(' · ',array_map([self::class,'serviceText'],$view['included_services']))).'</p>';
        }
        foreach (['load_securing'=>'Ladungssicherung','special_notes'=>'Besonderheiten'] as $key=>$label) {
            if ($view[$key]==='' || !editorjs_has_visible_content($view[$key])) { continue; }
            $body=$richText ? (string)$richText($view[$key]) : editorjs_html($view[$key]);
            if (trim(strip_tags($body,'<img>'))==='') { continue; }
            $html.='<div style="margin:7px 0 0 0;font-size:9.3pt;line-height:1.42;color:#202634;"><span style="'.self::LABEL.'">'.e($label).'</span>'.$body.'</div>';
        }
        return $html.'</div>';
    }

    private static function details(array $relation, array $view): string
    {
        $loading=\App\Services\FreightLoadingTypeService::label((string)($relation['loading_type'] ?? 'define'),(string)($relation['loading_type_other'] ?? ''));
        $quantity=trim((string)($relation['quantity'] ?? ''));
        $html='<table style="width:100%;border-collapse:separate;border-spacing:0;margin:0;font-size:10pt;"><thead><tr>';
        $html.='<th style="width:12%;'.self::TH.'padding-left:0;text-align:left;white-space:nowrap;">Anzahl</th>';
        $html.='<th style="width:44%;'.self::TH.'text-align:left;">Lademittel</th>';
        $html.='<th style="width:44%;'.self::TH.'text-align:left;">Beladungsart</th></tr></thead><tbody><tr>';
        $html.='<td style="border-bottom:0.25mm solid #f0f3f6;padding:8px 6px 8px 0;vertical-align:top;color:#111429;font-weight:bold;">'.e($quantity!==''?$quantity:'—').'</td>';
        $html.='<td style="border-bottom:0.25mm solid #f0f3f6;padding:8px 7px;vertical-align:top;color:#111429;font-weight:bold;">'.e($view['load_equipment_label']!==''?$view['load_equipment_label']:'—').'</td>';
        $html.='<td style="border-bottom:0.25mm solid #f0f3f6;padding:8px 7px;vertical-align:top;color:#202634;">'.e($loading).'</td></tr>';
        $extra=[];
        $description=trim((string)($relation['description'] ?? ''));
        if ($description!=='') { $extra['Beschreibung']=$description; }
        if ($view['transit_time']!=='') { $extra['Regellaufzeit']=$view['transit_time']; }
        if ($view['adr']==='1' && $view['adr_text']!=='') { $extra['ADR']=$view['adr_text']; }
        foreach ($extra as $label=>$value) {
            $html.='<tr><td style="border-bottom:0.25mm solid #f0f3f6;padding:6px 6px 6px 0;"></td><td colspan="2" style="border-bottom:0.25mm solid #f0f3f6;padding:6px 7px;vertical-align:top;color:#202634;font-size:9.3pt;line-height:1.42;"><span style="color:#6d7785;font-size:7.8pt;font-weight:bold;text-transform:uppercase;letter-spacing:.35px;">'.e($label).'</span><br>'.nl2br(e($value)).'</td></tr>';
        }
        $html.=(new ViewRenderer())->render('offers/spot/feature-line',['columnCount'=>3,'features'=>OfferFreightSpotService::relationOptionLines($relation+['spot_type'=>'ftl'])]);
        return $html.'</tbody></table>';
    }

    /** @return list<array{label:string,amount:string,note:string,sub:bool}> */
    private static function priceLines(array $view): array
    {
        $lines=[];
        $adrLabel=RelationData::adrSurchargeLabel($view);
        foreach ($view['prices'] as $price) {
            $amount=OfferFreightSpotService::priceFloat((string)$price['price']);
            $adr=RelationData::adrAmount($view,$amount);
            if ($adr!==null && $view['adr_display']==='total') {
                $lines[]=['label'=>RelationData::priceLabel($price),'amount'=>OfferFreightSpotRenderer::moneyText($amount+$adr,true),'note'=>'inkl. ADR-Zuschlag '.$adrLabel,'sub'=>false];
                continue;
            }
            $lines[]=['label'=>RelationData::priceLabel($price),'amount'=>OfferFreightSpotRenderer::moneyText($amount,true),'note'=>'','sub'=>false];
            if ($adr!==null) { $lines[]=['label'=>'zzgl. ADR-Zuschlag '.$adrLabel,'amount'=>OfferFreightSpotRenderer::moneyText($adr,true),'note'=>'','sub'=>true]; }
        }
        return $lines;
    }

    private static function prices(array $view): string
    {
        $lines=self::priceLines($view);
        if (!$lines) { return ''; }
        $html='<table style="width:100%;border-collapse:separate;border-spacing:0;margin:9px 0 0 0;font-size:10pt;"><thead><tr>';
        $html.='<th style="'.self::TH.'padding-left:0;text-align:left;">Preisvariante</th>';
        $html.='<th class="pdf-table-numeric" style="width:30%;'.self::TH.'padding-right:0;text-align:right;white-space:nowrap;">Preis</th></tr></thead><tbody>';
        foreach ($lines as $line) {
            $size=$line['sub'] ? 'font-size:8.8pt;color:#4a5260;font-weight:normal;' : 'font-size:10pt;color:#111429;';
            $html.='<tr><td style="border-bottom:0.25mm solid #f0f3f6;padding:'.($line['sub']?'3px 7px 6px 12px':'7px 7px 7px 0').';vertical-align:top;'.$size.'">'.e($line['label']).($line['note']!==''?'<br><span style="font-size:8pt;color:#6d7785;">'.e($line['note']).'</span>':'').'</td>';
            $html.='<td class="pdf-table-numeric" style="border-bottom:0.25mm solid #f0f3f6;padding:'.($line['sub']?'3px 0 6px 7px':'7px 0 7px 7px').';vertical-align:top;text-align:right;white-space:nowrap;'.$size.($line['sub']?'':'font-weight:bold;').'">'.e($line['amount']).'</td></tr>';
        }
        return $html.'</tbody></table>';
    }

    private static function showFixedSlots(array $view): bool
    {
        return RelationData::hasFixedSlotPrice($view) && RelationData::hasFixedSlotValues($view);
    }

    private static function fixedSlots(array $relation, array $view): string
    {
        if (!self::showFixedSlots($view)) { return ''; }
        $from=self::terminal($relation,'from');$to=self::terminal($relation,'to');
        $html='<table style="width:100%;border-collapse:separate;border-spacing:0;margin:9px 0 0 0;font-size:9.6pt;"><thead><tr>';
        $html.='<th style="width:40%;'.self::TH.'padding-left:0;text-align:left;">Fixplätze je Werktag</th>';
        foreach (RelationData::DAYS as $label) { $html.='<th style="width:12%;'.self::TH.'text-align:right;">'.e($label).'</th>'; }
        $html.='</tr></thead><tbody>';
        foreach (['export'=>[$from,$to],'import'=>[$to,$from]] as $direction=>[$a,$b]) {
            $label=RelationData::SLOT_DIRECTIONS[$direction].($a!=='' && $b!=='' ? ' ('.$a.' → '.$b.')' : '');
            $html.='<tr><td style="border-bottom:0.25mm solid #f0f3f6;padding:6px 7px 6px 0;color:#202634;">'.e($label).'</td>';
            foreach (RelationData::DAYS as $day=>$dayLabel) {
                $value=$view['fixed_slots'][$day][$direction];
                $html.='<td style="border-bottom:0.25mm solid #f0f3f6;padding:6px 7px;text-align:right;color:#111429;font-weight:bold;">'.e($value!==''?$value:'–').'</td>';
            }
            $html.='</tr>';
        }
        return $html.'</tbody></table>';
    }

    private static function route(array $relation, array $view): string
    {
        $from=self::terminal($relation,'from');$to=self::terminal($relation,'to');
        return ($from!==''?$from:'—').($view['vice_versa']==='1'?' ⇄ ':' → ').($to!==''?$to:'—');
    }

    private static function terminal(array $relation, string $side): string
    {
        return trim((string)($relation[$side.'_terminal']['name'] ?? ''));
    }

    private static function serviceText(array $service): string
    {
        $quantity=trim((string)$service['quantity']);
        return ($quantity!==''?$quantity.' × ':'').$service['text'];
    }

    private static function date(string $value): string
    {
        $value=trim($value);
        if ($value==='') { return ''; }
        $ts=strtotime($value);
        return $ts!==false ? date('d.m.Y',$ts) : $value;
    }

    private static function color(string $value, string $default): string
    {
        return preg_match('/^#[0-9A-F]{6}$/i',$value) ? $value : $default;
    }
}
