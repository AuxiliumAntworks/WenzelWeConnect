<?php

declare(strict_types=1);

namespace App\Services;

final class SeaFreightRenderer
{
    public static function formHtml(array $rawData, string $offerValidUntil = ''): string
    {
        $data = SeaFreightOfferService::effectiveData($rawData, $offerValidUntil);
        $html = '<input type="hidden" name="sea_freight_form_present" value="1">';
        $html .= '<div class="uk-width-1-1"><div class="uk-alert-primary" uk-alert><strong>Seefracht schnell erfassen</strong><br>Nur Relation, Container und Preis sind erforderlich. Transportdetails und separate Kosten können bei Bedarf aufgeklappt werden.</div></div>';
        $html .= '<div class="uk-width-1-1"><div class="w-sea-relations" data-sea-relations>';
        foreach ($data['relations'] as $index => $relation) {
            $html .= self::relationForm($relation, (string)$index);
        }
        $html .= '</div><button type="button" class="uk-button uk-button-default uk-margin-small-top" data-sea-add><span uk-icon="plus"></span> Weitere Relation</button></div>';
        $html .= '<div class="uk-width-1-1"><div class="w-soft uk-padding-small"><div class="uk-grid-small uk-flex-middle" uk-grid><div class="uk-width-expand@m"><strong>Gültigkeit</strong><div class="w-small w-muted">Das Datum wird automatisch aus dem Angebot übernommen.</div></div><div class="uk-width-1-4@m"><input class="uk-input" type="date" name="sea_valid_until" value="'.self::h((string)$data['valid_until']).'" readonly></div><div class="uk-width-1-3@m"><select class="uk-select" name="sea_validity_basis">'.self::options(['shipment'=>'bezogen auf Verschiffungsdatum','booking'=>'bezogen auf Buchungsdatum','departure'=>'bezogen auf Abfahrtsdatum'], (string)$data['validity_basis']).'</select></div></div></div></div>';
        $html .= '<template data-sea-template>'.self::relationForm(SeaFreightOfferService::emptyRelation(), '__INDEX__').'</template>';
        $html .= self::formScript();
        $html .= '<style>.w-sea-relation{border:1px solid #dfe5ec;border-radius:12px;padding:16px;margin-bottom:12px;background:#fff}.w-sea-relation-head{display:flex;align-items:center;justify-content:space-between;gap:12px;margin-bottom:12px}.w-sea-relation-actions{display:flex;gap:6px;flex-wrap:wrap}.w-sea-compact label{font-size:12px;font-weight:700}.w-sea-extra{display:grid;grid-template-columns:minmax(230px,1fr) 140px;gap:8px;align-items:center;margin-bottom:8px}.w-sea-extra-value{display:flex;align-items:center;gap:6px}.w-sea-extra-value input{min-width:0}.w-sea-extra-value span{min-width:28px;color:#667085}@media(max-width:640px){.w-sea-extra{grid-template-columns:1fr}.w-sea-relation-head{align-items:flex-start;flex-direction:column}}</style>';
        return $html;
    }

    private static function relationForm(array $rawRelation, string $index): string
    {
        $relation = SeaFreightOfferService::effectiveData(['relations' => [$rawRelation]])['relations'][0];
        $name = static fn(string $field): string => 'sea_relations['.$index.']['.$field.']';
        $html = '<section class="w-sea-relation" data-sea-relation><div class="w-sea-relation-head"><strong>Seefracht-Relation <span data-sea-number></span></strong><div class="w-sea-relation-actions"><button type="button" class="uk-button uk-button-default uk-button-small" data-sea-duplicate>Duplizieren</button><button type="button" class="uk-button uk-button-danger uk-button-small" data-sea-remove>Entfernen</button></div></div>';
        $html .= '<div class="uk-grid-small w-sea-compact" uk-grid>';
        $html .= '<div class="uk-width-1-2@m"><label>Abgang *</label><div class="uk-grid-small" uk-grid><div class="uk-width-1-4"><select class="uk-select" name="'.$name('origin_incoterm').'">'.self::simpleOptions(SeaFreightOfferService::incoterms(), (string)$relation['origin_incoterm']).'</select></div><div class="uk-width-3-4"><input class="uk-input" required name="'.$name('origin_place').'" value="'.self::h((string)$relation['origin_place']).'" placeholder="z.B. 8600 Bruck/Mur"></div></div></div>';
        $html .= '<div class="uk-width-1-2@m"><label>Ziel *</label><div class="uk-grid-small" uk-grid><div class="uk-width-1-4"><select class="uk-select" name="'.$name('destination_incoterm').'">'.self::simpleOptions(SeaFreightOfferService::incoterms(), (string)$relation['destination_incoterm']).'</select></div><div class="uk-width-3-4"><input class="uk-input" required name="'.$name('destination_place').'" value="'.self::h((string)$relation['destination_place']).'" placeholder="z.B. Maseru, Lesotho"></div></div></div>';
        $html .= '<div class="uk-width-1-6@m"><label>Anzahl *</label><input class="uk-input" required inputmode="decimal" name="'.$name('quantity').'" value="'.self::h((string)$relation['quantity']).'"></div>';
        $html .= '<div class="uk-width-1-6@m"><label>Größe *</label><select class="uk-select" name="'.$name('container_size').'">'.self::options(['20'=>'20 ft','40'=>'40 ft','45'=>'45 ft'], (string)$relation['container_size']).'</select></div>';
        $html .= '<div class="uk-width-1-6@m"><label>Typ *</label><select class="uk-select" name="'.$name('container_type').'">'.self::simpleOptions(['DC','HC','DC / HC','Reefer','Open Top','Flat Rack'], (string)$relation['container_type']).'</select></div>';
        $html .= '<div class="uk-width-1-3@m"><label>Preis je Container *</label><input class="uk-input uk-text-right" required inputmode="decimal" name="'.$name('price').'" value="'.self::h((string)$relation['price']).'" placeholder="0,00"></div>';
        $html .= '<div class="uk-width-1-6@m"><label>Währung</label><select class="uk-select" name="'.$name('currency').'">'.self::simpleOptions(['EUR','USD','GBP','CHF'], (string)$relation['currency']).'</select></div>';
        $html .= '<div class="uk-width-1-1"><details><summary><strong>Transportdetails</strong> <span class="w-small w-muted">Routing, Carrier, Laufzeit und Lade-/Entladezeit</span></summary><div class="uk-grid-small uk-margin-small-top" uk-grid>';
        $html .= '<div class="uk-width-1-2@m"><label>Routing</label><input class="uk-input" name="'.$name('routing').'" value="'.self::h((string)$relation['routing']).'" placeholder="Bruck/Mur – Hamburg – Colombo – Dar es Salaam"></div>';
        $html .= '<div class="uk-width-1-4@m"><label>Carrier</label><input class="uk-input" name="'.$name('carrier').'" value="'.self::h((string)$relation['carrier']).'" placeholder="z.B. MAERSK LINE"></div>';
        $html .= '<div class="uk-width-1-4@m"><label>Laufzeit ca. Tage</label><input class="uk-input" inputmode="numeric" name="'.$name('transit_days').'" value="'.self::h((string)$relation['transit_days']).'"></div>';
        $html .= '<div class="uk-width-1-2@m"><label>Lade-/Entladebedingung</label><select class="uk-select" name="'.$name('handling').'">'.self::options(['loading_site'=>'Container-Verladung durch Ladestelle','unloading_site'=>'Container-Entladung durch Entladestelle','none'=>'keine Angabe'], (string)$relation['handling']).'</select></div>';
        $html .= '<div class="uk-width-1-4@m"><label>freie Zeit in Stunden</label><input class="uk-input" inputmode="decimal" name="'.$name('free_time_hours').'" value="'.self::h((string)$relation['free_time_hours']).'"></div>';
        $html .= '<div class="uk-width-1-1"><label>Zusätzlicher Hinweis</label><input class="uk-input" name="'.$name('notes').'" value="'.self::h((string)$relation['notes']).'" placeholder="optional"></div>';
        $html .= '</div></details></div>';
        $html .= '<div class="uk-width-1-1"><details><summary><strong>Separate Kosten</strong> <span class="w-small w-muted">mit einem Klick auswählen</span></summary><div class="uk-margin-small-top"><div class="uk-margin-small-bottom"><button type="button" class="uk-button uk-button-default uk-button-small" data-sea-preset="export">Vorlage Export</button> <button type="button" class="uk-button uk-button-default uk-button-small" data-sea-preset="import">Vorlage Import</button></div>';
        foreach (SeaFreightOfferService::extraDefinitions() as $code => $definition) {
            $extra = $relation['extras'][$code];
            $extraName = 'sea_relations['.$index.'][extras]['.$code.']';
            $html .= '<div class="w-sea-extra"><label><input class="uk-checkbox" type="checkbox" data-sea-extra="'.self::h($code).'" name="'.$extraName.'[enabled]" value="1"'.(!empty($extra['enabled']) ? ' checked' : '').'> '.self::h((string)$definition['title']).'</label><div class="w-sea-extra-value"><input class="uk-input uk-form-small" name="'.$extraName.'[value]" value="'.self::h((string)$extra['value']).'"><span>'.self::h((string)$definition['suffix']).'</span></div></div>';
        }
        $html .= '<label>Weitere Positionen</label><textarea class="uk-textarea" data-editorjs="off" rows="3" name="'.$name('other_costs').'" placeholder="Eine Position je Zeile, z.B. Dokumentenprüfung EUR 45,--">'.self::h((string)$relation['other_costs']).'</textarea>';
        $html .= '</div></details></div></div></section>';
        return $html;
    }

    private static function formScript(): string
    {
        return <<<'HTML'
<script>(function(){
var root=document.querySelector('[data-sea-relations]'),tpl=document.querySelector('[data-sea-template]');if(!root||!tpl)return;
function renumber(){root.querySelectorAll('[data-sea-relation]').forEach(function(card,i){var number=card.querySelector('[data-sea-number]');if(number)number.textContent=String(i+1);card.querySelectorAll('[name]').forEach(function(el){el.name=el.name.replace(/sea_relations\[[^\]]+\]/,'sea_relations['+i+']');});});}
function append(html,after){var box=document.createElement('div');box.innerHTML=html.trim();var node=box.firstElementChild;if(after&&after.parentNode){after.parentNode.insertBefore(node,after.nextSibling);}else{root.appendChild(node);}renumber();return node;}
document.addEventListener('click',function(e){var btn=e.target.closest('[data-sea-add],[data-sea-duplicate],[data-sea-remove],[data-sea-preset]');if(!btn)return;
 if(btn.hasAttribute('data-sea-add')){append(tpl.innerHTML.replaceAll('__INDEX__',String(root.children.length)));return;}
 var card=btn.closest('[data-sea-relation]');if(!card)return;
 if(btn.hasAttribute('data-sea-remove')){if(root.querySelectorAll('[data-sea-relation]').length===1){card.querySelectorAll('input:not([type=checkbox]),textarea').forEach(function(el){if(!['1','2','EUR'].includes(el.value))el.value='';});card.querySelectorAll('input[type=checkbox]').forEach(function(el){el.checked=false;});return;}card.remove();renumber();return;}
 if(btn.hasAttribute('data-sea-duplicate')){var clone=card.cloneNode(true);card.querySelectorAll('input,select,textarea').forEach(function(source,i){var target=clone.querySelectorAll('input,select,textarea')[i];if(!target)return;if(source.type==='checkbox')target.checked=source.checked;else target.value=source.value;});card.parentNode.insertBefore(clone,card.nextSibling);renumber();return;}
 if(btn.hasAttribute('data-sea-preset')){var codes=btn.getAttribute('data-sea-preset')==='import'?['import_customs','customs_outlay','cash_advance','eust_direct']:['bill_of_lading','export_declaration'];card.querySelectorAll('[data-sea-extra]').forEach(function(el){if(codes.includes(el.getAttribute('data-sea-extra')))el.checked=true;});}
});renumber();
})();</script>
HTML;
    }

    public static function pdfHtml(array $rawData): string
    {
        $data = SeaFreightOfferService::effectiveData($rawData);
        $relations = array_values(array_filter($data['relations'], static fn(array $relation): bool => SeaFreightOfferService::hasBusinessData($relation)));
        if (!$relations) {
            return '';
        }
        $html = '';
        foreach ($relations as $index => $relation) {
            $route = trim($relation['origin_incoterm'].' '.$relation['origin_place'].' – '.$relation['destination_incoterm'].' '.$relation['destination_place']);
            $container = self::quantity((string)$relation['quantity']).' × '.$relation['container_size'].' ft '.$relation['container_type'];
            $html .= '<div style="page-break-inside:avoid;margin:0 0 10px 0;border:1px solid #dfe5ec;padding:9px 10px;">';
            $html .= '<table style="width:100%;border-collapse:collapse"><tr><td style="width:68%;vertical-align:top"><div style="font-size:7pt;color:#667085;text-transform:uppercase;font-weight:bold">Relation '.($index + 1).'</div><div style="font-size:10pt;font-weight:bold;color:#111429;margin-top:2px">'.self::h($route).'</div><div style="font-size:8.5pt;color:#2d3340;margin-top:4px">'.self::h($container).'</div></td><td style="width:32%;text-align:right;vertical-align:top"><div style="font-size:7pt;color:#667085;text-transform:uppercase;font-weight:bold">Pauschal je Container</div><div style="font-size:12pt;font-weight:bold;color:#111429;margin-top:3px">'.self::h((string)$relation['currency'].' '.self::money((string)$relation['price'])).'</div></td></tr></table>';
            $handling = self::handlingText($relation);
            if ($handling !== '') { $html .= '<div style="font-size:8pt;color:#2d3340;margin-top:6px">'.self::h($handling).'</div>'; }
            $details = [];
            if (trim((string)$relation['routing']) !== '') { $details[] = '<strong>Routing:</strong> '.self::h((string)$relation['routing']); }
            if (trim((string)$relation['transit_days']) !== '') { $details[] = '<strong>Laufzeit:</strong> ca. '.self::h((string)$relation['transit_days']).' Tage'; }
            if (trim((string)$relation['carrier']) !== '') { $details[] = '<strong>Carrier:</strong> '.self::h((string)$relation['carrier']); }
            if ($details) { $html .= '<div style="font-size:8pt;line-height:1.4;color:#2d3340;margin-top:6px">'.implode('<br>', $details).'</div>'; }
            $extras = self::extraLines($relation);
            if ($extras) {
                $html .= '<div style="font-size:8pt;font-weight:bold;color:#111429;margin-top:7px">Separat:</div><table style="width:100%;border-collapse:collapse;font-size:8pt;margin-top:2px">';
                foreach ($extras as [$title, $value]) { $html .= '<tr><td style="padding:2px 8px 2px 0;border-bottom:1px solid #edf0f4">'.self::h($title).'</td><td style="padding:2px 0;text-align:right;border-bottom:1px solid #edf0f4">'.self::h($value).'</td></tr>'; }
                $html .= '</table>';
            }
            if (trim((string)$relation['notes']) !== '') { $html .= '<div style="font-size:7.7pt;color:#555b66;margin-top:6px">'.self::h((string)$relation['notes']).'</div>'; }
            $html .= '</div>';
        }
        $validity = self::validityText($data);
        if ($validity !== '') { $html .= '<div style="font-size:8pt;color:#2d3340;margin:4px 0 6px 0"><strong>Gültigkeit:</strong> '.self::h($validity).'</div>'; }
        return $html;
    }

    public static function plain(array $rawData): string
    {
        $data = SeaFreightOfferService::effectiveData($rawData);
        $sections = [];
        foreach ($data['relations'] as $relation) {
            if (!SeaFreightOfferService::hasBusinessData($relation)) { continue; }
            $lines = [trim($relation['origin_incoterm'].' '.$relation['origin_place'].' – '.$relation['destination_incoterm'].' '.$relation['destination_place'])];
            $lines[] = self::quantity((string)$relation['quantity']).' × '.$relation['container_size'].' ft '.$relation['container_type'].' · '.$relation['currency'].' '.self::money((string)$relation['price']).' je Container';
            if (($handling = self::handlingText($relation)) !== '') { $lines[] = $handling; }
            if (trim((string)$relation['routing']) !== '') { $lines[] = 'Routing: '.$relation['routing']; }
            if (trim((string)$relation['transit_days']) !== '') { $lines[] = 'Laufzeit: ca. '.$relation['transit_days'].' Tage'; }
            if (trim((string)$relation['carrier']) !== '') { $lines[] = 'Carrier: '.$relation['carrier']; }
            foreach (self::extraLines($relation) as [$title, $value]) { $lines[] = $title.': '.$value; }
            if (trim((string)$relation['notes']) !== '') { $lines[] = $relation['notes']; }
            $sections[] = implode("\n", $lines);
        }
        if (($validity = self::validityText($data)) !== '') { $sections[] = 'Gültigkeit: '.$validity; }
        return implode("\n\n", $sections);
    }

    private static function extraLines(array $relation): array
    {
        $lines = [];
        foreach (SeaFreightOfferService::extraDefinitions() as $code => $definition) {
            $extra = $relation['extras'][$code] ?? [];
            if (empty($extra['enabled'])) { continue; }
            $value = trim((string)($extra['value'] ?? $definition['value']));
            if ($definition['mode'] === 'absolute') { $value = 'EUR '.self::money($value); }
            elseif ($definition['mode'] === 'percent') { $value = self::quantity($value).' %'; }
            elseif ($definition['mode'] === 'permille') { $value = self::quantity($value).' ‰'; }
            $note = trim((string)($definition['note'] ?? ''));
            if ($note !== '') { $value .= ' · '.$note; }
            $lines[] = [(string)$definition['title'], $value];
        }
        foreach (preg_split('/\R/u', trim((string)($relation['other_costs'] ?? ''))) ?: [] as $custom) {
            if (trim($custom) !== '') { $lines[] = [trim($custom), '']; }
        }
        return $lines;
    }

    private static function handlingText(array $relation): string
    {
        $hours = self::quantity((string)($relation['free_time_hours'] ?? '2'));
        return match ((string)($relation['handling'] ?? 'none')) {
            'loading_site' => 'Container-Verladung durch die Ladestelle innerhalb von '.$hours.' Stunden.',
            'unloading_site' => 'Container-Entladung durch die Entladestelle innerhalb von '.$hours.' Stunden.',
            default => '',
        };
    }

    private static function validityText(array $data): string
    {
        $date = trim((string)($data['valid_until'] ?? ''));
        if ($date === '') { return ''; }
        $formatted = preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $date, $m) ? $m[3].'.'.$m[2].'.'.$m[1] : $date;
        $basis = ['shipment'=>'Verschiffungsdatum','booking'=>'Buchungsdatum','departure'=>'Abfahrtsdatum'][(string)($data['validity_basis'] ?? 'shipment')] ?? 'Verschiffungsdatum';
        return $formatted.' ('.$basis.')';
    }

    private static function money(string $value): string
    {
        $raw = preg_replace('/\s+/', '', trim($value)) ?? '';
        if ($raw === '') { return '—'; }
        if (str_contains($raw, ',') && str_contains($raw, '.')) { $raw = str_replace('.', '', $raw); }
        elseif (!str_contains($raw, ',') && preg_match('/^\d{1,3}(?:\.\d{3})+$/', $raw)) { $raw = str_replace('.', '', $raw); }
        $raw = str_replace(',', '.', $raw);
        return is_numeric($raw) ? number_format((float)$raw, 2, ',', '.') : $value;
    }

    private static function quantity(string $value): string
    {
        $value = trim($value);
        if ($value === '') { return '0'; }
        $numeric = str_replace(',', '.', $value);
        if (!is_numeric($numeric)) { return $value; }
        $formatted = rtrim(rtrim(number_format((float)$numeric, 3, '.', ''), '0'), '.');
        return str_replace('.', ',', $formatted);
    }

    private static function simpleOptions(array $values, string $selected): string
    {
        $options = [];
        foreach ($values as $value) { $options[(string)$value] = (string)$value; }
        return self::options($options, $selected);
    }

    private static function options(array $options, string $selected): string
    {
        $html = '';
        foreach ($options as $value => $label) {
            $html .= '<option value="'.self::h((string)$value).'"'.((string)$value === $selected ? ' selected' : '').'>'.self::h((string)$label).'</option>';
        }
        return $html;
    }

    private static function h(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
