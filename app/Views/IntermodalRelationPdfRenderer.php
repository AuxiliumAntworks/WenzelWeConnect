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
    private const TH='padding:3px 7px;color:#7a8491;font-size:8.1pt;font-weight:bold;text-transform:uppercase;letter-spacing:.25px;';

    /** @param array{dark?:string,primary?:string} $theme */
    public static function html(array $data, array $relations, ?array $countryOptions, array $theme, ?callable $richText=null): string
    {
        $primary=self::color($theme['primary'] ?? '','#82BC21');
        $neutral=RelationData::variant($data)==='neutral';
        $html=self::intro($data);
        // Seitenumbruch je Relation wie im SPOT-Baustein (Nutzerentscheidung 10.11.2026, alle Vorlagen):
        // „vor“, „nach“ oder beides; aufeinanderfolgende Umbrüche werden nur einmal gesetzt.
        $previousBreakAfter=false;
        foreach (array_values($relations) as $index=>$relation) {
            if (!is_array($relation)) { continue; }
            $pageBreak=OfferFreightSpotService::relationPageBreak($relation['relation_page_break'] ?? null);
            $breakBefore=in_array($pageBreak,['before','both'],true);
            if ($breakBefore && !$previousBreakAfter) { $html.=OfferContentRenderer::pageBreakHtml(); }
            $html.=self::relation($relation,$index,$neutral,$countryOptions,$primary,$richText,$breakBefore || $previousBreakAfter);
            $previousBreakAfter=in_array($pageBreak,['after','both'],true);
            if ($previousBreakAfter) { $html.=OfferContentRenderer::pageBreakHtml(); }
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
            foreach (self::priceLines($view,self::unitText($relation,$view)) as $line) { $lines[]=$line['label'].': '.$line['amount'].($line['note']!==''?' ('.$line['note'].')':''); }
            if ($view['adr']==='1' && $view['adr_text']!=='' && RelationData::showsFeatures($view,$neutral)) { $lines[]='ADR: '.$view['adr_text']; }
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

    private static function relation(array $relation, int $index, bool $neutral, ?array $countryOptions, string $primary, ?callable $richText, bool $startsPage=false): string
    {
        // Kompakte Darstellung (Nutzerfreigabe 05.11.2026): Lademittel im Kopf, Details als Label-Wert-Zeilen.
        $view=RelationData::view($relation);
        // Grüne senkrechte Linie entlang der ganzen Relation (Primärfarbe des Designs; Nutzerentscheidung 05.11.2026).
        // Die Linie hängt an jedem Teilblock, damit beim Seitenumbruch kein leeres Linienstück zurückbleibt.
        $line='border-left:0.9mm solid '.$primary.';padding-left:2.5mm;';
        $wrap=static fn(string $inner): string => $inner==='' ? '' : '<div style="'.$line.'">'.$inner.'</div>';
        // Mehr Abstand zwischen den Relationen (Nutzerwunsch 05.11.2026).
        // Nach einem Relations-Seitenumbruch oben wie die erste Relation.
        $html='<div style="margin:'.($index===0 || $startsPage?'3':'8').'mm 0 0 0;">';
        // Nur der kleine Kopf bleibt zusammen; Tabellen darunter dürfen umbrechen.
        $html.='<div style="page-break-inside:avoid;'.$line.'">';
        $html.='<table style="width:100%;border-collapse:separate;border-spacing:0;margin:0;background:#f4f7f9;font-size:10pt;"><tr>';
        $html.='<td style="padding:5px 8px;vertical-align:middle;"><span style="font-size:7.4pt;color:#6d7785;text-transform:uppercase;letter-spacing:.45px;font-weight:bold;">'.e('Relation '.str_pad((string)($index+1),2,'0',STR_PAD_LEFT)).'</span><br>';
        $html.='<span style="font-size:11pt;color:#111429;font-weight:700;line-height:1.3;">'.self::routeHtml($relation,$view).'</span>';
        $load=self::loadLine($relation,$view,$neutral);
        if ($load!=='') { $html.='<br><span style="font-size:9.4pt;color:#202634;font-weight:600;">'.e($load).'</span>'; }
        $html.='</td></tr></table>';
        if (!$neutral) {
            $sender=SpotPriceRequestService::stopsFullLabel(SpotPriceRequestService::relationStops($relation,'sender'),"\n",$countryOptions);
            $recipient=SpotPriceRequestService::stopsFullLabel(SpotPriceRequestService::relationStops($relation,'recipient'),"\n",$countryOptions);
            $html.='<table style="width:100%;border-collapse:separate;border-spacing:0;margin:0;font-size:8.9pt;line-height:1.35;border-left:0.25mm solid #e1e6ec;border-right:0.25mm solid #e1e6ec;border-bottom:0.25mm solid #e1e6ec;"><tr>';
            $html.='<td style="width:46%;padding:5px 8px;vertical-align:top;"><span style="'.self::LABEL.'">Abgang / Abholung</span><br><span style="color:#111429;font-weight:bold;">'.($sender!==''?nl2br(e($sender)):'—').'</span></td>';
            $html.='<td style="width:8%;padding:5px 2px;vertical-align:middle;text-align:center;color:'.$primary.';font-size:14pt;font-weight:bold;">&#8594;</td>';
            $html.='<td style="width:46%;padding:5px 8px;vertical-align:top;"><span style="'.self::LABEL.'">Ziel / Zustellung</span><br><span style="color:#111429;font-weight:bold;">'.($recipient!==''?nl2br(e($recipient)):'—').'</span></td>';
            $html.='</tr></table>';
        }
        $html.='</div>';
        $html.=$wrap(self::details($relation,$view,$richText,$neutral));
        $html.=$wrap(self::prices($view,self::unitText($relation,$view)));
        $html.=$wrap(self::fixedSlots($relation,$view));
        return $html.'</div>';
    }

    /** Kopfzeile unter der Strecke: bei Direkt eine definierte Beladungsart; Einheit/Anzahl stehen in der Preistabelle (Spalte „Ladeeinheit“). */
    private static function loadLine(array $relation, array $view, bool $neutral): string
    {
        $parts=[];
        $loadingType=(string)($relation['loading_type'] ?? 'define');
        if (!$neutral && $loadingType!=='' && $loadingType!=='define') {
            $parts[]=\App\Services\FreightLoadingTypeService::label($loadingType,(string)($relation['loading_type_other'] ?? ''));
        }
        return implode(' · ',$parts);
    }

    private static function details(array $relation, array $view, ?callable $richText, bool $neutral=false): string
    {
        $rows=[];
        $description=trim((string)($relation['description'] ?? ''));
        if ($description!=='') { $rows['Beschreibung']=nl2br(e($description)); }
        if ($view['transit_time']!=='') { $rows['Regellaufzeit']=e($view['transit_time']); }
        $features=OfferFreightSpotService::relationOptionLines($relation+['spot_type'=>'ftl']);
        if ($neutral) {
            // Neutral (Terminal zu Terminal): keine Zustellung, daher keine Angabe B2B/B2C.
            $features=array_values(array_filter($features,static fn(string $line): bool => !str_starts_with($line,'Zustellung B2')));
        }
        if ($view['adr']==='1' && $view['adr_text']!=='') {
            $features=array_map(static fn(string $line): string => $line==='Gefahrengut (ADR)' ? $line.': '.$view['adr_text'] : $line,$features);
        }
        if (RelationData::showsFeatures($view,$neutral)) { $rows['Merkmale']=e(implode(' · ',$features)); }
        if ($view['included_services']) { $rows['Leistungen']=e(implode(' · ',array_map([self::class,'serviceText'],$view['included_services']))); }
        foreach (['load_securing'=>'Ladungssicherung','special_notes'=>'Besonderheiten'] as $key=>$label) {
            if ($view[$key]==='' || !editorjs_has_visible_content($view[$key])) { continue; }
            $body=$richText ? (string)$richText($view[$key]) : editorjs_html($view[$key]);
            if (trim(strip_tags($body,'<img>'))!=='') { $rows[$label]=$body; }
        }
        $html='<table style="width:100%;border-collapse:separate;border-spacing:0;margin:4px 0 0 0;font-size:9.3pt;line-height:1.38;">';
        foreach ($rows as $label=>$value) {
            $html.='<tr><td style="width:22%;padding:3px 7px 3px 0;vertical-align:top;'.self::LABEL.'">'.e($label).'</td><td style="padding:3px 0;vertical-align:top;color:#202634;">'.$value.'</td></tr>';
        }
        return $html.'</table>';
    }

    /** @return list<array{label:string,unit:string,weight:string,fixed_slot:string,load_state:string,amount:string,note:string,sub:bool}> */
    private static function priceLines(array $view, string $unit=''): array
    {
        $lines=[];
        $prefix=$unit!=='' ? $unit.' · ' : '';
        $adrLabel=RelationData::adrSurchargeLabel($view);
        $withFixedSlot=RelationData::showsFixedSlot($view);
        foreach ($view['prices'] as $price) {
            $amount=OfferFreightSpotService::priceFloat((string)$price['price']);
            $adr=RelationData::adrAmount($view,$amount);
            $cells=['unit'=>$unit,'weight'=>trim((string)($price['weight'] ?? '')),'fixed_slot'=>RelationData::fixedSlotLabel($price),'load_state'=>RelationData::loadStateLabel($price)];
            if ($adr!==null && $view['adr_display']==='total') {
                $lines[]=['label'=>$prefix.RelationData::priceLabel($price,$withFixedSlot),'amount'=>OfferFreightSpotRenderer::moneyText($amount+$adr,true),'note'=>'inkl. ADR-Zuschlag '.$adrLabel,'sub'=>false]+$cells;
                continue;
            }
            $lines[]=['label'=>$prefix.RelationData::priceLabel($price,$withFixedSlot),'amount'=>OfferFreightSpotRenderer::moneyText($amount,true),'note'=>'','sub'=>false]+$cells;
            if ($adr!==null) { $lines[]=['label'=>'zzgl. ADR-Zuschlag '.$adrLabel,'amount'=>OfferFreightSpotRenderer::moneyText($adr,true),'note'=>'','sub'=>true,'unit'=>'','weight'=>'','fixed_slot'=>'','load_state'=>'']; }
        }
        return $lines;
    }

    /**
     * Preistabelle mit getrennten Spalten Gewicht | Fixplatz | Zustand | Preis (Nutzerentscheidung 10.11.2026,
     * alle Vorlagen). „Gewicht“ wird nur gedruckt, wenn mindestens ein Preis der Relation ein Gewicht hat,
     * „Zustand“ nur, wenn nicht alle Preise der Relation auf „k. A.“ stehen (Nutzerauftrag 10.11.2026).
     * „Ladeeinheit“ (Anzahl × Lademittel der Relation) steht als erste Spalte in jeder Zeile (Nutzerentscheidung 10.11.2026).
     * Überschrift der Preisspalte „Preis je LE“ (Nutzerauftrag 10.11.2026).
     * „Fixplatz“ entfällt, wenn „Fixplatz im PDF“ der Relation ausgeschaltet ist (Nutzerauftrag 10.11.2026).
     * ADR: „inkl.“-Hinweis unter dem Betrag, „zzgl.“-Folgezeile über die Textspalten.
     */
    private static function prices(array $view, string $unit=''): string
    {
        $lines=self::priceLines($view,$unit);
        if (!$lines) { return ''; }
        // Textspalten teilen sich die Breite neben der Preisspalte im Verhältnis ihrer Gewichtung.
        $wanted=array_filter([
            'unit'=>$unit!=='' ? ['Ladeeinheit',30] : null,
            'weight'=>RelationData::hasWeight($view) ? ['Gewicht',20] : null,
            'fixed_slot'=>RelationData::showsFixedSlot($view) ? ['Fixplatz',26] : null,
            'load_state'=>RelationData::hasKnownLoadState($view) ? ['Zustand',18] : null,
        ]);
        // Ohne Textspalte (kein Lademittel, Gewicht, Zustand, Fixplatz im PDF) bleibt nur die Preisspalte.
        $priceWidth=!$wanted ? 100 : (count($wanted)>=4 ? 18 : (count($wanted)===3 ? 22 : 30));
        $sum=array_sum(array_column($wanted,1));
        $columns=array_map(static fn(array $c): array => [$c[0],round($c[1]*(100-$priceWidth)/$sum,1).'%'],$wanted);
        $html='<table style="width:100%;border-collapse:separate;border-spacing:0;margin:5px 0 0 0;font-size:10pt;"><thead><tr>';
        $first=true;
        foreach ($columns as [$label,$width]) {
            $html.='<th style="width:'.$width.';'.self::TH.($first?'padding-left:0;':'').'text-align:left;">'.e($label).'</th>';
            $first=false;
        }
        $html.='<th class="pdf-table-numeric" style="width:'.$priceWidth.'%;'.self::TH.'padding-right:0;text-align:right;white-space:nowrap;">Preis je LE</th></tr>'.self::headDivider(count($columns)+1).'</thead><tbody>';
        $border='border-bottom:0.25mm solid #f0f3f6;';
        foreach ($lines as $line) {
            $size=$line['sub'] ? 'font-size:8.8pt;color:#4a5260;font-weight:normal;' : 'font-size:10pt;color:#111429;';
            $html.='<tr>';
            if ($line['sub'] && $columns) {
                $html.='<td colspan="'.count($columns).'" style="'.$border.'padding:2px 7px 4px 12px;vertical-align:top;'.$size.'">'.e($line['label']).'</td>';
            } elseif (!$line['sub']) {
                $first=true;
                foreach (array_keys($columns) as $key) {
                    $html.='<td style="'.$border.'padding:4px 7px 4px '.($first?'0':'7px').';vertical-align:top;'.$size.'">'.e($line[$key]).'</td>';
                    $first=false;
                }
            }
            $html.='<td class="pdf-table-numeric" style="'.$border.'padding:'.($line['sub']?'2px 0 4px 7px':'4px 0 4px 7px').';vertical-align:top;text-align:right;white-space:nowrap;'.$size.($line['sub']?'':'font-weight:bold;').'">'.($line['sub'] && !$columns ? e($line['label']).' ' : '').e($line['amount']);
            if ($line['note']!=='') { $html.='<br><span style="font-size:8pt;color:#6d7785;font-weight:normal;">'.e($line['note']).'</span>'; }
            $html.='</td></tr>';
        }
        return $html.'</tbody></table>';
    }

    /**
     * Mittelgraue Linie unter den Kopfzeilen der Preistabelle/„Fixplätze je Werktag“ (Nutzerentscheidung 10.11.2026,
     * alle Vorlagen). Beide PDF-Wege rendern mit mPDF simpleTables, das Zellrahmen ignoriert; deshalb wie in
     * Lager-/Zusatzleistungs-PDFs als HR-Zeile im Tabellenkopf (wird bei Seitenumbruch mit dem Kopf wiederholt).
     */
    private static function headDivider(int $columns): string
    {
        return '<tr><td colspan="'.$columns.'" style="padding:0;border:0;font-size:0;line-height:0;"><hr style="margin:0;height:0.35mm;border:0;color:#c3cad3;background-color:#c3cad3;"></td></tr>';
    }

    private static function showFixedSlots(array $view): bool
    {
        return RelationData::showsFixedSlot($view) && RelationData::hasFixedSlotPrice($view) && RelationData::hasFixedSlotValues($view);
    }

    private static function fixedSlots(array $relation, array $view): string
    {
        if (!self::showFixedSlots($view)) { return ''; }
        $from=self::terminal($relation,'from');$to=self::terminal($relation,'to');
        $html='<table style="width:100%;border-collapse:separate;border-spacing:0;margin:5px 0 0 0;font-size:9.3pt;"><thead><tr>';
        $html.='<th style="width:40%;'.self::TH.'padding-left:0;text-align:left;">Fixplätze je Werktag</th>';
        foreach (RelationData::DAYS as $label) { $html.='<th style="width:12%;'.self::TH.'text-align:right;">'.e($label).'</th>'; }
        $html.='</tr>'.self::headDivider(1+count(RelationData::DAYS)).'</thead><tbody>';
        foreach (['export'=>[$from,$to],'import'=>[$to,$from]] as $direction=>[$a,$b]) {
            $label=RelationData::SLOT_DIRECTIONS[$direction].($a!=='' && $b!=='' ? ' ('.$a.' → '.$b.')' : '');
            $html.='<tr><td style="border-bottom:0.25mm solid #f0f3f6;padding:3px 7px 3px 0;color:#202634;">'.e($label).'</td>';
            foreach (RelationData::DAYS as $day=>$dayLabel) {
                $value=$view['fixed_slots'][$day][$direction];
                $html.='<td style="border-bottom:0.25mm solid #f0f3f6;padding:3px 7px;text-align:right;color:#111429;font-weight:bold;">'.e($value!==''?$value:'–').'</td>';
            }
            $html.='</tr>';
        }
        return $html.'</tbody></table>';
    }

    /** „1 × Lademittel“ (Nutzerentscheidung 05.11.2026); im PDF als Spalte „Ladeeinheit“, im Textfallback vor der Preisvariante. */
    private static function unitText(array $relation, array $view): string
    {
        $quantity=trim((string)($relation['quantity'] ?? ''));
        $equipment=$view['load_equipment_label'];
        if ($equipment==='') { return $quantity!=='' ? 'Anzahl '.$quantity : ''; }
        return ($quantity!=='' ? $quantity.' × ' : '').$equipment;
    }

    private static function routeHtml(array $relation, array $view): string
    {
        $from=self::terminal($relation,'from');$to=self::terminal($relation,'to');
        $viceVersa=$view['vice_versa']==='1';
        $arrow=$viceVersa ? '&#8644;' : '&#8594;';
        // Bei vice versa den Text „vice versa“ anhängen – nur im PDF-Relationskopf (Nutzerentscheidung 05.11.2026).
        return e($from!==''?$from:'—').'&nbsp; <span style="font-size:15pt;font-weight:bold;line-height:1;">'.$arrow.'</span> &nbsp;'.e($to!==''?$to:'—').($viceVersa ? ' vice versa' : '');
    }

    private static function route(array $relation, array $view): string
    {
        return RelationData::routeLabel($relation,$view);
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
