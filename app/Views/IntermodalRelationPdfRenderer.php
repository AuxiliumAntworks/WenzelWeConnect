<?php
declare(strict_types=1);
namespace App\Views;

use App\Services\IntermodalRelationData as RelationData;
use App\Services\IntermodalTerminalRelationCatalog as Catalog;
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
    private const VICE_VERSA_LEGEND='v.v. ... vice versa';
    /** Kurzkopf „LMT“ nur in der PDF-Ausgabe „Tabelle“ (Nutzerauftrag 26.11.2026). */
    private const PALLET_EXCHANGE_LEGEND='LMT ... Lademitteltausch';
    private const TH='padding:3px 7px;color:#7a8491;font-size:8.1pt;font-weight:bold;text-transform:uppercase;letter-spacing:.25px;';

    /** @param array{dark?:string,primary?:string} $theme */
    public static function html(array $data, array $relations, ?array $countryOptions, array $theme, ?callable $richText=null): string
    {
        $primary=self::color($theme['primary'] ?? '','#82BC21');
        $neutral=RelationData::variant($data)==='neutral';
        $html=self::intro($data);
        // „Tabelle“ (Nutzerauftrag 26.11.2026, nur Direkt): eine Tabelle für alle Relationen statt Detail je Relation.
        if (RelationData::usesPdfTable($data)) {
            // Eine Tabelle je Relation (Nutzerentscheidung 26.11.2026), Abstand zwischen den Tabellen wie zwischen Relationen.
            $tables=[];
            foreach (array_values($relations) as $relation) {
                if (!is_array($relation)) { continue; }
                $table=self::relationsTable([$relation],$countryOptions);
                if ($table!=='') { $tables[]=$table; }
            }
            $html.=implode('<div style="height:8mm;font-size:0;line-height:0;">&nbsp;</div>',$tables);
            $catalog=self::catalogRelations($data,$richText,false);
            $pageBreak=OfferFreightSpotService::relationPageBreak($data['catalog_relations_page_break'] ?? null);
            if ($catalog==='') { return $html; }
            if (in_array($pageBreak,['before','both'],true)) { $html.=OfferContentRenderer::pageBreakHtml(); }
            $html.=$catalog;
            if (in_array($pageBreak,['after','both'],true)) { $html.=OfferContentRenderer::pageBreakHtml(); }
            return $html;
        }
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
        // Seitenumbruch für „Mögliche Relationen“ (Nutzerauftrag 25.11.2026), nur wenn der Abschnitt ausgegeben wird;
        // ein unmittelbar vorangehender Umbruch „nach der Relation“ wird nicht verdoppelt.
        $pageBreak=OfferFreightSpotService::relationPageBreak($data['catalog_relations_page_break'] ?? null);
        $breakBefore=in_array($pageBreak,['before','both'],true);
        $catalog=self::catalogRelations($data,$richText,$breakBefore || $previousBreakAfter);
        if ($catalog==='') { return $html; }
        if ($breakBefore && !$previousBreakAfter) { $html.=OfferContentRenderer::pageBreakHtml(); }
        $html.=$catalog;
        if (in_array($pageBreak,['after','both'],true)) { $html.=OfferContentRenderer::pageBreakHtml(); }
        return $html;
    }

    /** Beim Speichern übernommene Katalog-Relationen, nur bei gesetztem Haken (Nutzerauftrag 25.11.2026). */
    public static function catalogRows(array $data): array
    {
        if (empty($data['catalog_relations_pdf']) || !is_array($data['catalog_relations'] ?? null)) { return []; }
        return array_values(array_filter($data['catalog_relations'],static fn($row): bool => is_array($row)
            && trim((string)($row['from'] ?? ''))!=='' && trim((string)($row['to'] ?? ''))!==''));
    }

    /**
     * „Mögliche Relationen“ am Ende des Bausteins, alle Vorlagen (Nutzerentscheidung 25.11.2026):
     * Relation | Abfahrten | Laufzeit, leere Spalten entfallen; Hinweis als Zeile darunter.
     * Optimierung 25.11.2026: führendes „Terminal“ entfällt (nur hier), Abfahrten mehrzeilig (Editor.js),
     * Laufzeit rechtsbündig.
     */
    private static function catalogRelations(array $data, ?callable $richText, bool $pageStart=false): string
    {
        $rows=self::catalogRows($data);
        if (!$rows) { return ''; }
        // „v.v.“ als eigene Spalte nach „Relation“, nur wenn vorkommend (Nutzerentscheidung 25.11.2026).
        $hasViceVersa=(bool)array_filter($rows,static fn(array $r): bool => !empty($r['vice_versa']));
        $wanted=array_filter([
            'vice_versa'=>$hasViceVersa ? ['v.v.',8] : null,
            'departures'=>array_filter($rows,static fn(array $r): bool => Catalog::departuresText((string)($r['departures'] ?? ''))!=='') ? ['Abfahrten',30] : null,
            'transit_time'=>array_filter($rows,static fn(array $r): bool => trim((string)($r['transit_time'] ?? ''))!=='') ? ['Laufzeit',16] : null,
        ]);
        $relationWidth=100-array_sum(array_column($wanted,1));
        $columns=count($wanted)+1;
        $html='<table style="width:100%;border-collapse:separate;border-spacing:0;margin:'.($pageStart ? '0' : '12px').' 0 0 0;font-size:9.6pt;"><thead>';
        $html.='<tr><td colspan="'.$columns.'" style="padding:0 0 4px 0;font-size:10.4pt;font-weight:bold;color:#111429;">Mögliche Relationen</td></tr><tr>';
        $html.='<th style="width:'.$relationWidth.'%;'.self::TH.'padding-left:0;text-align:left;">Relation</th>';
        foreach ($wanted as $key=>[$label,$width]) {
            $html.='<th style="width:'.$width.'%;'.self::TH.($key==='transit_time' ? 'padding-right:0;text-align:right;' : 'text-align:left;').'">'.e($label).'</th>';
        }
        $html.='</tr>'.self::headDivider($columns).'</thead><tbody>';
        $border='border-bottom:0.25mm solid #f0f3f6;';
        foreach ($rows as $row) {
            $viceVersa=!empty($row['vice_versa']);
            $notesHtml=self::richCell((string)($row['notes'] ?? ''),$richText);
            $cellBorder=$notesHtml!=='' ? '' : $border;
            $html.='<tr><td style="'.$cellBorder.'padding:4px 7px 4px 0;vertical-align:top;color:#111429;font-weight:600;">'.e(self::withoutTerminal((string)$row['from']))
                .'&nbsp; <span style="font-weight:bold;">'.($viceVersa ? '&#8644;' : '&#8594;').'</span> &nbsp;'.e(self::withoutTerminal((string)$row['to'])).'</td>';
            foreach (array_keys($wanted) as $key) {
                if ($key==='vice_versa') {
                    $html.='<td style="'.$cellBorder.'padding:4px 7px;vertical-align:top;color:#202634;">'.($viceVersa ? 'v.v.' : '').'</td>';
                } elseif ($key==='departures') {
                    $value=(string)($row['departures'] ?? '');
                    $cell=editorjs_is_json(trim($value)) ? self::richCell($value,$richText) : nl2br(e(trim($value)));
                    $html.='<td style="'.$cellBorder.'padding:4px 7px;vertical-align:top;color:#202634;">'.$cell.'</td>';
                } else {
                    $html.='<td style="'.$cellBorder.'padding:4px 0 4px 7px;vertical-align:top;color:#202634;text-align:right;">'.e(trim((string)($row[$key] ?? ''))).'</td>';
                }
            }
            $html.='</tr>';
            if ($notesHtml!=='') {
                $html.='<tr><td colspan="'.$columns.'" style="'.$border.'padding:0 0 5px 0;vertical-align:top;font-size:8.8pt;color:#4a5260;">'.$notesHtml.'</td></tr>';
            }
        }
        $html.='</tbody></table>';
        // Abkürzung „v.v.“ mit Legende darunter, nur wenn eine Relation vice versa ist (Nutzerauftrag 25.11.2026).
        if ($hasViceVersa) {
            $html.='<div style="margin:4px 0 0 0;font-size:8.4pt;color:#6d7785;">'.e(self::VICE_VERSA_LEGEND).'</div>';
        }
        return $html;
    }

    /** Editor.js-Feld des Relationskatalogs: Variablen über den Renderer aufgelöst; Absatzabstände entfallen. */
    private static function richCell(string $value, ?callable $richText): string
    {
        if (trim($value)==='' || !editorjs_has_visible_content($value)) { return ''; }
        $body=$richText ? (string)$richText($value) : editorjs_html($value);
        if (trim(strip_tags($body,'<img>'))==='') { return ''; }
        return preg_replace('~<p(\s[^>]*)?>~i','<p style="margin:0;">',$body) ?? $body;
    }

    /** Nutzerauftrag 25.11.2026: in „Mögliche Relationen“ ohne führendes „Terminal“ (gespeicherte Namen unverändert). */
    private static function withoutTerminal(string $name): string
    {
        $short=preg_replace('/^Terminal\s+/u','',trim($name)) ?? $name;
        return $short!=='' ? $short : trim($name);
    }

    public static function plain(array $data, array $relations, ?array $countryOptions=null): string
    {
        $neutral=RelationData::variant($data)==='neutral';
        $lines=[];
        foreach (array_values($relations) as $index=>$relation) {
            if (!is_array($relation)) { continue; }
            $view=RelationData::view($relation);
            // Ohne Start- und Zielterminal nur „Relation 1 (Direkt)“ (Nutzerentscheidung 27.11.2026).
            $lines[]='Relation '.($index+1).' ('.($neutral?'Neutral':'Direkt').')'.(self::terminal($relation,'from')!=='' || self::terminal($relation,'to')!=='' ? ': '.self::route($relation,$view) : '');
            if (!$neutral) {
                foreach (['sender'=>'Abholung','recipient'=>'Zustellung'] as $side=>$label) {
                    $stops=SpotPriceRequestService::stopsFullLabel(SpotPriceRequestService::relationStops($relation,$side),' / ',$countryOptions);
                    if ($stops!=='') { $lines[]=$label.': '.$stops; }
                }
            }
            $lines[]='Lademittel: '.($view['load_equipment_label']!=='' ? $view['load_equipment_label'] : '—').' · Anzahl: '.(trim((string)($relation['quantity'] ?? ''))?:'—');
            if ($view['transit_time']!=='') { $lines[]='Regellaufzeit: '.$view['transit_time']; }
            foreach (self::priceLines($view,self::unitText($relation,$view),$neutral ? null : self::priceUnit($relation,$view)) as $line) { $lines[]=$line['label'].': '.$line['amount'].($line['note']!==''?' ('.$line['note'].')':''); }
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
        if ($catalog=self::catalogRows($data)) {
            $lines[]='Mögliche Relationen:';
            foreach ($catalog as $row) {
                $parts=[self::withoutTerminal((string)$row['from']).(!empty($row['vice_versa']) ? ' ⇄ ' : ' → ').self::withoutTerminal((string)$row['to']).(!empty($row['vice_versa']) ? ' v.v.' : '')];
                $departures=str_replace("\n",' / ',Catalog::departuresText((string)($row['departures'] ?? '')));
                if ($departures!=='') { $parts[]='Abfahrten: '.$departures; }
                if (trim((string)($row['transit_time'] ?? ''))!=='') { $parts[]='Laufzeit: '.trim((string)$row['transit_time']); }
                $notes=(string)($row['notes'] ?? '');
                if ($notes!=='' && editorjs_has_visible_content($notes)) { $parts[]=editorjs_plain_text($notes); }
                $lines[]='- '.implode(' · ',$parts);
            }
            if (array_filter($catalog,static fn(array $r): bool => !empty($r['vice_versa']))) { $lines[]=self::VICE_VERSA_LEGEND; }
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
        $html.='<td style="padding:5px 8px;vertical-align:middle;"><span style="font-size:7.4pt;color:#6d7785;text-transform:uppercase;letter-spacing:.45px;font-weight:bold;">'.e('Relation '.str_pad((string)($index+1),2,'0',STR_PAD_LEFT)).'</span>';
        // Direkt: keine Terminalangaben im Relationskopf (Nutzerauftrag 26.11.2026, alle Mandanten/Vorlagen);
        // Abholung und Zustellung stehen darunter, vice versa als ⇄ zwischen beiden.
        if ($neutral) { $html.='<br><span style="font-size:11pt;color:#111429;font-weight:700;line-height:1.3;">'.self::routeHtml($relation,$view).'</span>'; }
        $load=self::loadLine($relation,$view,$neutral);
        if ($load!=='') { $html.='<br><span style="font-size:9.4pt;color:#202634;font-weight:600;">'.e($load).'</span>'; }
        $html.='</td></tr></table>';
        if (!$neutral) {
            $sender=SpotPriceRequestService::stopsFullLabel(SpotPriceRequestService::relationStops($relation,'sender'),"\n",$countryOptions);
            $recipient=SpotPriceRequestService::stopsFullLabel(SpotPriceRequestService::relationStops($relation,'recipient'),"\n",$countryOptions);
            $html.='<table style="width:100%;border-collapse:separate;border-spacing:0;margin:0;font-size:8.9pt;line-height:1.35;border-left:0.25mm solid #e1e6ec;border-right:0.25mm solid #e1e6ec;border-bottom:0.25mm solid #e1e6ec;"><tr>';
            $html.='<td style="width:46%;padding:5px 8px;vertical-align:top;"><span style="'.self::LABEL.'">Abgang / Abholung</span><br><span style="color:#111429;font-weight:bold;">'.($sender!==''?nl2br(e($sender)):'—').'</span></td>';
            $viceVersa=$view['vice_versa']==='1';
            $html.='<td style="width:8%;padding:5px 2px;vertical-align:middle;text-align:center;color:'.$primary.';font-size:14pt;font-weight:bold;">'.($viceVersa ? '&#8644;<br><span style="font-size:7.4pt;color:#6d7785;font-weight:bold;white-space:nowrap;">vice versa</span>' : '&#8594;').'</td>';
            $html.='<td style="width:46%;padding:5px 8px;vertical-align:top;"><span style="'.self::LABEL.'">Ziel / Zustellung</span><br><span style="color:#111429;font-weight:bold;">'.($recipient!==''?nl2br(e($recipient)):'—').'</span></td>';
            $html.='</tr></table>';
        }
        $html.='</div>';
        $html.=$wrap(self::details($relation,$view,$richText,$neutral));
        $html.=$wrap(self::prices($view,self::unitText($relation,$view),$neutral ? null : self::priceUnit($relation,$view)));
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

    /** @return list<array{label:string,unit:string,weight:string,fixed_slot:string,load_state:string,pallet_exchange:string,amount:string,note:string,sub:bool}> */
    private static function priceLines(array $view, string $unit='', ?callable $unitFor=null): array
    {
        $lines=[];
        $relationUnit=$unit;
        $adrLabel=RelationData::adrSurchargeLabel($view);
        $withFixedSlot=RelationData::showsFixedSlot($view);
        $withPalletExchange=RelationData::showsPalletExchange($view);
        foreach ($view['prices'] as $price) {
            // Ladeeinheit je Preiszeile bei Direkt (Nutzerentscheidung 27.11.2026), sonst die der Relation.
            $unit=$unitFor!==null ? $unitFor($price) : $relationUnit;
            $prefix=$unit!=='' ? $unit.' · ' : '';
            $amount=OfferFreightSpotService::priceFloat((string)$price['price']);
            $adr=RelationData::adrAmount($view,$amount);
            $cells=['unit'=>$unit,'weight'=>trim((string)($price['weight'] ?? '')),'fixed_slot'=>RelationData::fixedSlotLabel($price),'load_state'=>RelationData::loadStateLabel($price),'pallet_exchange'=>RelationData::palletExchangeLabel($price)];
            if ($adr!==null && $view['adr_display']==='total') {
                $lines[]=['label'=>$prefix.RelationData::priceLabel($price,$withFixedSlot,$withPalletExchange),'amount'=>OfferFreightSpotRenderer::moneyText($amount+$adr,true),'note'=>'inkl. ADR-Zuschlag '.$adrLabel,'sub'=>false]+$cells;
                continue;
            }
            $lines[]=['label'=>$prefix.RelationData::priceLabel($price,$withFixedSlot,$withPalletExchange),'amount'=>OfferFreightSpotRenderer::moneyText($amount,true),'note'=>'','sub'=>false]+$cells;
            if ($adr!==null) { $lines[]=['label'=>'zzgl. ADR-Zuschlag '.$adrLabel,'amount'=>OfferFreightSpotRenderer::moneyText($adr,true),'note'=>'','sub'=>true,'unit'=>'','weight'=>'','fixed_slot'=>'','load_state'=>'','pallet_exchange'=>'']; }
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
     * „Lademitteltausch“ nach „Zustand“ nur bei eingeschaltetem „Lademitteltausch im PDF“ und wenn nicht alle Preise
     * der Relation auf „k. A.“ stehen (Nutzerauftrag 26.11.2026).
     * ADR: „inkl.“-Hinweis unter dem Betrag, „zzgl.“-Folgezeile über die Textspalten.
     */
    private static function prices(array $view, string $unit='', ?callable $unitFor=null): string
    {
        $lines=self::priceLines($view,$unit,$unitFor);
        if (!$lines) { return ''; }
        $hasUnit=array_filter($lines,static fn(array $line): bool => !$line['sub'] && $line['unit']!=='')!==[];
        // Textspalten teilen sich die Breite neben der Preisspalte im Verhältnis ihrer Gewichtung.
        $wanted=array_filter([
            'unit'=>$hasUnit ? ['Ladeeinheit',30] : null,
            'weight'=>RelationData::hasWeight($view) ? ['Gewicht',20] : null,
            'fixed_slot'=>RelationData::showsFixedSlot($view) ? ['Fixplatz',26] : null,
            'load_state'=>RelationData::hasKnownLoadState($view) ? ['Zustand',18] : null,
            'pallet_exchange'=>RelationData::showsPalletExchange($view) && RelationData::hasKnownPalletExchange($view) ? ['Lademitteltausch',30] : null,
        ]);
        // Ohne Textspalte (kein Lademittel, Gewicht, Zustand, Lademitteltausch, Fixplatz im PDF) bleibt nur die Preisspalte.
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
     * PDF-Ausgabe „Tabelle“ (Nutzerentscheidungen 26.11.2026, alle Mandanten/Vorlagen, nur Direkt):
     * Absender (alle Abholadressen) als Zeile darüber; Land (ISO-Kürzel, ausdrückliche Ausnahme) | Empfänger | PLZ | Ort | v.v. | Paletten pro Sendung | Packungen pro Sendung |
     * Fahrzeug (nur Lademittel) | Gewicht | Geplante Sendungen | Laufzeit | Fixplatz | Zustand | LMT | Preis je LE.
     * Eine Zeile je Preis mit Empfänger und Mengen der Preiszeile (ohne Empfänger: erste Zustelladresse der Relation);
     * Spalten ohne Werte im Baustein entfallen; ADR wie in der Detailansicht.
     * Übrige Angaben (Beschreibung, Merkmale, Leistungen, Ladungssicherung, Besonderheiten, Fixplätze, Abholung) entfallen.
     */
    private static function relationsTable(array $relations, ?array $countryOptions=null): string
    {
        $rows=[];
        // Feste Adresszeilen je Seite; bei „Beide“ Absender und Empfänger (Nutzerentscheidung 27.11.2026).
        $fixedStops=['sender'=>[],'recipient'=>[]];
        $fixedSide='sender';
        $hasViceVersa=false;
        foreach (array_values($relations) as $relation) {
            if (!is_array($relation)) { continue; }
            $view=RelationData::view($relation);
            $hasViceVersa=$hasViceVersa || $view['vice_versa']==='1';
            // Feste Seite (Nutzerentscheidung 26.11.2026): Absender = Abholadressen vor der Tabelle, Empfänger = Zustelladressen
            // darunter; die jeweils andere Seite ist im Editor ausgeblendet und wird nicht verwendet.
            $fixedSide=RelationData::fixedSide($view);
            foreach (RelationData::fixedStopSides($fixedSide) as $stopSide) {
                foreach (SpotPriceRequestService::relationStops($relation,$stopSide) as $stop) {
                    if (!is_array($stop) || !SpotPriceRequestService::stopHasData($stop)) { continue; }
                    $label=SpotPriceRequestService::stopLabel($stop,$countryOptions);
                    if ($label!=='') { $fixedStops[$stopSide][mb_strtolower($label)]=$label; }
                }
            }
            // Adresse je Preiszeile (Gegenseite); ohne Eintrag bleibt sie leer (Nutzerentscheidung 26.11.2026).
            $fallback=['country'=>'','customer'=>'','zip'=>'','city'=>''];
            $withFixedSlot=RelationData::showsFixedSlot($view);
            $withExchange=RelationData::showsPalletExchange($view);
            $knownState=RelationData::hasKnownLoadState($view);
            $knownExchange=RelationData::hasKnownPalletExchange($view);
            $base=['vice_versa'=>$view['vice_versa']==='1' ? 'v.v.' : '','vehicle'=>$view['load_equipment_label'],'transit_time'=>$view['transit_time']];
            if (!$view['prices']) {
                $rows[]=$fallback+$base+['pallets_per_shipment'=>'','packages_per_shipment'=>'','planned_shipments'=>'','weight'=>'','fixed_slot'=>'','load_state'=>'','pallet_exchange'=>'','amount'=>'','note'=>'','sub'=>false,'label'=>''];
                continue;
            }
            // Zwischenzeilen an ihrer Position vor dem jeweiligen Preis bzw. am Ende der Relation (Nutzerauftrag 26.11.2026).
            $separatorRows=static fn(int $position): array => array_fill(0,count(array_keys($view['table_separators'],$position,true)),['separator'=>true,'sub'=>false]);
            foreach (array_values($view['prices']) as $priceIndex=>$price) {
                array_push($rows,...$separatorRows($priceIndex));
                // „Beide“: keine Adressspalte; gespeicherte Werte der Preiszeile bleiben erhalten (Nutzerentscheidung 27.11.2026).
                $address=$fixedSide!=='both' && RelationData::hasPriceRecipient($price)
                    ? ['country'=>(string)$price['recipient_country'],'customer'=>(string)$price['recipient_name'],'zip'=>(string)$price['recipient_zip'],'city'=>(string)$price['recipient_city']]
                    : $fallback;
                $quantities=['pallets_per_shipment'=>(string)$price['pallets_per_shipment'],'packages_per_shipment'=>(string)$price['packages_per_shipment'],'planned_shipments'=>(string)$price['planned_shipments']];
                // Laufzeit je Preiszeile, sonst Regellaufzeit der Relation (Nutzerentscheidung 26.11.2026).
                $quantities['transit_time']=trim((string)($price['transit_time'] ?? ''))!=='' ? trim((string)$price['transit_time']) : $view['transit_time'];
                // Spalte „Fahrzeug“: Lademittel der Preiszeile, sonst der Relation; Anzahl der Preiszeile davor (Nutzerentscheidungen 27.11.2026).
                $vehicle=trim((string)($price['load_equipment_label'] ?? ''))!=='' ? trim((string)$price['load_equipment_label']) : $view['load_equipment_label'];
                $rowQuantity=trim((string)($price['load_quantity'] ?? ''));
                $quantities['vehicle']=$vehicle!=='' && $rowQuantity!=='' ? $rowQuantity.' × '.$vehicle : $vehicle;
                foreach (self::priceLines(['prices'=>[$price]]+$view) as $line) {
                    if ($line['sub']) { $rows[]=['sub'=>true,'label'=>$line['label'],'amount'=>$line['amount'],'note'=>'']; continue; }
                    $rows[]=$quantities+$address+$base+[
                        'weight'=>$line['weight'],
                        // Kurzwerte nur in der Tabelle (Nutzerentscheidung 26.11.2026); der Spaltenkopf nennt den Begriff.
                        'fixed_slot'=>$withFixedSlot ? self::shortChoice($line['fixed_slot']) : '',
                        'load_state'=>$knownState ? $line['load_state'] : '',
                        'pallet_exchange'=>$withExchange && $knownExchange ? self::shortChoice($line['pallet_exchange']) : '',
                        'amount'=>$line['amount'],'note'=>$line['note'],'sub'=>false,'label'=>'',
                    ];
                }
            }
            array_push($rows,...$separatorRows(count($view['prices'])));
        }
        if (!$rows) { return ''; }
        // Spalte => [Kopf => Feld]; zusammengelegte Spalten zweizeilig: PLZ/Ort und Fahrzeug/Gewicht (Nutzerentscheidung
        // 26.11.2026), Kopf und Zelle zeigen nur vorhandene Teile.
        $definitions=[
            'country'=>['Land'=>'country'],'customer'=>[($fixedSide==='recipient' ? 'Absender' : 'Empfänger')=>'customer'],'place'=>['PLZ'=>'zip','Ort'=>'city'],'vice_versa'=>['v.v.'=>'vice_versa'],
            // Kurzköpfe „Pal./Pack. je Sendung“, „Gepl. Sendungen“ direkt nach Fahrzeug/Gewicht (Nutzerentscheidung 26.11.2026).
            'vehicle'=>['Fahrzeug'=>'vehicle','Gewicht'=>'weight'],
            'pallets_per_shipment'=>['Pal. je Sendung'=>'pallets_per_shipment'],'packages_per_shipment'=>['Pack. je Sendung'=>'packages_per_shipment'],
            'planned_shipments'=>['Gepl. Sendungen'=>'planned_shipments'],'transit_time'=>['Laufzeit'=>'transit_time'],
            'fixed_slot'=>['Fixplatz'=>'fixed_slot'],'load_state'=>['Zustand'=>'load_state'],'pallet_exchange'=>['LMT'=>'pallet_exchange'],
        ];
        $numeric=['pallets_per_shipment','packages_per_shipment','planned_shipments'];
        $columns=[];
        foreach ($definitions as $key=>$parts) {
            if ($key==='vice_versa' && !$hasViceVersa) { continue; }
            $present=array_filter($parts,static function(string $field) use ($rows): bool {
                foreach ($rows as $row) { if (!$row['sub'] && trim((string)($row[$field] ?? ''))!=='') { return true; } }
                return false;
            });
            if ($present) { $columns[$key]=$present; }
        }
        // Mehr Abstand zwischen Absender-Zeile und Tabelle (Nutzerauftrag 26.11.2026).
        // Feste Adresszeile: Absender vor der Tabelle, Empfänger unter der Tabelle (Nutzerentscheidung 26.11.2026).
        // Bezeichnung in eigener Zeile, Adresse darunter (Nutzerauftrag 26.11.2026).
        $addressLine=static fn(string $side,string $margin): string => '<div style="margin:'.$margin.';font-size:9pt;line-height:1.35;color:#202634;"><span style="'.self::LABEL.'">'.e(RelationData::TABLE_FIXED_SIDES[$side]).'</span><br>'.e(implode(' · ',$fixedStops[$side])).'</div>';
        // Abstand Absender → Tabelle 10 mm (5 mm + 5 mm, Nutzerauftrag 26.11.2026).
        // „Beide“: Empfänger ebenfalls vor der Tabelle, unter dem Absender (Nutzerentscheidung 27.11.2026); 4 mm zwischen den Zeilen.
        $recipientAbove=$fixedSide==='both' && $fixedStops['recipient'];
        $html=$fixedStops['sender'] ? $addressLine('sender',$recipientAbove ? '2px 0 4mm 0' : '2px 0 10mm 0') : '';
        if ($recipientAbove) { $html.=$addressLine('recipient',$fixedStops['sender'] ? '0 0 10mm 0' : '2px 0 10mm 0'); }
        $html.='<table style="width:100%;border-collapse:separate;border-spacing:0;margin:5px 0 0 0;font-size:8.6pt;"><thead><tr>';
        $first=true;
        foreach ($columns as $key=>$parts) {
            // Breiten automatisch durch mPDF (kein Umbruch innerhalb von Wörtern, Verkleinerung bei vielen Spalten).
            $html.='<th style="'.self::TH.'font-size:7.2pt;'.($first?'padding-left:0;':'').'text-align:'.(in_array($key,$numeric,true)?'right':'left').';vertical-align:bottom;">'.implode('<br>',array_map('e',array_keys($parts))).'</th>';
            $first=false;
        }
        $html.='<th class="pdf-table-numeric" style="'.self::TH.'font-size:7.2pt;padding-right:0;text-align:right;white-space:nowrap;vertical-align:bottom;">Preis je LE</th></tr>'.self::headDivider(count($columns)+1).'</thead><tbody>';
        $border='border-bottom:0.25mm solid #f0f3f6;';
        // Dünne helle Linie zwischen zwei Preiszeilen (Nutzerauftrag 26.11.2026); mPDF-simpleTables ignoriert Zellrahmen,
        // daher als eigene Linienzeile. Nicht neben einer Zwischenzeile, nicht am Ende, nicht vor einer ADR-Folgezeile.
        $rowLine='<tr><td colspan="'.(count($columns)+1).'" style="padding:0;border:0;font-size:0;line-height:0;" data-table-row-line><hr style="margin:0;height:0.15mm;border:0;color:#e1e6ec;background-color:#e1e6ec;"></td></tr>';
        $rows=array_values($rows);
        foreach ($rows as $rowIndex=>$row) {
            $next=$rows[$rowIndex+1] ?? null;
            $lineAfter=empty($row['separator']) && $next!==null && empty($next['separator']) && empty($next['sub']);
            // Zwischenzeile: mittelgraue Linie wie unter dem Tabellenkopf über die ganze Breite (Nutzerauftrag 26.11.2026).
            if (!empty($row['separator'])) {
                // Ohne eigenen Innenabstand: vor und nach der Linie derselbe Abstand wie unter der Kopflinie (Nutzerauftrag 26.11.2026).
                $html.='<tr><td colspan="'.(count($columns)+1).'" style="padding:0;border:0;font-size:0;line-height:0;" data-table-separator><hr style="margin:0;height:0.35mm;border:0;color:#c3cad3;background-color:#c3cad3;"></td></tr>';
                continue;
            }
            $size=$row['sub'] ? 'font-size:8pt;color:#4a5260;' : 'color:#111429;';
            $html.='<tr>';
            if ($row['sub']) {
                if ($columns) { $html.='<td colspan="'.count($columns).'" style="'.$border.'padding:2px 6px 6px 12px;vertical-align:top;'.$size.'">'.e($row['label']).'</td>'; }
            } else {
                $first=true;
                foreach ($columns as $key=>$parts) {
                    $values=array_values(array_filter(array_map(static fn(string $field): string => trim((string)($row[$field] ?? '')),$parts),static fn(string $v): bool => $v!==''));
                    // „Fahrzeug“ ohne Umbruch, damit die Bezeichnung einzeilig bleibt und die Spalte breit genug wird (Nutzerauftrag 26.11.2026).
                    // Zeileninnenabstand 6 px oben/unten (Nutzerauftrag 26.11.2026); bestimmt auch den Abstand an Kopf- und Trennlinien.
                    $html.='<td style="'.$border.'padding:6px 6px 6px '.($first?'0':'6px').';vertical-align:top;'.$size.(in_array($key,$numeric,true)?'text-align:right;':'').($key==='vehicle'?'white-space:nowrap;':'').'">'.implode('<br>',array_map('e',$values)).'</td>';
                    $first=false;
                }
            }
            $html.='<td class="pdf-table-numeric" style="'.$border.'padding:'.($row['sub'] ? '2px 0 6px 6px' : '6px 0 6px 6px').';vertical-align:top;text-align:right;white-space:nowrap;'.$size.($row['sub']?'':'font-weight:bold;').'">'.($row['sub'] && !$columns ? e($row['label']).' ' : '').e((string)$row['amount']);
            if (($row['note'] ?? '')!=='') { $html.='<br><span style="font-size:7.4pt;color:#6d7785;font-weight:normal;">'.e($row['note']).'</span>'; }
            $html.='</td></tr>';
            if ($lineAfter) { $html.=$rowLine; }
        }
        $html.='</tbody></table>';
        // Legenden klein unter der Tabelle, nur für ausgegebene Spalten, in einer Zeile mit „ · “ (Nutzerauftrag 26.11.2026).
        $legends=array_values(array_filter([$hasViceVersa ? self::VICE_VERSA_LEGEND : '',isset($columns['pallet_exchange']) ? self::PALLET_EXCHANGE_LEGEND : '']));
        if ($fixedStops['recipient'] && !$recipientAbove) { $html.=$addressLine('recipient','5mm 0 0 0'); }
        if ($legends) { $html.='<div style="margin:4px 0 0 0;font-size:8.4pt;color:#6d7785;">'.e(implode(' · ',$legends)).'</div>'; }
        return $html;
    }

    /** „mit Fixplatz“ → „mit“, „ohne Lademitteltausch“ → „ohne“; „k. A.“ bleibt. */
    private static function shortChoice(string $label): string
    {
        return preg_match('/^(mit|ohne)\s/u',$label,$match) ? $match[1] : $label;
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
        $html='<table style="width:100%;border-collapse:separate;border-spacing:0;margin:5px 0 0 0;font-size:9.3pt;"><thead><tr>';
        $html.='<th style="width:40%;'.self::TH.'padding-left:0;text-align:left;">Fixplätze je Werktag</th>';
        foreach (RelationData::DAYS as $label) { $html.='<th style="width:12%;'.self::TH.'text-align:right;">'.e($label).'</th>'; }
        $html.='</tr>'.self::headDivider(1+count(RelationData::DAYS)).'</thead><tbody>';
        // Nur „Export“/„Import“ ohne Strecke (Nutzerauftrag 25.11.2026, alle Mandanten/Vorlagen).
        foreach (RelationData::SLOT_DIRECTIONS as $direction=>$label) {
            $html.='<tr><td style="border-bottom:0.25mm solid #f0f3f6;padding:3px 7px 3px 0;color:#202634;">'.e($label).'</td>';
            foreach (RelationData::DAYS as $day=>$dayLabel) {
                $value=$view['fixed_slots'][$day][$direction];
                $html.='<td style="border-bottom:0.25mm solid #f0f3f6;padding:3px 7px;text-align:right;color:#111429;font-weight:bold;">'.e($value!==''?$value:'–').'</td>';
            }
            $html.='</tr>';
        }
        return $html.'</tbody></table>';
    }

    /**
     * Ladeeinheit je Preiszeile (Direkt, Nutzerentscheidungen 27.11.2026): Anzahl der Preiszeile × Lademittel der Preiszeile;
     * ohne Lademittel der Preiszeile das der Relation (dann ohne eigene Anzahl mit Anzahl der Relation); ohne Lademittel leer.
     */
    private static function priceUnit(array $relation, array $view): callable
    {
        $fallback=self::unitText($relation,$view);
        $relationLabel=$view['load_equipment_label'];
        return static function(array $price) use ($fallback,$relationLabel): string {
            $label=trim((string)($price['load_equipment_label'] ?? ''));
            $quantity=trim((string)($price['load_quantity'] ?? ''));
            if ($label==='' && ($quantity==='' || $relationLabel==='')) { return $fallback; }
            return ($quantity!=='' ? $quantity.' × ' : '').($label!=='' ? $label : $relationLabel);
        };
    }

    /** „1 × Lademittel“ (Nutzerentscheidung 05.11.2026); im PDF als Spalte „Ladeeinheit“, im Textfallback vor der Preisvariante. */
    private static function unitText(array $relation, array $view): string
    {
        $quantity=trim((string)($relation['quantity'] ?? ''));
        $equipment=$view['load_equipment_label'];
        // Ohne Lademittel leer, kein „Anzahl N“ (Nutzerentscheidung 27.11.2026).
        if ($equipment==='') { return ''; }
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
