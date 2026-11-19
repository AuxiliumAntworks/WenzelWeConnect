<?php

declare(strict_types=1);

namespace App\Services;

final class SeaFreightRenderer
{
    public static function formHtml(array $rawData, string $offerValidUntil = '', ?array $definitions = null, array $customerAddresses = []): string
    {
        $data = SeaFreightOfferService::effectiveData($rawData, $offerValidUntil, $definitions);
        $customerPlaces = self::customerPlaces($customerAddresses);
        $html = '<input type="hidden" name="sea_freight_form_present" value="1">';
        $html .= '<div class="uk-width-1-1"><div class="uk-alert-primary" uk-alert><strong>Seefracht schnell erfassen</strong><br>Nur Relation, Container und Preis sind erforderlich. Transportdetails und separate Kosten können bei Bedarf aufgeklappt werden.</div></div>';
        $html .= '<div class="uk-width-1-1"><div class="w-sea-relations" data-sea-relations>';
        foreach ($data['relations'] as $index => $relation) {
            $html .= self::relationForm($relation, (string)$index, $data['extra_definitions'], $customerPlaces, $data['carrier_options'], $data['incoterm_definitions'], $data['load_equipment_options']);
        }
        $html .= '</div><button type="button" class="uk-button uk-button-default uk-margin-small-top" data-sea-add><span uk-icon="plus"></span> Weitere Relation</button> <button type="button" class="uk-button uk-button-default uk-margin-small-top" data-sea-add-customs>Zollstopp hinzufügen</button></div>';
        $html .= '<div class="uk-width-1-1"><section class="w-sea-relation uk-margin-small-top" data-sea-block-costs><input type="hidden" name="sea_block_costs_present" value="1"><details'.(self::extraLines($data['block_costs'], $data['extra_definitions']) ? ' open' : '').'><summary><strong>Separate Kosten</strong></summary><p class="w-small w-muted">Diese Kosten gelten unabhängig von den einzelnen Relationen und werden einmalig nach allen Relationen ausgegeben. Kosten innerhalb einer Relation gelten zusätzlich.</p>'.self::costsForm($data['block_costs'], $data['extra_definitions'], 'sea_block_costs').'</details></section></div>';
        $html .= '<div class="uk-width-1-1"><div class="w-soft uk-padding-small"><div class="uk-grid-small uk-flex-middle" uk-grid><div class="uk-width-expand@m"><strong>Gültigkeit</strong><div class="w-small w-muted">Das Datum wird automatisch aus dem Angebot übernommen.</div></div><div class="uk-width-1-4@m"><input class="uk-input" type="date" name="sea_valid_until" value="'.self::h((string)$data['valid_until']).'" readonly></div><div class="uk-width-1-3@m"><select class="uk-select" name="sea_validity_basis">'.self::options(['shipment'=>'bezogen auf Verschiffungsdatum','booking'=>'bezogen auf Buchungsdatum','departure'=>'bezogen auf Abfahrtsdatum'], (string)$data['validity_basis']).'</select></div><div class="uk-width-1-1"><input type="hidden" name="sea_incoterm_legend_setting_present" value="1"><label><input class="uk-checkbox" type="checkbox" name="sea_show_incoterm_legend_pdf" value="1"'.(!empty($data['show_incoterm_legend_pdf']) ? ' checked' : '').'> Verwendete Incoterms am Ende des Bausteins im PDF erklären</label></div></div></div></div>';
        $html .= '<template data-sea-template>'.self::relationForm(SeaFreightOfferService::emptyRelation($data['extra_definitions'], $data['incoterm_definitions'], $data['load_equipment_options']), '__INDEX__', $data['extra_definitions'], $customerPlaces, $data['carrier_options'], $data['incoterm_definitions'], $data['load_equipment_options']).'</template>';
        $html .= '<template data-sea-customs-template>'.self::relationForm(['relation_type'=>'customs_stop'], '__INDEX__', $data['extra_definitions'], $customerPlaces, $data['carrier_options'], $data['incoterm_definitions'], $data['load_equipment_options']).'</template>';
        $html .= self::formScript();
        $html .= '<style>.w-sea-relation{border:1px solid #dfe5ec;border-radius:12px;padding:16px;margin-bottom:12px;background:#fff}.w-sea-relation-head{display:flex;align-items:center;justify-content:space-between;gap:12px;margin-bottom:12px}.w-sea-relation-actions{display:flex;gap:6px;flex-wrap:wrap}.w-sea-compact label{font-size:12px;font-weight:700}.w-sea-place-tools{display:flex;align-items:center;gap:6px;margin-top:6px}.w-sea-place-tools .uk-select{min-width:0;flex:1}.w-sea-place-tools .uk-button{flex:0 0 auto;white-space:nowrap}.w-sea-extra{display:grid;grid-template-columns:minmax(230px,1fr) 140px;gap:8px;align-items:center;margin-bottom:8px}.w-sea-extra label small{display:block;margin:3px 0 0 22px;color:#667085;font-weight:400}.w-sea-extra-value{display:flex;align-items:center;gap:6px}.w-sea-extra-value input{min-width:0}.w-sea-extra-value span{min-width:28px;color:#667085}@media(max-width:640px){.w-sea-extra{grid-template-columns:1fr}.w-sea-relation-head{align-items:flex-start;flex-direction:column}.w-sea-place-tools{align-items:stretch;flex-direction:column}.w-sea-place-tools .uk-button{width:100%}}</style>';
        return $html;
    }

    private static function relationForm(array $rawRelation, string $index, array $definitions, array $customerPlaces, array $carrierOptions, array $incotermDefinitions, array $loadEquipmentOptions): string
    {
        $relation = SeaFreightOfferService::effectiveData(['relations'=>[$rawRelation], 'carrier_options'=>$carrierOptions, 'incoterm_definitions'=>$incotermDefinitions, 'load_equipment_options'=>$loadEquipmentOptions], '', $definitions)['relations'][0];
        $name = static fn(string $field): string => 'sea_relations['.$index.']['.$field.']';
        $isCustoms = $relation['relation_type'] === 'customs_stop';
        $html = '<section class="w-sea-relation" data-sea-relation><div class="w-sea-relation-head"><strong>'.($isCustoms ? 'Zollstopp' : 'Seefracht-Relation').' <span data-sea-number></span></strong><div class="w-sea-relation-actions"><button type="button" class="uk-button uk-button-default uk-button-small" data-sea-up aria-label="Relation nach oben">↑ Nach oben</button><button type="button" class="uk-button uk-button-default uk-button-small" data-sea-down aria-label="Relation nach unten">↓ Nach unten</button><button type="button" class="uk-button uk-button-default uk-button-small" data-sea-duplicate>Duplizieren</button><button type="button" class="uk-button uk-button-danger uk-button-small" data-sea-remove>Entfernen</button></div></div>';
        $html .= '<input type="hidden" name="'.$name('relation_type').'" value="'.self::h($relation['relation_type']).'">';
        if ($isCustoms) {
            $html .= '<div class="uk-grid-small w-sea-compact" uk-grid><div class="uk-width-1-2@m"><label for="sea-customs-'.$index.'">Ort des Zollstopps *</label><input class="uk-input" id="sea-customs-'.$index.'" required maxlength="250" name="'.$name('customs_place').'" value="'.self::h($relation['customs_place']).'" placeholder="z.B. Koper">'.self::customerPlaceControl('customs', 'Zollstopp', $customerPlaces).'</div>';
            $html .= '<div class="uk-width-1-2@m"><label for="sea-customs-notes-'.$index.'">Hinweis (optional)</label><input class="uk-input" id="sea-customs-notes-'.$index.'" name="'.$name('notes').'" value="'.self::h($relation['notes']).'"></div>';
            $html .= '<div class="uk-width-1-1"><details'.(self::extraLines($relation, $definitions) ? ' open' : '').'><summary><strong>Separate Kosten</strong> <span class="w-small w-muted">für diesen Zollstopp</span></summary>'.self::costsForm($relation, $definitions, 'sea_relations['.$index.']').'</details></div></div></section>';
            return $html;
        }
        $html .= '<div class="uk-grid-small w-sea-compact" uk-grid>';
        $html .= '<div class="uk-width-1-2@m"><label>Abgang *</label><div class="uk-grid-small" uk-grid><div class="uk-width-1-3"><select class="uk-select" name="'.$name('origin_incoterm').'">'.self::incotermOptions($incotermDefinitions, (string)$relation['origin_incoterm'], 'origin_enabled').'</select></div><div class="uk-width-2-3"><input class="uk-input" required name="'.$name('origin_place').'" value="'.self::h((string)$relation['origin_place']).'" placeholder="z.B. 8600 Bruck/Mur"></div></div>'.self::customerPlaceControl('origin', 'Abgang', $customerPlaces).'</div>';
        $html .= '<div class="uk-width-1-2@m"><label>Ziel *</label><div class="uk-grid-small" uk-grid><div class="uk-width-1-3"><select class="uk-select" name="'.$name('destination_incoterm').'">'.self::incotermOptions($incotermDefinitions, (string)$relation['destination_incoterm'], 'destination_enabled').'</select></div><div class="uk-width-2-3"><input class="uk-input" required name="'.$name('destination_place').'" value="'.self::h((string)$relation['destination_place']).'" placeholder="z.B. Maseru, Lesotho"></div></div>'.self::customerPlaceControl('destination', 'Ziel', $customerPlaces).'</div>';
        $html .= '<div class="uk-width-1-6@m"><label>Anzahl *</label><input class="uk-input" required inputmode="decimal" name="'.$name('quantity').'" value="'.self::h((string)$relation['quantity']).'"></div>';
        $html .= '<div class="uk-width-1-3@m"><label>Lademittel *</label><select class="uk-select" required data-sea-load-equipment name="'.$name('load_equipment_code').'">'.self::loadEquipmentSelectOptions($loadEquipmentOptions, $relation).'</select><input type="hidden" data-sea-load-equipment-label name="'.$name('load_equipment_label').'" value="'.self::h((string)$relation['load_equipment_label']).'"></div>';
        $html .= '<div class="uk-width-1-6@m"><label>Preis *</label><input class="uk-input uk-text-right" required inputmode="decimal" name="'.$name('price').'" value="'.self::h((string)$relation['price']).'" placeholder="0,00"></div>';
        $html .= '<div class="uk-width-1-6@m"><label>Preisart</label><select class="uk-select" name="'.$name('price_basis').'">'.self::options(self::priceBasisOptions(), (string)$relation['price_basis']).'</select></div>';
        $html .= '<div class="uk-width-1-6@m"><label>Währung</label><select class="uk-select" name="'.$name('currency').'">'.self::simpleOptions(['EUR','USD','GBP','CHF'], (string)$relation['currency']).'</select></div>';
        $html .= '<div class="uk-width-1-1"><details><summary><strong>Transportdetails</strong> <span class="w-small w-muted">Routing, Carrier, Laufzeit und Lade-/Entladezeit</span></summary><div class="uk-grid-small uk-margin-small-top" uk-grid>';
        $html .= '<div class="uk-width-1-2@m"><label>Routing</label><input class="uk-input" name="'.$name('routing').'" value="'.self::h((string)$relation['routing']).'" placeholder="Bruck/Mur – Hamburg – Colombo – Dar es Salaam"></div>';
        $html .= '<div class="uk-width-1-4@m"><label>Carrier</label><select class="uk-select" name="'.$name('carrier').'">'.self::carrierSelectOptions($carrierOptions, (string)$relation['carrier']).'</select></div>';
        $html .= '<div class="uk-width-1-4@m"><label>Laufzeit ca. Tage</label><input class="uk-input" inputmode="numeric" name="'.$name('transit_days').'" value="'.self::h((string)$relation['transit_days']).'"></div>';
        $html .= '<div class="uk-width-1-2@m"><label>Lade-/Entladebedingung</label><select class="uk-select" name="'.$name('handling').'">'.self::options(['loading_site'=>'Container-Verladung durch Ladestelle','unloading_site'=>'Container-Entladung durch Entladestelle','none'=>'keine Angabe'], (string)$relation['handling']).'</select></div>';
        $html .= '<div class="uk-width-1-4@m"><label>freie Zeit in Stunden</label><input class="uk-input" inputmode="decimal" name="'.$name('free_time_hours').'" value="'.self::h((string)$relation['free_time_hours']).'"></div>';
        $html .= '<div class="uk-width-1-1"><label>Zusätzlicher Hinweis</label><input class="uk-input" name="'.$name('notes').'" value="'.self::h((string)$relation['notes']).'" placeholder="optional"></div>';
        $html .= '</div></details></div>';
        $html .= '<div class="uk-width-1-1"><details><summary><strong>Separate Kosten</strong> <span class="w-small w-muted">für diese Relation</span></summary>'.self::costsForm($relation, $definitions, 'sea_relations['.$index.']').'</details></div></div></section>';
        return $html;
    }

    private static function costsForm(array $costs, array $definitions, string $prefix): string
    {
        $html = '<div class="uk-margin-small-top" data-sea-cost-scope><div class="uk-margin-small-bottom"><button type="button" class="uk-button uk-button-default uk-button-small" data-sea-preset="export">Vorlage Export</button> <button type="button" class="uk-button uk-button-default uk-button-small" data-sea-preset="import">Vorlage Import</button></div>';
        foreach ($definitions as $code => $definition) {
            $extra = $costs['extras'][$code];
            $extraName = $prefix.'[extras]['.$code.']';
            $basis = SeaFreightOfferService::basisLabel((string)($definition['basis'] ?? 'none'));
            $hint = trim(implode(' · ', array_filter([$basis, trim((string)($definition['note'] ?? ''))])));
            $html .= '<div class="w-sea-extra"><label><input class="uk-checkbox" type="checkbox" data-sea-extra="'.self::h($code).'" data-sea-extra-preset="'.self::h((string)($definition['preset'] ?? 'none')).'" name="'.self::h($extraName).'[enabled]" value="1"'.(!empty($extra['enabled']) ? ' checked' : '').'> '.self::h((string)$definition['title']).($hint !== '' ? '<small>'.self::h($hint).'</small>' : '').'</label><div class="w-sea-extra-value"><input class="uk-input uk-form-small" aria-label="'.self::h((string)$definition['title'].' – Wert').'" name="'.self::h($extraName).'[value]" value="'.self::h((string)$extra['value']).'"><span>'.self::h((string)($definition['unit'] ?? $definition['suffix'] ?? '')).'</span></div></div>';
        }
        $html .= '<label>Weitere Positionen<textarea class="uk-textarea" data-editorjs="off" rows="3" name="'.self::h($prefix).'[other_costs]" placeholder="Eine Position je Zeile, z.B. Dokumentenprüfung EUR 45,--">'.self::h((string)$costs['other_costs']).'</textarea></label></div>';
        return $html;
    }

    private static function formScript(): string
    {
        return '<script src="/assets/admin/sea-freight-relations.js?v=2"></script>';
    }

    /** @return array<int,array{label:string,place:string}> */
    private static function customerPlaces(array $addresses): array
    {
        $places = [];
        foreach ($addresses as $address) {
            if (!is_array($address)) { continue; }
            $place = trim(trim((string)($address['zip'] ?? '')).' '.trim((string)($address['city'] ?? '')));
            if ($place === '') { continue; }
            $label = trim((string)($address['label'] ?? $address['type_label'] ?? 'Kundenadresse'));
            $places[] = ['label'=>$label !== '' ? $label : 'Kundenadresse', 'place'=>$place];
        }
        return $places;
    }

    private static function customerPlaceControl(string $target, string $targetLabel, array $places): string
    {
        if (!$places) { return ''; }
        $html = '<div class="w-sea-place-tools">';
        if (count($places) > 1) {
            $html .= '<select class="uk-select uk-form-small" data-sea-customer-place-select="'.self::h($target).'" aria-label="Kundenadresse für '.self::h($targetLabel).' auswählen">';
            foreach ($places as $place) {
                $html .= '<option value="'.self::h((string)$place['place']).'">'.self::h((string)$place['label'].' · '.(string)$place['place']).'</option>';
            }
            $html .= '</select>';
        }
        $buttonPlace = count($places) === 1 ? ' data-sea-place="'.self::h((string)$places[0]['place']).'"' : '';
        $html .= '<button type="button" class="uk-button uk-button-default uk-button-small" data-sea-copy-customer-place="'.self::h($target).'"'.$buttonPlace.'><span uk-icon="download"></span> PLZ/Ort übernehmen</button></div>';
        return $html;
    }

    public static function costSettingsHtml(mixed $rawDefinitions, bool $showIncotermLegend = true, mixed $rawCarrierOptions = null, mixed $rawIncotermDefinitions = null): string
    {
        $definitions = SeaFreightOfferService::extraDefinitions($rawDefinitions);
        $html = self::catalogSettingsHtml($rawCarrierOptions, $rawIncotermDefinitions);
        $html .= '<div class="uk-width-1-1"><section class="w-sea-cost-settings" data-sea-cost-settings>';
        $html .= '<div class="w-sea-cost-settings-head"><div><h3 class="w-section-title uk-margin-remove">Separate Kosten</h3><p class="w-card-subtitle uk-margin-small-top">Kostenpositionen für diesen Seefracht-Baustein zentral pflegen. Neu eingefügte beziehungsweise bewusst aktualisierte Angebotsbausteine übernehmen diese Werte als Snapshot.</p></div><button class="uk-button uk-button-default uk-button-small" type="button" data-sea-cost-add><span uk-icon="plus"></span> Kostenposition</button></div>';
        $html .= '<div class="w-sea-cost-list" data-sea-cost-list>';
        foreach ($definitions as $index => $definition) {
            $html .= self::costSettingsRow($definition, (string)$index);
        }
        $html .= '</div><template data-sea-cost-template>'.self::costSettingsRow([
            'code'=>'', 'title'=>'', 'note'=>'', 'mode'=>'flat', 'value'=>'', 'unit'=>'EUR',
            'basis'=>'none', 'preset'=>'none', 'sort_order'=>(count($definitions) + 1) * 10,
        ], '__INDEX__').'</template>';
        $html .= '<div class="uk-margin-top"><input type="hidden" name="sea_default_incoterm_legend_setting_present" value="1"><label><input class="uk-checkbox" type="checkbox" name="sea_default_show_incoterm_legend_pdf" value="1"'.($showIncotermLegend ? ' checked' : '').'> Incoterm-Legende bei neuen Seefracht-Bausteinen standardmäßig im PDF anzeigen</label><div class="w-small w-muted uk-margin-small-top">Die Legende erscheint in kleiner Schrift am Ende des Bausteins und enthält nur tatsächlich verwendete Kürzel, zum Beispiel FCA, DAP oder CFR.</div></div>';
        $html .= '<div class="w-small w-muted uk-margin-small-top">Preisarten: Pauschalpreis (z. B. Bill of Lading), Prozent oder Promille. Als Bezugsbasis stehen Warenwert, Warenwert + Frachtkosten und Frachtkosten zur Verfügung. Der Hinweis wird im Angebot und im PDF ausgegeben.</div>';
        $html .= '</section></div>';
        $html .= <<<'HTML'
<script>(function(){
var root=document.querySelector('[data-sea-cost-settings]');if(!root)return;
var list=root.querySelector('[data-sea-cost-list]'),tpl=root.querySelector('[data-sea-cost-template]');
function renumber(){list.querySelectorAll('[data-sea-cost-row]').forEach(function(row,i){row.querySelectorAll('[name]').forEach(function(el){el.name=el.name.replace(/sea_extra_definitions\[[^\]]+\]/,'sea_extra_definitions['+i+']');});});}
root.addEventListener('click',function(event){var add=event.target.closest('[data-sea-cost-add]'),remove=event.target.closest('[data-sea-cost-remove]');if(add&&tpl){var box=document.createElement('div');box.innerHTML=tpl.innerHTML.replaceAll('__INDEX__',String(list.children.length)).trim();list.appendChild(box.firstElementChild);renumber();return;}if(remove){var row=remove.closest('[data-sea-cost-row]');if(row){row.remove();renumber();}}});
renumber();
})();</script>
HTML;
        $html .= '<style>.w-sea-cost-settings{border:1px solid rgba(17,20,41,.1);border-radius:16px;background:#f8fafc;padding:16px}.w-sea-cost-settings-head{display:flex;justify-content:space-between;align-items:flex-start;gap:16px;margin-bottom:12px}.w-sea-cost-settings-head>.uk-button{flex:0 0 auto;white-space:nowrap}.w-sea-cost-list{display:grid;gap:10px}.w-sea-cost-row{background:#fff;border:1px solid #dfe5ec;border-radius:13px;padding:12px}.w-sea-cost-row .uk-grid-small>div>label{font-size:11px;font-weight:800;color:#4b5563;text-transform:uppercase;letter-spacing:.035em}.w-sea-cost-row-actions{display:flex;justify-content:flex-end;align-items:flex-end;height:100%}@media(max-width:640px){.w-sea-cost-settings-head{flex-direction:column}.w-sea-cost-settings-head .uk-button{width:100%}.w-sea-cost-row-actions{justify-content:flex-start}}</style>';
        return $html;
    }

    private static function catalogSettingsHtml(mixed $rawCarrierOptions, mixed $rawIncotermDefinitions): string
    {
        $carrierOptions = SeaFreightOfferService::carrierOptions($rawCarrierOptions);
        $incotermDefinitions = SeaFreightOfferService::incotermDefinitions($rawIncotermDefinitions);
        $html = '<div class="uk-width-1-1"><section class="w-sea-catalog-settings" data-sea-catalog-settings><input type="hidden" name="sea_carrier_options_present" value="1"><input type="hidden" name="sea_incoterm_definitions_present" value="1">';
        $html .= '<div class="w-sea-cost-settings-head"><div><h3 class="w-section-title uk-margin-remove">Carrier</h3><p class="w-card-subtitle uk-margin-small-top">Auswahlliste für den Carrier im Seefracht-Baustein.</p></div><button class="uk-button uk-button-default uk-button-small" type="button" data-sea-carrier-add><span uk-icon="plus"></span> Carrier</button></div>';
        $html .= '<div class="w-sea-catalog-list" data-sea-carrier-list>';
        foreach ($carrierOptions as $index => $carrier) { $html .= self::carrierSettingsRow((string)$carrier, (string)$index); }
        $html .= '</div><template data-sea-carrier-template>'.self::carrierSettingsRow('', '__INDEX__').'</template>';
        $html .= '<div class="w-sea-cost-settings-head uk-margin-top"><div><h3 class="w-section-title uk-margin-remove">Abgangs- und Zielarten</h3><p class="w-card-subtitle uk-margin-small-top">Incoterm-Kürzel und Beschreibung zentral pflegen und getrennt für Abgang beziehungsweise Ziel freigeben.</p></div><button class="uk-button uk-button-default uk-button-small" type="button" data-sea-incoterm-add><span uk-icon="plus"></span> Abgangs-/Zielart</button></div>';
        $html .= '<div class="w-sea-catalog-list" data-sea-incoterm-list>';
        foreach (array_values($incotermDefinitions) as $index => $definition) { $html .= self::incotermSettingsRow($definition, (string)$index); }
        $html .= '</div><template data-sea-incoterm-template>'.self::incotermSettingsRow(['code'=>'', 'description'=>'', 'origin_enabled'=>true, 'destination_enabled'=>true], '__INDEX__').'</template>';
        $html .= '</section></div>';
        $html .= <<<'HTML'
<script>(function(){
var root=document.querySelector('[data-sea-catalog-settings]');if(!root)return;
var carrierList=root.querySelector('[data-sea-carrier-list]'),carrierTemplate=root.querySelector('[data-sea-carrier-template]'),incotermList=root.querySelector('[data-sea-incoterm-list]'),incotermTemplate=root.querySelector('[data-sea-incoterm-template]');
function append(list,template){if(!list||!template)return;var box=document.createElement('div');box.innerHTML=template.innerHTML.replaceAll('__INDEX__',String(list.children.length)).trim();var row=box.firstElementChild;list.appendChild(row);renumber();var input=row.querySelector('input[type=text]');if(input)input.focus();}
function renumber(){if(carrierList)carrierList.querySelectorAll('[data-sea-carrier-row]').forEach(function(row,i){row.querySelectorAll('[name]').forEach(function(el){el.name=el.name.replace(/sea_carrier_options\[[^\]]+\]/,'sea_carrier_options['+i+']');});});if(incotermList)incotermList.querySelectorAll('[data-sea-incoterm-row]').forEach(function(row,i){row.querySelectorAll('[name]').forEach(function(el){el.name=el.name.replace(/sea_incoterm_definitions\[[^\]]+\]/,'sea_incoterm_definitions['+i+']');});});}
root.addEventListener('click',function(event){var addCarrier=event.target.closest('[data-sea-carrier-add]'),addIncoterm=event.target.closest('[data-sea-incoterm-add]'),remove=event.target.closest('[data-sea-catalog-remove]');if(addCarrier){append(carrierList,carrierTemplate);return;}if(addIncoterm){append(incotermList,incotermTemplate);return;}if(remove){var row=remove.closest('[data-sea-carrier-row],[data-sea-incoterm-row]');if(row){row.remove();renumber();}}});renumber();
})();</script>
HTML;
        $html .= '<style>.w-sea-catalog-settings{border:1px solid rgba(17,20,41,.1);border-radius:16px;background:#f8fafc;padding:16px}.w-sea-catalog-list{display:grid;gap:8px}.w-sea-catalog-row{display:grid;grid-template-columns:minmax(180px,1fr) auto;gap:8px;align-items:center;background:#fff;border:1px solid #dfe5ec;border-radius:12px;padding:10px}.w-sea-incoterm-row{grid-template-columns:minmax(90px,.35fr) minmax(220px,1fr) auto auto auto}.w-sea-catalog-toggle{display:flex;align-items:center;gap:6px;white-space:nowrap;font-size:12px;font-weight:700}@media(max-width:760px){.w-sea-incoterm-row{grid-template-columns:1fr 1fr}.w-sea-incoterm-row .w-sea-incoterm-description{grid-column:1/-1}.w-sea-catalog-row .uk-button{justify-self:start}}</style>';
        return $html;
    }

    private static function carrierSettingsRow(string $carrier, string $index): string
    {
        return '<div class="w-sea-catalog-row" data-sea-carrier-row><input class="uk-input" type="text" required name="sea_carrier_options['.$index.'][name]" value="'.self::h($carrier).'" placeholder="z. B. MAERSK LINE"><button class="uk-button uk-button-danger uk-button-small" type="button" data-sea-catalog-remove aria-label="Carrier entfernen"><span uk-icon="trash"></span></button></div>';
    }

    private static function incotermSettingsRow(array $definition, string $index): string
    {
        $name = static fn(string $field): string => 'sea_incoterm_definitions['.$index.']['.$field.']';
        return '<div class="w-sea-catalog-row w-sea-incoterm-row" data-sea-incoterm-row>'
            .'<input class="uk-input" type="text" required maxlength="10" name="'.$name('code').'" value="'.self::h((string)($definition['code'] ?? '')).'" placeholder="z. B. FCA">'
            .'<input class="uk-input w-sea-incoterm-description" type="text" required name="'.$name('description').'" value="'.self::h((string)($definition['description'] ?? '')).'" placeholder="z. B. Frei Frachtführer">'
            .'<label class="w-sea-catalog-toggle"><input class="uk-checkbox" type="checkbox" name="'.$name('origin_enabled').'" value="1"'.(!empty($definition['origin_enabled']) ? ' checked' : '').'> Abgang</label>'
            .'<label class="w-sea-catalog-toggle"><input class="uk-checkbox" type="checkbox" name="'.$name('destination_enabled').'" value="1"'.(!empty($definition['destination_enabled']) ? ' checked' : '').'> Ziel</label>'
            .'<button class="uk-button uk-button-danger uk-button-small" type="button" data-sea-catalog-remove aria-label="Abgangs- oder Zielart entfernen"><span uk-icon="trash"></span></button></div>';
    }

    private static function costSettingsRow(array $definition, string $index): string
    {
        $name = static fn(string $field): string => 'sea_extra_definitions['.$index.']['.$field.']';
        $modeOptions = ['flat'=>'Pauschalpreis','percent'=>'Prozent','permille'=>'Promille','text'=>'Freie Preisangabe'];
        $basisOptions = ['none'=>'Keine Bezugsbasis','goods_value'=>'Warenwert','goods_and_freight'=>'Warenwert + Frachtkosten','freight_costs'=>'Frachtkosten'];
        $presetOptions = ['none'=>'Keine Schnellauswahl','export'=>'Vorlage Export','import'=>'Vorlage Import','both'=>'Export und Import'];
        $html = '<article class="w-sea-cost-row" data-sea-cost-row><input type="hidden" name="'.$name('code').'" value="'.self::h((string)($definition['code'] ?? '')).'"><div class="uk-grid-small" uk-grid>';
        $html .= '<div class="uk-width-1-3@m"><label>Bezeichnung</label><input class="uk-input" required name="'.$name('title').'" value="'.self::h((string)($definition['title'] ?? '')).'" placeholder="z. B. Bill of Lading"></div>';
        $html .= '<div class="uk-width-1-4@m"><label>Preisart</label><select class="uk-select" name="'.$name('mode').'">'.self::options($modeOptions, (string)($definition['mode'] ?? 'flat')).'</select></div>';
        $html .= '<div class="uk-width-1-6@m"><label>Preisangabe</label><input class="uk-input" name="'.$name('value').'" value="'.self::h((string)($definition['value'] ?? '')).'" placeholder="z. B. 75 oder 3"></div>';
        $html .= '<div class="uk-width-1-6@m"><label>Einheit</label><input class="uk-input" name="'.$name('unit').'" value="'.self::h((string)($definition['unit'] ?? '')).'" placeholder="EUR, %, ‰"></div>';
        $html .= '<div class="uk-width-1-3@m"><label>Bezugsbasis</label><select class="uk-select" name="'.$name('basis').'">'.self::options($basisOptions, (string)($definition['basis'] ?? 'none')).'</select></div>';
        $html .= '<div class="uk-width-1-3@m"><label>Schnellauswahl</label><select class="uk-select" name="'.$name('preset').'">'.self::options($presetOptions, (string)($definition['preset'] ?? 'none')).'</select></div>';
        $html .= '<div class="uk-width-1-6@m"><label>Sortierung</label><input class="uk-input" type="number" name="'.$name('sort_order').'" value="'.self::h((string)($definition['sort_order'] ?? 100)).'"></div>';
        $html .= '<div class="uk-width-1-6@m"><div class="w-sea-cost-row-actions"><button class="uk-button uk-button-danger uk-button-small" type="button" data-sea-cost-remove><span uk-icon="trash"></span> Entfernen</button></div></div>';
        $html .= '<div class="uk-width-1-1"><label>Hinweistext</label><input class="uk-input" name="'.$name('note').'" value="'.self::h((string)($definition['note'] ?? '')).'" placeholder="z. B. inkl. 3 Zolltarifnummern"></div>';
        return $html.'</div></article>';
    }

    public static function pdfHtml(array $rawData, ?float $baseFontSize = null): string
    {
        $data = SeaFreightOfferService::effectiveData($rawData);
        $relations = array_values(array_filter($data['relations'], static fn(array $relation): bool => SeaFreightOfferService::hasBusinessData($relation)));
        $blockCosts = self::extraLines($data['block_costs'], $data['extra_definitions']);
        if (!$relations && !$blockCosts) {
            return '';
        }
        $baseFontSize ??= is_callable('App\\Services\\SettingsReader::offer') ? \App\Services\OfferPdfSettingsService::baseFontSize() : 10.0;
        if(!is_finite($baseFontSize)||$baseFontSize<6.0||$baseFontSize>30.0)throw new \DomainException('Ungültige PDF-Basisschriftgröße.');
        $baseFontSizeCss = number_format($baseFontSize, 2, '.', '').'pt';
        $html = '';
        foreach ($relations as $index => $relation) {
            if ($relation['relation_type'] === 'customs_stop') {
                $html .= '<div data-sea-customs-stop="1" style="page-break-inside:avoid;margin:0 0 10px 0;border:1px solid #dfe5ec;padding:9px 10px;font-size:'.$baseFontSizeCss.'"><div style="font-size:7pt;color:#667085;font-weight:bold">Relation '.($index + 1).'</div><strong>Zollstopp: '.self::h($relation['customs_place']).'</strong>';
                if ($relation['notes'] !== '') { $html .= '<div>Hinweis: '.self::h($relation['notes']).'</div>'; }
                $html .= self::relationCostsPdf($relation, $data['extra_definitions'], $baseFontSizeCss);
                $html .= '</div>';
                continue;
            }
            $origin = trim($relation['origin_incoterm'].' '.$relation['origin_place']);
            $destination = trim($relation['destination_incoterm'].' '.$relation['destination_place']);
            $equipmentLabel = self::loadEquipmentLabel($relation);
            $container = self::quantity((string)$relation['quantity']).' × '.$equipmentLabel;
            $priceBasisLabel = self::priceBasisOptions()[(string)$relation['price_basis']] ?? self::priceBasisOptions()['container'];
            $html .= '<div style="page-break-inside:avoid;margin:0 0 10px 0;border:1px solid #dfe5ec;padding:9px 10px;">';
            $html .= '<table style="width:100%;border-collapse:collapse"><tr><td style="width:68%;vertical-align:top"><div style="font-size:7pt;color:#667085;text-transform:uppercase;font-weight:bold">Relation '.($index + 1).'</div><div data-sea-origin="1" style="font-size:10pt;font-weight:bold;color:#111429;margin-top:2px">'.self::h($origin).'</div><div data-sea-destination="1" style="font-size:10pt;font-weight:bold;color:#111429;margin-top:1px">'.self::h($destination).'</div><div style="font-size:'.$baseFontSizeCss.';color:#2d3340;margin-top:4px">'.self::h($container).'</div></td><td style="width:32%;text-align:right;vertical-align:top"><div style="font-size:7pt;color:#667085;font-weight:bold">'.self::h($priceBasisLabel).'</div><div style="font-size:12pt;font-weight:bold;color:#111429;margin-top:3px">'.self::h((string)$relation['currency'].' '.self::money((string)$relation['price'])).'</div></td></tr></table>';
            $html .= '<div data-sea-relation-divider="1" style="border-top:1px solid #dfe5ec;margin:7px 0 0 0"></div>';
            $details = [
                ['Anzahl Lademittel', self::quantity((string)$relation['quantity'])],
                ['Lademittel', $equipmentLabel],
            ];
            $handling = self::handlingLine($relation);
            if ($handling !== null) { $details[] = $handling; }
            if (trim((string)$relation['routing']) !== '') { $details[] = ['Routing', (string)$relation['routing']]; }
            if (trim((string)$relation['transit_days']) !== '') { $details[] = ['Laufzeit', 'ca. '.(string)$relation['transit_days'].' Tage']; }
            if (trim((string)$relation['carrier']) !== '') { $details[] = ['Carrier', (string)$relation['carrier']]; }
            if (trim((string)$relation['notes']) !== '') { $details[] = ['Hinweis', (string)$relation['notes']]; }
            if ($details) {
                $html .= '<table data-sea-transport-details="1" style="width:100%;border-collapse:collapse;font-size:'.$baseFontSizeCss.';line-height:1.4;color:#2d3340;margin-top:6px">';
                foreach ($details as [$label, $value]) {
                    $html .= '<tr><td style="width:38%;padding:2px 8px 2px 0;vertical-align:top"><strong>'.self::h($label).':</strong></td><td style="width:62%;padding:2px 0;text-align:right;vertical-align:top">'.self::h($value).'</td></tr>';
                }
                $html .= '</table>';
            }
            $html .= self::relationCostsPdf($relation, $data['extra_definitions'], $baseFontSizeCss);
            $html .= '</div>';
        }
        if ($blockCosts) {
            $html .= '<div data-sea-block-costs-pdf="1" style="margin:10px 0;font-size:'.$baseFontSizeCss.'"><strong>Separate Kosten</strong><table style="width:100%;border-collapse:collapse;margin-top:7px">';
            foreach ($blockCosts as [$title, $value]) {
                $html .= '<tr><td style="padding:2px 8px 2px 0;border-bottom:1px solid #edf0f4"><strong>'.self::h(rtrim($title, ':')).':</strong></td><td style="padding:2px 0;text-align:right;border-bottom:1px solid #edf0f4">'.self::h($value).'</td></tr>';
            }
            $html .= '</table></div>';
        }
        $validity = self::validityText($data);
        if ($validity !== '') { $html .= '<div style="font-size:'.$baseFontSizeCss.';color:#2d3340;margin:4px 0 6px 0"><strong>Gültigkeit:</strong> '.self::h($validity).'</div>'; }
        if (!empty($data['show_incoterm_legend_pdf'])) {
            $legend = self::incotermLegend($relations, $data['incoterm_definitions']);
            if ($legend !== '') { $html .= '<div style="font-size:6.5pt;line-height:1.35;color:#667085;margin:5px 0 2px 0"><strong>Incoterms® 2020:</strong> '.self::h($legend).'</div>'; }
        }
        return $html;
    }

    public static function plain(array $rawData): string
    {
        $data = SeaFreightOfferService::effectiveData($rawData);
        $sections = [];
        foreach ($data['relations'] as $relation) {
            if (!SeaFreightOfferService::hasBusinessData($relation)) { continue; }
            if ($relation['relation_type'] === 'customs_stop') {
                $lines = ['Zollstopp: '.$relation['customs_place']];
                if ($relation['notes'] !== '') { $lines[] = 'Hinweis: '.$relation['notes']; }
                foreach (self::extraLines($relation, $data['extra_definitions']) as [$title, $value]) { $lines[] = $title.($value !== '' ? ': '.$value : ''); }
                $sections[] = implode("\n", $lines);
                continue;
            }
            $lines = [trim($relation['origin_incoterm'].' '.$relation['origin_place'].' – '.$relation['destination_incoterm'].' '.$relation['destination_place'])];
            $priceBasisSuffix = (string)$relation['price_basis'] === 'delivery' ? 'je Lieferung' : 'je Container';
            $lines[] = self::quantity((string)$relation['quantity']).' × '.self::loadEquipmentLabel($relation).' · '.$relation['currency'].' '.self::money((string)$relation['price']).' '.$priceBasisSuffix;
            if (($handling = self::handlingText($relation)) !== '') { $lines[] = $handling; }
            if (trim((string)$relation['routing']) !== '') { $lines[] = 'Routing: '.$relation['routing']; }
            if (trim((string)$relation['transit_days']) !== '') { $lines[] = 'Laufzeit: ca. '.$relation['transit_days'].' Tage'; }
            if (trim((string)$relation['carrier']) !== '') { $lines[] = 'Carrier: '.$relation['carrier']; }
            foreach (self::extraLines($relation, $data['extra_definitions']) as [$title, $value]) { $lines[] = $title.': '.$value; }
            if (trim((string)$relation['notes']) !== '') { $lines[] = 'Hinweis: '.$relation['notes']; }
            $sections[] = implode("\n", $lines);
        }
        $blockCosts = self::extraLines($data['block_costs'], $data['extra_definitions']);
        if ($blockCosts) {
            $lines = ['Separate Kosten'];
            foreach ($blockCosts as [$title, $value]) { $lines[] = $title.($value !== '' ? ': '.$value : ''); }
            $sections[] = implode("\n", $lines);
        }
        if (($validity = self::validityText($data)) !== '') { $sections[] = 'Gültigkeit: '.$validity; }
        return implode("\n\n", $sections);
    }

    private static function relationCostsPdf(array $relation, array $definitions, string $baseFontSizeCss): string
    {
        $extras = self::extraLines($relation, $definitions);
        if (!$extras) { return ''; }
        $html = '<table data-sea-separate-costs="1" style="width:100%;border-collapse:collapse;font-size:'.$baseFontSizeCss.';margin-top:7px">';
        foreach ($extras as [$title, $value]) { $html .= '<tr><td style="padding:2px 8px 2px 0;border-bottom:1px solid #edf0f4"><strong>'.self::h(rtrim($title, ':')).':</strong></td><td style="padding:2px 0;text-align:right;border-bottom:1px solid #edf0f4">'.self::h($value).'</td></tr>'; }
        return $html.'</table>';
    }

    private static function extraLines(array $relation, array $definitions): array
    {
        $lines = [];
        foreach ($definitions as $code => $definition) {
            $extra = $relation['extras'][$code] ?? [];
            if (empty($extra['enabled'])) { continue; }
            $value = trim((string)($extra['value'] ?? $definition['value']));
            if ($definition['mode'] === 'flat') { $value = trim((string)($definition['unit'] ?? 'EUR').' '.self::money($value)); }
            elseif ($definition['mode'] === 'percent') { $value = self::quantity($value).' %'; }
            elseif ($definition['mode'] === 'permille') { $value = self::quantity($value).' ‰'; }
            $basis = SeaFreightOfferService::basisLabel((string)($definition['basis'] ?? 'none'));
            if ($basis !== '') { $value .= ' '.$basis; }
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
        $line = self::handlingLine($relation);
        return $line !== null ? $line[0].': '.$line[1] : '';
    }

    /** @return array{0:string,1:string}|null */
    private static function handlingLine(array $relation): ?array
    {
        $hours = self::quantity((string)($relation['free_time_hours'] ?? '2'));
        return match ((string)($relation['handling'] ?? 'none')) {
            'loading_site' => ['Container-Verladung', 'durch die Ladestelle, innerhalb von '.$hours.' Stunden.'],
            'unloading_site' => ['Container-Entladung', 'durch die Entladestelle, innerhalb von '.$hours.' Stunden.'],
            default => null,
        };
    }

    private static function incotermLegend(array $relations, array $definitions): string
    {
        $used = [];
        foreach ($relations as $relation) {
            if (($relation['relation_type'] ?? 'transport') === 'customs_stop') { continue; }
            foreach (['origin_incoterm', 'destination_incoterm'] as $field) {
                $code = strtoupper(trim((string)($relation[$field] ?? '')));
                if ($code !== '') { $used[$code] = true; }
            }
        }
        $parts = [];
        foreach ($definitions as $code => $definition) {
            if (!isset($used[$code])) { continue; }
            $description = trim((string)($definition['description'] ?? ''));
            $parts[] = $code.($description !== '' ? ' – '.$description : '');
        }
        foreach (array_keys($used) as $code) { if (!isset($definitions[$code])) { $parts[] = $code; } }
        return implode(' · ', $parts);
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

    /** @return array<string,string> */
    private static function priceBasisOptions(): array
    {
        return [
            'container' => 'Preis je Container',
            'delivery' => 'Preis je Lieferung',
        ];
    }

    private static function loadEquipmentSelectOptions(array $options, array $relation): string
    {
        $selectedCode = (string)($relation['load_equipment_code'] ?? '');
        $selectedLabel = self::loadEquipmentLabel($relation);
        $html = '';
        $selectedFound = false;
        foreach (LoadUnitOptionOrder::sortRows(SeaFreightOfferService::loadEquipmentOptions($options), static fn(array $row): string => (string)($row['label'] ?? '')) as $option) {
            $selected = $selectedCode !== '' && $selectedCode === (string)$option['code'];
            if ($selected) { $selectedFound = true; }
            $html .= '<option value="'.self::h((string)$option['code']).'" data-label="'.self::h((string)$option['label']).'"'.($selected ? ' selected' : '').'>'.self::h((string)$option['label']).'</option>';
        }
        if (!$selectedFound && $selectedLabel !== '') {
            $html = '<option value="'.self::h($selectedCode).'" data-label="'.self::h($selectedLabel).'" selected>'.self::h($selectedLabel).' (gespeichert)</option>'.$html;
        }
        return $html !== '' ? $html : '<option value="">Keine aktiven Lademittel der Kategorie Seefracht</option>';
    }

    private static function loadEquipmentLabel(array $relation): string
    {
        $label = trim((string)($relation['load_equipment_label'] ?? ''));
        return $label !== '' ? $label : trim((string)($relation['container_size'] ?? '').' ft '.(string)($relation['container_type'] ?? ''));
    }

    private static function carrierSelectOptions(array $values, string $selected): string
    {
        $options = [''=>'Carrier auswählen …'];
        foreach ($values as $value) {
            $value = trim((string)$value);
            if ($value !== '') { $options[$value] = $value; }
        }
        if ($selected !== '' && !isset($options[$selected])) { $options[$selected] = $selected.' (gespeichert)'; }
        return self::options($options, $selected);
    }

    private static function incotermOptions(array $definitions, string $selected, string $enabledField): string
    {
        $options = [];
        foreach ($definitions as $code => $definition) {
            if (empty($definition[$enabledField])) { continue; }
            $description = trim((string)($definition['description'] ?? ''));
            $options[(string)$code] = (string)$code.($description !== '' ? ' – '.$description : '');
        }
        if ($selected !== '' && !isset($options[$selected])) { $options[$selected] = $selected.' (gespeichert)'; }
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
