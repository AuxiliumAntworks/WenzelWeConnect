<?php
declare(strict_types=1);

namespace App\Services;

final class SpotPriceRequestRenderer
{
    public static function mailTemplateHtml(string $template, array $request, array $payload, array $user): string {
        $map = \App\Services\SpotPriceRequestService::mailTemplateMap($request, $payload, $user);
        // Render the template before inserting values, so user text cannot be
        // interpreted as HTML or Editor.js. The summary uses phrasing content
        // and therefore also fits inside existing paragraphs and list items.
        $prefix = 'WCPRMAIL'.bin2hex(random_bytes(12));
        $markers = $replacements = [];
        foreach ($map as $key => $value) {
            $marker = $prefix.count($markers).'END';
            $markers[$key] = $marker;
            $replacements[$marker] = $key === '{price_request.summary}' && str_contains($template, $key)
                ? (new \App\Views\ViewRenderer())->render('offers/price-request-mail-summary', compact('map', 'payload'))
                : \App\Services\MailEditorService::blockValue((string)$value);
        }
        $body = \App\Services\MailEditorService::html(\App\Services\MailEditorService::applyMap($template, $markers));
        $body = strtr($body, $replacements);
        return '<div style="'.\App\Services\MailStyleService::base().'">'.$body.'</div>';
    }

    public static function typeOptionsHtml(string $selected = 'ltl'): string {
        $selected = \App\Services\SpotPriceRequestService::typeNormalize($selected);
        $options = ['ltl'=>'LTL', 'piecegut'=>'Stückgut', 'ftl'=>'FTL'];
        $html = '';
        foreach ($options as $value => $label) {
            $html .= '<option value="'.e($value).'"'.selected($selected, $value).'>'.e($label).'</option>';
        }
        return $html;
    }

    public static function countrySelectHtml(string $name, mixed $value = 'AT', string $attrs = '', bool $preserveEmpty = false): string {
        $selected = $preserveEmpty && trim((string)$value) === '' ? '' : \App\Services\SpotPriceRequestService::firstCountryCode($value, 'AT');
        return \App\Views\CountrySelectRenderer::select(\App\Services\CountryCatalogService::options(\App\Core\Database::pdo()), $name, $selected, false, $preserveEmpty, 'Bitte Land ergänzen', $attrs);
    }

    public static function loadingUnitSelectHtml(array $loadingUnitLabels, string $name, string $selected = '', string $attrs = ''): string {
        $labels = $loadingUnitLabels;
        $html = '<select class="uk-select" name="'.e($name).'"'.($attrs !== '' ? ' '.$attrs : '').'><option value="">Lademittel wählen</option>';
        foreach ($labels as $code => $label) {
            $html .= '<option value="'.e((string)$code).'"'.selected((string)$selected, (string)$code).'>'.e((string)$label).'</option>';
        }
        $html .= '</select>';
        return $html;
    }

    public static function stopRowHtml(string $base, string $side, string $index, array $stop = [], bool $compactOptions = false, bool $preserveMissingCountries = false): string {
        $stop = \App\Services\SpotPriceRequestService::stopNormalize($stop, $preserveMissingCountries ? '' : 'AT');
        $name = $base.'['.$side.'_stops]['.$index.']';
        return '<div class="js-spot-stop uk-card uk-card-default uk-card-body uk-padding-small" style="border-radius:12px">'
            .'<div class="uk-grid-small uk-flex-bottom" uk-grid>'
            .'<div class="uk-width-1-4@m"><label>Bezeichnung / Firma</label><input class="uk-input" name="'.e($name).'[name]" value="'.e($stop['name']).'" placeholder="optional"></div>'
            .'<div class="uk-width-1-4@m"><label>Straße</label><input class="uk-input" name="'.e($name).'[street]" value="'.e($stop['street']).'" placeholder="optional"></div>'
            .'<div class="uk-width-1-6@m"><label>Land</label>'.($compactOptions
                ? '<select class="uk-select js-country-select js-spot-lazy-options" data-country-select="1" data-spot-options="country" data-selected="'.e((string)$stop['country']).'" name="'.e($name).'[country]"><option value="'.e((string)$stop['country']).'" selected>'.e(\App\Services\CountryCatalogService::name(\App\Core\Database::pdo(), (string)$stop['country'])).'</option></select>'
                : \App\Services\SpotPriceRequestRenderer::countrySelectHtml($name.'[country]', $stop['country'], '', $preserveMissingCountries))
            .'</div>'
            .'<div class="uk-width-1-6@m"><label>PLZ</label><input class="uk-input" name="'.e($name).'[zip]" value="'.e($stop['zip']).'" placeholder="PLZ"></div>'
            .'<div class="uk-width-expand@m"><label>Ort</label><input class="uk-input" name="'.e($name).'[city]" value="'.e($stop['city']).'" placeholder="Ort"></div>'
            .'<div class="uk-width-auto@m"><button type="button" class="uk-button uk-button-default js-spot-stop-remove" title="Adresse entfernen" aria-label="Adresse entfernen">×</button></div>'
            .'</div>'.(new \App\Views\ViewRenderer())->render('offers/price-request-address-hours', compact('stop', 'side', 'name')).'</div>';
    }

    public static function stopsEditorHtml(string $base, string $side, array $stops, bool $compactOptions = false, bool $preserveMissingCountries = false): string {
        $side = $side === 'recipient' ? 'recipient' : 'sender';
        if (!$stops) { $stops = [\App\Services\SpotPriceRequestService::stopNormalize([], $preserveMissingCountries ? '' : 'AT')]; }
        $title = $side === 'sender' ? 'Absender / Abholstellen' : 'Empfänger / Zustellstellen';
        $button = $side === 'sender' ? 'Absender hinzufügen' : 'Empfänger hinzufügen';
        $loadLabel = $side === 'sender' ? 'Absender auswählen' : 'Empfänger auswählen';
        $html = '<div class="uk-width-1-1"><div class="uk-card uk-card-muted uk-card-body uk-padding-small w-spot-stop-editor" data-stop-side="'.e($side).'">'
            .'<div class="uk-flex uk-flex-between uk-flex-middle uk-flex-wrap" style="gap:8px"><div><strong>'.e($title).'</strong><div class="w-small w-muted">Mehrere Adressen innerhalb derselben Relation möglich.</div></div>'
            .'<div class="uk-flex uk-flex-wrap" style="gap:6px"><button type="button" class="uk-button uk-button-default uk-button-small js-spot-load-customer-address" data-stop-side="'.e($side).'" title="Hauptadresse, Niederlassung oder Projektadresse aus Kundenstammdaten auswählen"><span uk-icon="database"></span> '.e($loadLabel).'</button><button type="button" class="uk-button uk-button-default uk-button-small js-spot-stop-add"><span uk-icon="plus"></span> '.e($button).'</button></div></div>'
            .'<div class="js-spot-stops uk-margin-small-top" style="display:grid;gap:8px">';
        foreach ($stops as $i => $stop) { $html .= \App\Services\SpotPriceRequestRenderer::stopRowHtml($base, $side, (string)$i, is_array($stop)?$stop:[], $compactOptions, $preserveMissingCountries); }
        $html .= '</div><template class="js-spot-stop-template">'.\App\Services\SpotPriceRequestRenderer::stopRowHtml($base, $side, '__STOP_INDEX__', [], $compactOptions, $preserveMissingCountries).'</template></div></div>';
        return $html;
    }

    public static function ltlPositionRowHtml(array $loadingUnitLabels, string $relationIndex, string $positionIndex, array $pos = [], bool $includePrice = true): string {
        $nameBase = 'spot_request_ltl_relations['.$relationIndex.'][positions]['.$positionIndex.']';
        $priceCell = $includePrice ? '<td><input class="uk-input uk-text-right js-spot-position-price" inputmode="decimal" name="'.e($nameBase).'[price]" value="'.e((string)($pos['price'] ?? '')).'" placeholder="z. B. 85,00 EUR je Lademittel"></td>' : '';
        return '<tr class="js-spot-ltl-position"><td><input class="uk-input uk-text-right" name="'.e($nameBase).'[quantity]" value="'.e((string)($pos['quantity'] ?? '1')).'"></td><td>'.\App\Services\SpotPriceRequestRenderer::loadingUnitSelectHtml($loadingUnitLabels, $nameBase.'[loading_unit_code]', (string)($pos['loading_unit_code'] ?? '')).'</td><td><input class="uk-input" name="'.e($nameBase).'[dimensions]" value="'.e((string)($pos['dimensions'] ?? '')).'" placeholder="L × B"></td><td><input class="uk-input uk-text-right" type="number" step="0.01" min="0" name="'.e($nameBase).'[height_cm]" value="'.e((string)($pos['height_cm'] ?? '')).'"></td><td><input class="uk-input uk-text-right" type="number" step="0.01" min="0" name="'.e($nameBase).'[weight_kg]" value="'.e((string)($pos['weight_kg'] ?? '')).'"></td>'.$priceCell.'<td class="uk-text-right"><button type="button" class="uk-button uk-button-default uk-button-small js-spot-ltl-remove-position">×</button></td></tr>';
    }

    public static function ltlRelationHtml(array $loadingUnitLabels, string $relationIndex, array $relation = [], bool $includePrice = true): string {
        $positions = (array)($relation['positions'] ?? []);
        if (!$positions) { $positions = [['quantity'=>'1','loading_unit_code'=>'','dimensions'=>'','height_cm'=>'','weight_kg'=>'','price'=>'']]; }
        $base = 'spot_request_ltl_relations['.$relationIndex.']';
        $senderStops = !empty($relation['preserve_missing_countries']) ? (array)($relation['sender_stops'] ?? []) : \App\Services\SpotPriceRequestService::relationStops($relation, 'sender', true);
        $recipientStops = !empty($relation['preserve_missing_countries']) ? (array)($relation['recipient_stops'] ?? []) : \App\Services\SpotPriceRequestService::relationStops($relation, 'recipient', true);
        $priceHeader = $includePrice ? '<th style="width:160px">Positionspreis</th>' : '';
        $html = '<div class="uk-card uk-card-default uk-card-body uk-margin-small-top js-spot-ltl-relation w-spot-relation-card"><div class="w-spot-relation-head"><div><div class="w-small w-muted">LTL-/Stückgut-Relation</div><h5 class="uk-margin-remove">Relation</h5></div><button type="button" class="uk-button uk-button-default uk-button-small js-spot-ltl-remove-relation">×</button></div>';
        $html .= '<div class="uk-grid-small uk-margin-small-top" uk-grid>'
            .\App\Services\SpotPriceRequestRenderer::stopsEditorHtml($base, 'sender', $senderStops, false, !empty($relation['preserve_missing_countries']))
            .\App\Services\SpotPriceRequestRenderer::stopsEditorHtml($base, 'recipient', $recipientStops, false, !empty($relation['preserve_missing_countries']))
            .'</div>';
        $html .= '<div class="w-spot-relation-options uk-margin-small-top"><input type="hidden" name="'.e($base).'[adr]" value="0"><label><input class="uk-checkbox" type="checkbox" name="'.e($base).'[adr]" value="1"'.(!empty($relation['adr']) && (string)$relation['adr']==='1'?' checked':'').'> ADR</label><input type="hidden" name="'.e($base).'[b2c]" value="0"><label><input class="uk-checkbox" type="checkbox" name="'.e($base).'[b2c]" value="1"'.(!empty($relation['b2c']) && (string)$relation['b2c']==='1'?' checked':'').'> B2C</label><input type="hidden" name="'.e($base).'[aviso]" value="0"><label><input class="uk-checkbox" type="checkbox" name="'.e($base).'[aviso]" value="1"'.(!empty($relation['aviso']) && (string)$relation['aviso']==='1'?' checked':'').'> Aviso</label><input type="hidden" name="'.e($base).'[tail_lift]" value="0"><label><input class="uk-checkbox" type="checkbox" name="'.e($base).'[tail_lift]" value="1"'.(!empty($relation['tail_lift']) && (string)$relation['tail_lift']==='1'?' checked':'').'> Ladebordwand</label></div>';
        $html .= '<div class="w-spot-position-box uk-margin-small-top"><div class="uk-flex uk-flex-between uk-flex-middle uk-flex-wrap" style="gap:10px"><div><strong>Positionen / Lademittel</strong><div class="w-small w-muted">Mehrere Lademittelpositionen innerhalb dieser Relation möglich.</div></div><button type="button" class="uk-button uk-button-default uk-button-small js-spot-ltl-add-position"><span uk-icon="plus"></span> Position hinzufügen</button></div><div class="uk-overflow-auto uk-margin-small-top"><table class="uk-table uk-table-small uk-table-divider uk-table-middle"><thead><tr><th style="width:90px">Anzahl</th><th style="min-width:240px">Lademittel</th><th style="min-width:170px">Abmessungen</th><th style="width:130px">Höhe cm</th><th style="width:140px">Gewicht kg</th>'.$priceHeader.'<th style="width:52px"></th></tr></thead><tbody class="js-spot-ltl-positions">';
        foreach ($positions as $i => $pos) { $html .= \App\Services\SpotPriceRequestRenderer::ltlPositionRowHtml($loadingUnitLabels, $relationIndex, (string)$i, is_array($pos)?$pos:[], $includePrice); }
        $html .= '</tbody></table></div></div>';
        $html .= '<template class="js-spot-ltl-position-template">'.\App\Services\SpotPriceRequestRenderer::ltlPositionRowHtml($loadingUnitLabels, $relationIndex, '__POS_INDEX__', [], $includePrice).'</template>';
        return $html.'</div>';
    }

    public static function ltlPositionsHtml(array $loadingUnitLabels, array $relations = [], bool $includePrice = true): string {
        if (!$relations) { $relations = [['sender_country'=>'AT','recipient_country'=>'AT','positions'=>[['quantity'=>'1','loading_unit_code'=>'','dimensions'=>'','height_cm'=>'','weight_kg'=>'','price'=>'']]]]; }
        $hint = $includePrice
            ? 'Jede Relation bildet einen eigenen Länderbereich mit Absender/Empfänger und darunter mehreren Lademittelpositionen. Preise werden als Einzelpreis je Position erfasst und mit der Anzahl zum Gesamtpreis gerechnet.'
            : 'Jede Relation bildet einen eigenen Länderbereich mit Absender/Empfänger und darunter mehreren Lademittelpositionen. Die Anfrage enthält ausschließlich Transportdaten.';
        $html = '<div class="uk-width-1-1 js-spot-request-ltl"><div class="uk-card uk-card-default uk-card-body w-spot-section-card"><div class="w-actionbar uk-margin-remove"><div><h4 class="uk-margin-remove">LTL-/Stückgut-Daten</h4><div class="w-small w-muted uk-margin-small-top">'.e($hint).'</div></div><button type="button" class="uk-button uk-button-default uk-button-small js-spot-ltl-add-relation"><span uk-icon="plus"></span> LTL-/Stückgut-Relation hinzufügen</button></div><input type="hidden" name="spot_request_ltl_relations_marker" value="1"><div class="js-spot-ltl-relations">';
        foreach ($relations as $i => $relation) { $html .= \App\Services\SpotPriceRequestRenderer::ltlRelationHtml($loadingUnitLabels, (string)$i, is_array($relation)?$relation:[], $includePrice); }
        $html .= '</div><template class="js-spot-ltl-relation-template">'.\App\Services\SpotPriceRequestRenderer::ltlRelationHtml($loadingUnitLabels, '__LTL_INDEX__', ['sender_country'=>'AT','recipient_country'=>'AT','positions'=>[['quantity'=>'1']]], $includePrice).'</template>';
        return $html.'</div></div>';
    }

    public static function ftlRelationHtml(string $relationIndex, array $relation = [], bool $includePrice = true, ?array $terminals = null): string {
        $loading = \App\Services\FreightLoadingTypeService::normalize((string)($relation['loading_type'] ?? 'side'));
        $loadingOther = trim((string)($relation['loading_type_other'] ?? ''));
        $base = 'spot_request_ftl_relations['.$relationIndex.']';
        $senderStops = !empty($relation['preserve_missing_countries']) ? (array)($relation['sender_stops'] ?? []) : \App\Services\SpotPriceRequestService::relationStops($relation, 'sender', true);
        $recipientStops = !empty($relation['preserve_missing_countries']) ? (array)($relation['recipient_stops'] ?? []) : \App\Services\SpotPriceRequestService::relationStops($relation, 'recipient', true);
        $fieldWidth = $includePrice ? 'uk-width-1-4@m' : 'uk-width-1-3@m';
        $priceField = $includePrice ? '<div class="uk-width-1-4@m"><label>Positionspreis</label><input class="uk-input uk-text-right js-spot-position-price" inputmode="decimal" name="'.e($base).'[price]" value="'.e((string)($relation['price'] ?? '')).'" placeholder="z. B. 850,00 EUR"></div>' : '';
        $html = '<div class="uk-card uk-card-default uk-card-body uk-margin-small-top js-spot-ftl-relation w-spot-relation-card"><div class="w-spot-relation-head"><div><div class="w-small w-muted">FTL-Relation</div><h5 class="uk-margin-remove">Relation</h5></div><button type="button" class="uk-button uk-button-default uk-button-small js-spot-ftl-remove-relation">×</button></div>';
        $html .= '<div class="uk-grid-small uk-margin-small-top" uk-grid>'
            .\App\Services\SpotPriceRequestRenderer::stopsEditorHtml($base, 'sender', $senderStops, false, !empty($relation['preserve_missing_countries']))
            .\App\Services\SpotPriceRequestRenderer::stopsEditorHtml($base, 'recipient', $recipientStops, false, !empty($relation['preserve_missing_countries']))
            .'</div>';
        $html .= '<div class="uk-grid-small uk-margin-small-top" uk-grid><div class="uk-width-1-6@m"><label>Anzahl</label><input class="uk-input uk-text-right" name="'.e($base).'[quantity]" value="'.e((string)($relation['quantity'] ?? '1')).'"></div><div class="'.$fieldWidth.'"><label>Trailer</label><input class="uk-input" name="'.e($base).'[trailer]" value="'.e((string)($relation['trailer'] ?? 'Standard-Planentrailer')).'"></div><div class="'.$fieldWidth.'"><label>Beladung</label><select class="uk-select js-ftl-loading-type" name="'.e($base).'[loading_type]"><option value="define"'.selected($loading,'define').'>nicht definiert</option><option value="side"'.selected($loading,'side').'>seitliche Beladung</option><option value="rear"'.selected($loading,'rear').'>Heckbeladung</option><option value="side_rear"'.selected($loading,'side_rear').'>Seiten- und Heckbeladung möglich</option><option value="crane"'.selected($loading,'crane').'>Kranbeladung</option><option value="other"'.selected($loading,'other').'>Sonstiges</option></select></div>'.$priceField.'<div class="uk-width-1-1 js-ftl-loading-other"'.($loading === 'other' ? '' : ' hidden').'><label>Beladung – Beschreibung</label><input class="uk-input" name="'.e($base).'[loading_type_other]" value="'.e($loadingOther).'" placeholder="Beladungsart beschreiben"></div><div class="uk-width-1-1"><label>Beschreibung</label><input class="uk-input" name="'.e($base).'[description]" value="'.e((string)($relation['description'] ?? '')).'"></div></div>';
        $html .= '<div class="w-spot-relation-options uk-margin-small-top"><input type="hidden" name="'.e($base).'[adr]" value="0"><label><input class="uk-checkbox" type="checkbox" name="'.e($base).'[adr]" value="1"'.(!empty($relation['adr']) && (string)$relation['adr']==='1'?' checked':'').'> ADR</label><input type="hidden" name="'.e($base).'[b2c]" value="0"><label><input class="uk-checkbox" type="checkbox" name="'.e($base).'[b2c]" value="1"'.(!empty($relation['b2c']) && (string)$relation['b2c']==='1'?' checked':'').'> B2C</label><input type="hidden" name="'.e($base).'[aviso]" value="0"><label><input class="uk-checkbox" type="checkbox" name="'.e($base).'[aviso]" value="1"'.(!empty($relation['aviso']) && (string)$relation['aviso']==='1'?' checked':'').'> Aviso</label><input type="hidden" name="'.e($base).'[pallet_exchange]" value="0"><label><input class="uk-checkbox" type="checkbox" name="'.e($base).'[pallet_exchange]" value="1"'.(!empty($relation['pallet_exchange']) && (string)$relation['pallet_exchange']==='1'?' checked':'').'> Lademitteltausch</label></div>';
        if ($terminals !== null) { $html .= (new \App\Views\ViewRenderer())->render('intermodal/terminal-fields', ['base'=>$base, 'relation'=>$relation, 'terminals'=>$terminals]); }
        return $html.'</div>';
    }

    public static function ftlFormHtml(array $relations = [], bool $includePrice = true, ?array $terminals = null): string {
        if (!$relations) { $relations = [['sender_country'=>'AT','recipient_country'=>'AT','trailer'=>'Standard-Planentrailer','loading_type'=>'side']]; }
        $hint = $includePrice
            ? 'Jede FTL-Relation hat einen eigenen Länderbereich mit Absender/Empfänger, Anzahl, Trailerdaten und Positionspreis. Der Gesamtpreis ergibt sich aus Anzahl mal Positionspreis.'
            : 'Jede FTL-Relation hat einen eigenen Länderbereich mit Absender/Empfänger und Trailerdaten. Die Anfrage enthält ausschließlich Transportdaten.';
        $html = '<div class="uk-width-1-1 js-spot-request-ftl" style="display:none"><div class="uk-card uk-card-default uk-card-body w-spot-section-card"><div class="w-actionbar uk-margin-remove"><div><h4 class="uk-margin-remove">FTL-Daten</h4><div class="w-small w-muted uk-margin-small-top">'.e($hint).'</div></div><button type="button" class="uk-button uk-button-default uk-button-small js-spot-ftl-add-relation"><span uk-icon="plus"></span> FTL-Relation hinzufügen</button></div><input type="hidden" name="spot_request_ftl_relations_marker" value="1"><div class="js-spot-ftl-relations">';
        foreach ($relations as $i => $relation) { $html .= \App\Services\SpotPriceRequestRenderer::ftlRelationHtml((string)$i, is_array($relation)?$relation:[], $includePrice, $terminals); }
        $html .= '</div><template class="js-spot-ftl-relation-template">'.\App\Services\SpotPriceRequestRenderer::ftlRelationHtml('__FTL_INDEX__', ['sender_country'=>'AT','recipient_country'=>'AT','trailer'=>'Standard-Planentrailer','loading_type'=>'side'], $includePrice, $terminals).'</template>';
        return $html.'</div></div>';
    }

    public static function formScript(string $selectId): string {
        $safeSelectId = e($selectId);
        return <<<HTML
    <script>(function(){
      const sel=document.getElementById("{$safeSelectId}");
      const ltl=[...document.querySelectorAll(".js-spot-request-ltl")];
      const ftl=[...document.querySelectorAll(".js-spot-request-ftl")];
      function syncType(){const isFtl=sel&&sel.value==="ftl"; ltl.forEach(el=>el.style.display=isFtl?"none":""); ftl.forEach(el=>el.style.display=isFtl?"":"none"); updateCalculatedPrice();}
      function syncFtlLoadingOther(scope){
        (scope||document).querySelectorAll(".js-spot-ftl-relation").forEach(function(rel){
          const select=rel.querySelector(".js-ftl-loading-type"), field=rel.querySelector(".js-ftl-loading-other");
          if(field)field.hidden=!(select&&select.value==="other");
        });
      }
      function parseMoney(raw){
        let value=String(raw||"").trim();
        if(!/\d/.test(value))return null;
        value=value.replace(/[^0-9,.-]/g,"");
        if(!/\d/.test(value))return null;
        const comma=value.lastIndexOf(","), dot=value.lastIndexOf(".");
        if(comma>-1&&dot>-1){ if(comma>dot){value=value.replace(/\./g,"").replace(",",".");} else {value=value.replace(/,/g,"");} }
        else if(comma>-1){value=value.replace(/\./g,"").replace(",",".");}
        else if((value.match(/\./g)||[]).length>1){const last=value.lastIndexOf("."); value=value.slice(0,last).replace(/\./g,"")+value.slice(last);}
        const n=Number(value); return Number.isFinite(n)?n:null;
      }
      function formatMoney(n){return n.toLocaleString("de-DE",{minimumFractionDigits:2,maximumFractionDigits:2})+" EUR";}
      function activePriceInputs(){
        const isFtl=sel&&sel.value==="ftl"; const root=isFtl?".js-spot-request-ftl":".js-spot-request-ltl";
        return [...document.querySelectorAll(root+" .js-spot-position-price")].filter(function(el){return !el.disabled;});
      }
      function quantityForPriceInput(el){
        const row=el.closest(".js-spot-ltl-position")||el.closest(".js-spot-ftl-relation");
        if(!row)return 1;
        const q=row.querySelector('input[name*="[quantity]"]');
        const n=parseMoney(q&&q.value?q.value:"1");
        return n&&n>0?n:1;
      }
      function updateCalculatedPrice(){
        const outputs=[...document.querySelectorAll(".js-spot-calculated-price")]; if(!outputs.length)return;
        let sum=0, filled=0, invalid=0;
        activePriceInputs().forEach(function(el){const raw=String(el.value||"").trim(); if(raw==="")return; filled++; const n=parseMoney(raw); if(n===null){invalid++; return;} sum+=n*quantityForPriceInput(el);});
        let text="Noch keine Positionspreise erfasst";
        if(filled>0&&invalid===0){text=formatMoney(sum);}
        else if(filled>0&&invalid>0){text=filled+" Positionspreise erfasst";}
        outputs.forEach(function(el){ if("value" in el){el.value=text;} else {el.textContent=text;} });
      }
      function renumberStops(rel){
        if(!rel)return;
        rel.querySelectorAll(".w-spot-stop-editor").forEach(function(editor){
          const side=editor.dataset.stopSide==="recipient"?"recipient":"sender";
          editor.querySelectorAll(".js-spot-stop").forEach(function(row,idx){
            row.querySelectorAll("input,select,textarea").forEach(function(el){
              if(el.name){el.name=el.name.replace(new RegExp("\\["+side+"_stops\\]\\[[^\\]]+\\]"),"["+side+"_stops]["+idx+"]");}
            });
          });
          const tpl=editor.querySelector(".js-spot-stop-template");
          if(tpl){tpl.innerHTML=tpl.innerHTML.replace(new RegExp("\\["+side+"_stops\\]\\[[^\\]]+\\]","g"),"["+side+"_stops][__STOP_INDEX__]");}
        });
      }
      function renumberPositions(rel){
        if(!rel)return;
        rel.querySelectorAll(".js-spot-ltl-position").forEach(function(row,idx){
          row.querySelectorAll("input,select,textarea").forEach(function(el){
            if(el.name){el.name=el.name.replace(/\[positions\]\[[^\]]+\]/,"[positions]["+idx+"]");}
          });
        });
        const tpl=rel.querySelector(".js-spot-ltl-position-template");
        if(tpl){tpl.innerHTML=tpl.innerHTML.replace(/\[positions\]\[[^\]]+\]/g,"[positions][__POS_INDEX__]");}
      }
      function renumberLtl(){
        document.querySelectorAll(".js-spot-ltl-relations .js-spot-ltl-relation").forEach(function(rel,idx){
          rel.querySelectorAll("input,select,textarea").forEach(function(el){
            if(el.name){el.name=el.name.replace(/spot_request_ltl_relations\[[^\]]+\]/,"spot_request_ltl_relations["+idx+"]");}
          });
          const tpl=rel.querySelector(".js-spot-ltl-position-template");
          if(tpl){tpl.innerHTML=tpl.innerHTML.replace(/spot_request_ltl_relations\[[^\]]+\]/g,"spot_request_ltl_relations["+idx+"]");}
          rel.querySelectorAll(".js-spot-stop-template").forEach(function(stopTpl){stopTpl.innerHTML=stopTpl.innerHTML.replace(/spot_request_ltl_relations\[[^\]]+\]/g,"spot_request_ltl_relations["+idx+"]");});
          renumberPositions(rel);
          renumberStops(rel);
        });
      }
      function renumberFtl(){
        document.querySelectorAll(".js-spot-ftl-relations .js-spot-ftl-relation").forEach(function(rel,idx){
          rel.querySelectorAll("input,select,textarea").forEach(function(el){
            if(el.name){el.name=el.name.replace(/spot_request_ftl_relations\[[^\]]+\]/,"spot_request_ftl_relations["+idx+"]");}
          });
          rel.querySelectorAll(".js-spot-stop-template").forEach(function(tpl){tpl.innerHTML=tpl.innerHTML.replace(/spot_request_ftl_relations\[[^\]]+\]/g,"spot_request_ftl_relations["+idx+"]");});
          renumberStops(rel);
        });
      }
      function clearLtlPosition(row){
        row.querySelectorAll("input").forEach(function(i){ if(i.name.indexOf("quantity")!==-1){i.value="1";} else {i.value="";} });
        row.querySelectorAll("select").forEach(function(s){s.value=""; s.dispatchEvent(new Event("change",{bubbles:true}));});
      }
      function notifySpot(message,status){
        if(window.UIkit&&window.UIkit.notification){window.UIkit.notification({message:message,status:status||"primary",pos:"top-right"});}
        else { window.alert(message); }
      }
      function selectedCustomerId(){
        const sel=document.getElementById("spotQuickCustomer");
        if(sel&&sel.value)return sel.value;
        const offerCustomer=document.getElementById("spotOfferCustomerId");
        return offerCustomer&&offerCustomer.value?offerCustomer.value:"";
      }
      function closeAddressMenus(){
        document.querySelectorAll(".js-spot-address-choice-menu").forEach(function(el){el.remove();});
      }
      function setField(row,key,value){
        const el=row&&row.querySelector('[name$="['+key+']"]');
        if(!el)return;
        if(el.tagName==="SELECT"&&value&&![...el.options].some(function(o){return o.value===value;})){
          const opt=document.createElement("option"); opt.value=value; opt.textContent=value; el.appendChild(opt);
        }
        el.value=value||"";
        el.dispatchEvent(new Event("change",{bubbles:true}));
      }
      function fillStopFromAddress(editor,address){
        const body=editor&&editor.querySelector(".js-spot-stops");
        let row=body&&body.querySelector(".js-spot-stop");
        const tpl=editor&&editor.querySelector(".js-spot-stop-template");
        if(!row&&body&&tpl){
          body.insertAdjacentHTML("beforeend",tpl.innerHTML.replace(/__STOP_INDEX__/g,"0"));
          row=body.querySelector(".js-spot-stop");
        }
        if(!row)return false;
        setField(row,"name",address.name||"");
        setField(row,"street",address.street||"");
        setField(row,"country",address.country||"AT");
        setField(row,"zip",address.zip||"");
        setField(row,"city",address.city||"");
        document.dispatchEvent(new CustomEvent("spot:address-selected",{detail:{row:row,address:address}}));
        renumberStops(editor.closest(".js-spot-ltl-relation,.js-spot-ftl-relation"));
        return true;
      }
      function addressTitle(address){
        return [address.label||"Kundenadresse", address.type_label||""].filter(Boolean).join(" · ");
      }
      function addressSubline(address){
        return address.subline||[address.street||"",[(address.country||""),(address.zip||""),(address.city||"")].filter(Boolean).join(" ")].filter(Boolean).join(", ");
      }
      function showAddressChoices(btn,editor,addresses){
        closeAddressMenus();
        const menu=document.createElement("div");
        menu.className="js-spot-address-choice-menu";
        menu.style.cssText="position:absolute;z-index:80;min-width:320px;max-width:min(460px,calc(100vw - 32px));background:#fff;border:1px solid #dfe5ed;border-radius:10px;box-shadow:0 18px 42px rgba(17,20,41,.16);padding:6px;";
        const rect=btn.getBoundingClientRect();
        menu.style.left=Math.max(12,Math.min(rect.left,window.innerWidth-480))+"px";
        menu.style.top=(rect.bottom+window.scrollY+6)+"px";
        addresses.forEach(function(address){
          const choice=document.createElement("button");
          choice.type="button";
          choice.className="uk-button uk-button-text";
          choice.style.cssText="display:block;width:100%;text-align:left;padding:9px 10px;border-radius:8px;color:#111429;text-transform:none;line-height:1.3;";
          const strong=document.createElement("strong");
          strong.style.display="block";
          strong.textContent=addressTitle(address);
          const small=document.createElement("span");
          small.style.cssText="display:block;color:#667085;font-size:.82rem;margin-top:2px;";
          small.textContent=addressSubline(address);
          choice.appendChild(strong);
          choice.appendChild(small);
          if(address.address_quality_warning){
            const warn=document.createElement("span");
            warn.style.cssText="display:block;color:#9a5a00;font-size:.82rem;font-weight:800;margin-top:3px;";
            warn.textContent=address.address_quality_warning;
            choice.appendChild(warn);
          }
          choice.addEventListener("click",function(){
            if(address.address_quality_warning){notifySpot(address.address_quality_warning,"warning");}
            if(fillStopFromAddress(editor,address)){notifySpot("Adresse aus Kundenstammdaten geladen.","success");}
            closeAddressMenus();
          });
          menu.appendChild(choice);
        });
        document.body.appendChild(menu);
      }
      function loadCustomerAddress(btn){
        const cid=selectedCustomerId();
        if(!cid){notifySpot("Bitte zuerst einen Kunden auswählen.","warning");return;}
        const editor=btn.closest(".w-spot-stop-editor");
        const old=btn.innerHTML;
        btn.disabled=true; btn.innerHTML='<span uk-spinner="ratio: .6"></span> Laden';
        fetch("/system/offers/price-requests/customer-master-address?"+new URLSearchParams({customer_id:cid}),{credentials:"same-origin",headers:{Accept:"application/json"}})
          .then(function(r){return r.json().catch(function(){return {ok:false,message:"Antwort konnte nicht gelesen werden."};});})
          .then(function(data){
            if(!data.ok){throw new Error(data.message||"Kundenadresse konnte nicht geladen werden.");}
            const addresses=Array.isArray(data.addresses)?data.addresses:[data.address].filter(Boolean);
            if(addresses.length>1){showAddressChoices(btn,editor,addresses);}
            else if(fillStopFromAddress(editor,addresses[0]||{})){notifySpot("Adresse aus Kundenstammdaten geladen.","success");}
          })
          .catch(function(err){notifySpot(err.message||"Kundenadresse konnte nicht geladen werden.","danger");})
          .finally(function(){btn.disabled=false; btn.innerHTML=old;});
      }
      if(sel){sel.addEventListener("change",syncType); syncType();}
      document.addEventListener("input",function(ev){
        if(ev.target&&ev.target.classList&&ev.target.classList.contains("js-spot-position-price")){updateCalculatedPrice(); return;}
        if(ev.target&&ev.target.name&&ev.target.name.indexOf("[quantity]")!==-1){updateCalculatedPrice();}
      });
      document.addEventListener("change",function(ev){
        if(ev.target&&ev.target.classList&&ev.target.classList.contains("js-ftl-loading-type")){syncFtlLoadingOther(ev.target.closest(".js-spot-ftl-relation"));}
      });
      document.addEventListener("click",function(ev){
        if(!ev.target.closest(".js-spot-address-choice-menu")&&!ev.target.closest(".js-spot-load-customer-address")){closeAddressMenus();}
        const loadCustomer=ev.target.closest(".js-spot-load-customer-address");
        if(loadCustomer){loadCustomerAddress(loadCustomer); return;}
        const addStop=ev.target.closest(".js-spot-stop-add");
        if(addStop){
          const editor=addStop.closest(".w-spot-stop-editor"); const body=editor&&editor.querySelector(".js-spot-stops"); const tpl=editor&&editor.querySelector(".js-spot-stop-template");
          if(body&&tpl){body.insertAdjacentHTML("beforeend",tpl.innerHTML.replace(/__STOP_INDEX__/g,String(body.querySelectorAll(".js-spot-stop").length))); const rel=editor.closest(".js-spot-ltl-relation,.js-spot-ftl-relation"); renumberStops(rel); if(window.UIkit&&window.UIkit.update){window.UIkit.update(body);}}
          return;
        }
        const removeStop=ev.target.closest(".js-spot-stop-remove");
        if(removeStop){
          const editor=removeStop.closest(".w-spot-stop-editor"); const body=editor&&editor.querySelector(".js-spot-stops"); const row=removeStop.closest(".js-spot-stop"); const rows=body?[...body.querySelectorAll(".js-spot-stop")]:[];
          if(rows.length>1&&row){row.remove();}else if(row){row.querySelectorAll("input").forEach(i=>i.value=""); row.querySelectorAll("select").forEach(s=>s.value="AT");}
          renumberStops(editor&&editor.closest(".js-spot-ltl-relation,.js-spot-ftl-relation")); return;
        }
        const addRel=ev.target.closest(".js-spot-ltl-add-relation");
        if(addRel){
          const root=addRel.closest(".js-spot-request-ltl"); const body=root&&root.querySelector(".js-spot-ltl-relations"); const tpl=root&&root.querySelector(".js-spot-ltl-relation-template");
          if(body&&tpl){body.insertAdjacentHTML("beforeend",tpl.innerHTML.replace(/__LTL_INDEX__/g,String(body.querySelectorAll(".js-spot-ltl-relation").length)).replace(/__POS_INDEX__/g,"0")); renumberLtl(); updateCalculatedPrice(); if(window.UIkit&&window.UIkit.update){window.UIkit.update(body);}}
          return;
        }
        const remRel=ev.target.closest(".js-spot-ltl-remove-relation");
        if(remRel){const rel=remRel.closest(".js-spot-ltl-relation"); if(rel){rel.remove(); renumberLtl(); updateCalculatedPrice();} return;}
        const add=ev.target.closest(".js-spot-ltl-add-position");
        if(add){
          const rel=add.closest(".js-spot-ltl-relation"); const body=rel&&rel.querySelector(".js-spot-ltl-positions"); const tpl=rel&&rel.querySelector(".js-spot-ltl-position-template");
          if(body&&tpl){body.insertAdjacentHTML("beforeend",tpl.innerHTML.replace(/__POS_INDEX__/g,String(body.querySelectorAll(".js-spot-ltl-position").length))); renumberPositions(rel); updateCalculatedPrice(); if(window.UIkit&&window.UIkit.update){window.UIkit.update(body);}}
          return;
        }
        const rem=ev.target.closest(".js-spot-ltl-remove-position");
        if(rem){
          const rel=rem.closest(".js-spot-ltl-relation"); const body=rem.closest(".js-spot-ltl-positions"); const rows=body?[...body.querySelectorAll(".js-spot-ltl-position")]:[]; const row=rem.closest(".js-spot-ltl-position");
          if(rows.length>1&&row){row.remove(); renumberPositions(rel);} else if(row){clearLtlPosition(row);} updateCalculatedPrice(); return;
        }
        const addFtl=ev.target.closest(".js-spot-ftl-add-relation");
        if(addFtl){
          const root=addFtl.closest(".js-spot-request-ftl"); const body=root&&root.querySelector(".js-spot-ftl-relations"); const tpl=root&&root.querySelector(".js-spot-ftl-relation-template");
          if(body&&tpl){body.insertAdjacentHTML("beforeend",tpl.innerHTML.replace(/__FTL_INDEX__/g,String(body.querySelectorAll(".js-spot-ftl-relation").length))); renumberFtl(); syncFtlLoadingOther(body); updateCalculatedPrice(); if(window.UIkit&&window.UIkit.update){window.UIkit.update(body);}}
          return;
        }
        const remFtl=ev.target.closest(".js-spot-ftl-remove-relation");
        if(remFtl){const rel=remFtl.closest(".js-spot-ftl-relation"); if(rel){rel.remove(); renumberFtl(); updateCalculatedPrice();} return;}
        setTimeout(updateCalculatedPrice,0);
      });
      syncFtlLoadingOther(document);
      updateCalculatedPrice();
    })();</script>
    <script src="/assets/admin/price-request-address-hours.js?v=2" defer></script>
    HTML;
    }

    public static function summaryHtml(array $payload): string {
        $type = strtolower((string)($payload['type'] ?? 'ltl'));
        $relations = (array)($payload['relations'] ?? []);
        if (!$relations) {
            if ($type === 'ftl') {
                $relations = [[
                    'sender_stops' => (array)($payload['sender_stops'] ?? []),
                    'recipient_stops' => (array)($payload['recipient_stops'] ?? []),
                    'sender_countries' => (array)($payload['sender_countries'] ?? []),
                    'sender_country' => (string)($payload['sender_country'] ?? ''),
                    'sender_zip' => (string)($payload['sender_zip'] ?? ''),
                    'recipient_countries' => (array)($payload['recipient_countries'] ?? []),
                    'recipient_country' => (string)($payload['recipient_country'] ?? ''),
                    'recipient_zip' => (string)($payload['recipient_zip'] ?? ''),
                    'trailer' => (string)($payload['trailer'] ?? 'Standard-Planentrailer'),
                    'loading_type' => (string)($payload['loading_type'] ?? 'side'),
                    'loading_type_other' => (string)($payload['loading_type_other'] ?? ''),
                    'adr' => (string)($payload['adr'] ?? '0'),
                    'b2c' => (string)($payload['b2c'] ?? '0'),
                    'aviso' => (string)($payload['aviso'] ?? '0'),
                    'pallet_exchange' => (string)($payload['pallet_exchange'] ?? '0'),
                ]];
            } else {
                $positions = (array)($payload['positions'] ?? []);
                if (!$positions && (trim((string)($payload['loading_unit'] ?? '')) !== '' || trim((string)($payload['weight_kg'] ?? '')) !== '')) {
                    $positions = [[
                        'quantity' => '1',
                        'loading_unit_label' => (string)($payload['loading_unit'] ?? ''),
                        'loading_unit_code' => (string)($payload['loading_unit_code'] ?? ''),
                        'dimensions' => (string)($payload['dimensions'] ?? ''),
                        'height_cm' => (string)($payload['height_cm'] ?? ''),
                        'weight_kg' => (string)($payload['weight_kg'] ?? ''),
                    ]];
                }
                $relations = [[
                    'sender_stops' => (array)($payload['sender_stops'] ?? []),
                    'recipient_stops' => (array)($payload['recipient_stops'] ?? []),
                    'sender_countries' => (array)($payload['sender_countries'] ?? []),
                    'sender_country' => (string)($payload['sender_country'] ?? ''),
                    'sender_zip' => (string)($payload['sender_zip'] ?? ''),
                    'recipient_countries' => (array)($payload['recipient_countries'] ?? []),
                    'recipient_country' => (string)($payload['recipient_country'] ?? ''),
                    'recipient_zip' => (string)($payload['recipient_zip'] ?? ''),
                    'positions' => $positions,
                    'adr' => (string)($payload['adr'] ?? '0'),
                    'b2c' => (string)($payload['b2c'] ?? '0'),
                    'aviso' => (string)($payload['aviso'] ?? '0'),
                    'tail_lift' => (string)($payload['tail_lift'] ?? '0'),
                ]];
            }
        }
        $from = trim((string)($payload['loading_date_from'] ?? ''));
        $to = trim((string)($payload['loading_date_to'] ?? ''));
        $date = $from !== '' ? date('d.m.Y', strtotime($from)) : '';
        if ($to !== '' && $to !== $from) { $date .= ($date!==''?' bis ':'').date('d.m.Y', strtotime($to)); }
        $rows = [
            'Art' => \App\Services\SpotPriceRequestService::typeLabel($type),
            'Gewünschte Preisart' => SpotPriceResponseService::requestedLabel($payload),
            'Relationen / Bereiche' => (string)count($relations),
            'Route' => \App\Services\SpotPriceRequestService::routeLabel($payload),
            'Ladedatum' => $date,
            'Laufzeit' => (string)($payload['transit_time'] ?? ''),
        ];
        if (trim((string)($payload['note'] ?? '')) !== '') { $rows['Notiz'] = (string)$payload['note']; }
        $html = '<table class="uk-table uk-table-small uk-table-divider w-spot-request-summary"><tbody>';
        foreach ($rows as $k=>$v) { $html .= '<tr><th style="width:190px">'.e((string)$k).'</th><td>'.($v!==''?nl2br(e((string)$v)):'—').'</td></tr>'; }
        $html .= '<tr><th>'.($type === 'ftl' ? 'FTL-Relationen' : \App\Services\SpotPriceRequestService::typeLabel($type).'-Relationen').'</th><td><div class="uk-overflow-auto"><table class="uk-table uk-table-small uk-table-divider uk-table-middle"><thead>';
        if ($type === 'ftl') {
            $html .= '<tr><th>Route</th><th>Trailer</th><th>Beladung</th><th>Positionspreis</th><th>Optionen</th></tr></thead><tbody>';
            foreach ($relations as $rel) {
                if (!is_array($rel)) { continue; }
                $opts = [];
                foreach (['adr'=>'ADR','b2c'=>'B2C','aviso'=>'Aviso','pallet_exchange'=>'Lademitteltausch'] as $key=>$label) { if (\App\Views\TextDisplay::yesNo($rel[$key] ?? '0') === 'Ja') { $opts[] = $label; } }
                $loadingType = \App\Services\FreightLoadingTypeService::label((string)($rel['loading_type'] ?? 'side'), (string)($rel['loading_type_other'] ?? ''));
                $relPrice = trim((string)($rel['price'] ?? ''));
                $html .= '<tr><td>'.e(\App\Services\SpotPriceRequestService::relationRouteLabel($rel)).'</td><td>'.e((string)($rel['trailer'] ?? 'Standard-Planentrailer')).'</td><td>'.e($loadingType).'</td><td>'.($relPrice !== '' ? e($relPrice) : '—').'</td><td>'.($opts ? e(implode(', ', $opts)) : '—').'</td></tr>';
            }
        } else {
            $html .= '<tr><th>Route</th><th>Optionen</th><th>Positionen</th></tr></thead><tbody>';
            foreach ($relations as $rel) {
                if (!is_array($rel)) { continue; }
                $opts = [];
                foreach (['adr'=>'ADR','b2c'=>'B2C','aviso'=>'Aviso','tail_lift'=>'Ladebordwand'] as $key=>$label) { if (\App\Views\TextDisplay::yesNo($rel[$key] ?? '0') === 'Ja') { $opts[] = $label; } }
                $positions = (array)($rel['positions'] ?? []);
                $posHtml = '—';
                if ($positions) {
                    $posHtml = '<table class="uk-table uk-table-small uk-table-divider"><thead><tr><th>Anzahl</th><th>Lademittel</th><th>Abmessungen</th><th>Höhe</th><th>Gewicht</th><th>Positionspreis</th></tr></thead><tbody>';
                    foreach ($positions as $pos) {
                        if (!is_array($pos)) { continue; }
                        $height = trim((string)($pos['height_cm'] ?? ''));
                        $weight = trim((string)($pos['weight_kg'] ?? ''));
                        $posPrice = trim((string)($pos['price'] ?? ''));
                        $posHtml .= '<tr><td>'.e((string)($pos['quantity'] ?? '1')).'</td><td>'.e((string)($pos['loading_unit_label'] ?? $pos['loading_unit_code'] ?? '')).'</td><td>'.e((string)($pos['dimensions'] ?? '')).'</td><td>'.($height !== '' ? e($height).' cm' : '—').'</td><td>'.($weight !== '' ? e($weight).' kg' : '—').'</td><td>'.($posPrice !== '' ? e($posPrice) : '—').'</td></tr>';
                    }
                    $posHtml .= '</tbody></table>';
                }
                $html .= '<tr><td>'.e(\App\Services\SpotPriceRequestService::relationRouteLabel($rel)).'</td><td>'.($opts ? e(implode(', ', $opts)) : '—').'</td><td>'.$posHtml.'</td></tr>';
            }
        }
        $html .= '</tbody></table></div></td></tr>';
        $loadSecuringHtml = \App\Services\LoadSecuringService::snapshotHtml((array)($payload['load_securing'] ?? []));
        if ($loadSecuringHtml !== '') {
            $html .= '<tr><th>Ladungssicherung</th><td>'.$loadSecuringHtml.'</td></tr>';
        }
        return $html.'</tbody></table>';
    }

    public static function emailButton(string $href, string $label, string $bg, string $color = '#111429', string $border = ''): string {
        $borderCss = $border !== '' ? 'border:1px solid '.$border.';' : 'border:1px solid '.$bg.';';
        return '<a href="'.e($href).'" style="display:inline-block;margin:0 8px 8px 0;background:'.e($bg).';color:'.e($color).';text-decoration:none;font-weight:800;padding:12px 16px;border-radius:10px;'.$borderCss.'">'.e($label).'</a>';
    }

    public static function emailSummaryHtml(array $payload): string {
        $type = \App\Services\SpotPriceRequestService::typeNormalize((string)($payload['type'] ?? 'ltl'));
        $relations = \App\Services\SpotPriceRequestService::formRelations($payload, $type === 'ftl' ? 'ftl' : $type);
        $from = trim((string)($payload['loading_date_from'] ?? ''));
        $to = trim((string)($payload['loading_date_to'] ?? ''));
        $date = $from !== '' ? date('d.m.Y', strtotime($from)) : '';
        if ($to !== '' && $to !== $from) { $date .= ($date !== '' ? ' bis ' : '').date('d.m.Y', strtotime($to)); }
        $facts = [
            'Art' => \App\Services\SpotPriceRequestService::typeLabel($type),
            'Route' => \App\Services\SpotPriceRequestService::routeLabel($payload),
            'Ladedatum' => $date !== '' ? $date : '—',
            'Regellaufzeit' => trim((string)($payload['transit_time'] ?? '')) !== '' ? trim((string)$payload['transit_time']) : '—',
            'Umfang' => count($relations).' Relation'.(count($relations) === 1 ? '' : 'en'),
        ];
        $html = '<table role="presentation" cellspacing="0" cellpadding="0" style="width:100%;border-collapse:separate;border-spacing:0 8px;margin:16px 0 10px">';
        foreach ($facts as $label => $value) {
            $html .= '<tr><td style="width:150px;padding:9px 11px;background:#f5f7f9;border-radius:8px 0 0 8px;color:#667085;font-size:13px;font-weight:700">'.e($label).'</td><td style="padding:9px 11px;background:#f5f7f9;border-radius:0 8px 8px 0;color:#111429;font-size:14px;font-weight:700">'.nl2br(e((string)$value)).'</td></tr>';
        }
        $html .= '</table>';
        $html .= '<div style="margin-top:14px;border:1px solid #e4e8ef;border-radius:14px;overflow:hidden">';
        $html .= '<div style="background:#111429;color:#fff;padding:10px 13px;font-weight:800">Transportdaten</div>';
        if (!$relations) {
            $html .= '<div style="padding:12px 13px;color:#667085">Keine Relation erfasst.</div>';
        } else {
            foreach ($relations as $idx => $rel) {
                if (!is_array($rel)) { continue; }
                $route = \App\Services\SpotPriceRequestService::relationRouteLabel($rel);
                $html .= '<div style="padding:12px 13px;border-top:1px solid #edf0f4">';
                $html .= '<div style="font-weight:800;color:#111429;margin-bottom:6px">'.e(($idx+1).'. '.$route).'</div>';
                $senderFull = \App\Services\SpotPriceRequestService::stopsFullLabel(\App\Services\SpotPriceRequestService::relationStops($rel, 'sender'));
                $recipientFull = \App\Services\SpotPriceRequestService::stopsFullLabel(\App\Services\SpotPriceRequestService::relationStops($rel, 'recipient'));
                if ($senderFull !== '' || $recipientFull !== '') {
                    $html .= '<table role="presentation" cellspacing="0" cellpadding="0" style="width:100%;border-collapse:collapse;margin:5px 0 9px;font-size:12px;background:#f7f9fb"><tr>';
                    $html .= '<td style="width:50%;vertical-align:top;padding:7px 8px;border-right:1px solid #e4e8ef"><span style="color:#667085;font-weight:700">Absender / Abholstellen</span><br>'.($senderFull !== '' ? nl2br(e($senderFull)) : '—').'</td>';
                    $html .= '<td style="width:50%;vertical-align:top;padding:7px 8px"><span style="color:#667085;font-weight:700">Empfänger / Zustellstellen</span><br>'.($recipientFull !== '' ? nl2br(e($recipientFull)) : '—').'</td></tr></table>';
                }
                if ($type === 'ftl') {
                    $loadingType = \App\Services\FreightLoadingTypeService::label((string)($rel['loading_type'] ?? 'side'), (string)($rel['loading_type_other'] ?? ''));
                    $opts = [];
                    foreach (['adr'=>'ADR','b2c'=>'B2C','aviso'=>'Aviso','pallet_exchange'=>'Lademitteltausch'] as $key=>$label) { if (\App\Views\TextDisplay::yesNo($rel[$key] ?? '0') === 'Ja') { $opts[] = $label; } }
                    $html .= '<div style="color:#344054;font-size:14px">Trailer: <strong>'.e((string)($rel['trailer'] ?? 'Standard-Planentrailer')).'</strong> · Beladung: <strong>'.e($loadingType).'</strong>'.($opts ? ' · Optionen: <strong>'.e(implode(', ', $opts)).'</strong>' : '').'</div>';
                } else {
                    $opts = [];
                    foreach (['adr'=>'ADR','b2c'=>'B2C','aviso'=>'Aviso','tail_lift'=>'Ladebordwand'] as $key=>$label) { if (\App\Views\TextDisplay::yesNo($rel[$key] ?? '0') === 'Ja') { $opts[] = $label; } }
                    if ($opts) { $html .= '<div style="color:#344054;font-size:14px;margin-bottom:8px">Optionen: <strong>'.e(implode(', ', $opts)).'</strong></div>'; }
                    $positions = (array)($rel['positions'] ?? []);
                    if ($positions) {
                        $html .= '<table role="presentation" cellspacing="0" cellpadding="0" style="width:100%;border-collapse:collapse;font-size:13px"><thead><tr><th align="left" style="padding:7px;border-bottom:1px solid #e4e8ef;color:#667085">Anzahl</th><th align="left" style="padding:7px;border-bottom:1px solid #e4e8ef;color:#667085">Lademittel</th><th align="left" style="padding:7px;border-bottom:1px solid #e4e8ef;color:#667085">Gewicht / Höhe</th><th align="left" style="padding:7px;border-bottom:1px solid #e4e8ef;color:#667085">Beschreibung</th></tr></thead><tbody>';
                        foreach ($positions as $pos) {
                            if (!is_array($pos)) { continue; }
                            $unit = trim((string)($pos['loading_unit_label'] ?? $pos['loading_unit_code'] ?? ''));
                            $dim = trim((string)($pos['dimensions'] ?? ''));
                            $height = trim((string)($pos['height_cm'] ?? ''));
                            $weight = trim((string)($pos['weight_kg'] ?? ''));
                            $desc = trim((string)($pos['description'] ?? ''));
                            $meta = [];
                            if ($weight !== '') { $meta[] = $weight.' kg'; }
                            if ($height !== '') { $meta[] = 'Höhe '.$height.' cm'; }
                            $html .= '<tr><td style="padding:7px;border-bottom:1px solid #f0f2f5">'.e((string)($pos['quantity'] ?? '1')).'</td><td style="padding:7px;border-bottom:1px solid #f0f2f5"><strong>'.e($unit !== '' ? $unit : '—').'</strong>'.($dim !== '' ? '<br><span style="color:#667085">'.e($dim).'</span>' : '').'</td><td style="padding:7px;border-bottom:1px solid #f0f2f5">'.e($meta ? implode(' · ', $meta) : '—').'</td><td style="padding:7px;border-bottom:1px solid #f0f2f5">'.e($desc !== '' ? $desc : '—').'</td></tr>';
                        }
                        $html .= '</tbody></table>';
                    }
                }
                $html .= '</div>';
            }
        }
        $html .= '</div>';
        $note = trim((string)($payload['note'] ?? ''));
        if ($note !== '') {
            $html .= '<div style="margin-top:14px;padding:12px 13px;background:#fff8e6;border:1px solid #f2dfaa;border-radius:12px;color:#4d3b00"><strong>Zusätzliche Information</strong><br>'.nl2br(e($note)).'</div>';
        }
        $html .= \App\Services\LoadSecuringService::snapshotHtml((array)($payload['load_securing'] ?? []), true);
        return $html;
    }

    public static function detailMetaHtml(array $request): string {
        $payload = is_array($request['payload'] ?? null) ? $request['payload'] : [];
        $counts = \App\Services\SpotPriceRequestService::counts($payload);
        $dateLabel = \App\Services\SpotPriceRequestService::dateLabel($payload);
        $createdAt = trim((string)($request['created_at'] ?? ''));
        $updatedAt = trim((string)($request['updated_at'] ?? ''));
        $items = [
            ['Gewünschte Preisart', SpotPriceResponseService::requestedLabel($payload)],
            ['Ladedatum', $dateLabel !== '' ? $dateLabel : '—'],
            ['Laufzeit', trim((string)($payload['transit_time'] ?? '')) !== '' ? (string)$payload['transit_time'] : '—'],
            ['Umfang', (int)$counts['relations'].' Relation'.((int)$counts['relations'] === 1 ? '' : 'en').' · '.(int)$counts['positions'].' Position'.((int)$counts['positions'] === 1 ? '' : 'en')],
            ['Aktualisiert', $updatedAt !== '' ? date('d.m.Y H:i', strtotime($updatedAt)) : ($createdAt !== '' ? date('d.m.Y H:i', strtotime($createdAt)) : '—')],
        ];
        $html = '<div class="w-pr-detail-meta">';
        foreach ($items as [$label, $value]) {
            $html .= '<div><span>'.e($label).'</span><strong>'.e((string)$value).'</strong></div>';
        }
        return $html.'</div>';
    }

    public static function detailTransportHtml(array $payload): string {
        $type = \App\Services\SpotPriceRequestService::typeNormalize((string)($payload['type'] ?? 'ltl'));
        $relations = \App\Services\SpotPriceRequestService::formRelations($payload, $type);
        $html = '<div class="w-pr-panel"><div class="w-pr-panel-head"><div><h3>Transportdaten</h3><p>'.($type === 'ftl' ? 'FTL-Relationen mit Anzahl, Trailerdaten und Einzelpreis.' : \App\Services\SpotPriceRequestService::typeLabel($type).'-Relationen mit Positionen, Anzahl und Einzelpreis je Position.').'</p></div><span class="w-pr-type-badge">'.e(\App\Services\SpotPriceRequestService::typeLabel($type)).'</span></div><div class="w-pr-relation-list">';
        foreach ($relations as $relIndex => $rel) {
            if (!is_array($rel)) { continue; }
            $senderStops = \App\Services\SpotPriceRequestService::relationStops($rel, 'sender');
            $recipientStops = \App\Services\SpotPriceRequestService::relationStops($rel, 'recipient');
            $firstSender = \App\Services\SpotPriceRequestService::relationFirstStop($senderStops);
            $firstRecipient = \App\Services\SpotPriceRequestService::relationFirstStop($recipientStops);
            $route = \App\Services\SpotPriceRequestService::relationRouteLabel($rel);
            $options = \App\Services\SpotPriceRequestService::optionLabels($rel, $type);
            $html .= '<section class="w-pr-relation"><header><div><span>Relation '.((int)$relIndex + 1).'</span><strong>'.e($route !== '' ? $route : 'Relation nicht angegeben').'</strong></div>';
            $html .= '<div class="w-pr-option-list">';
            if ($options) { foreach ($options as $option) { $html .= '<em>'.e($option).'</em>'; } }
            else { $html .= '<em class="is-muted">keine Optionen</em>'; }
            $html .= '</div></header>';
            if ($senderStops || $recipientStops) {
                $html .= (new \App\Views\ViewRenderer())->render('offers/price-request-stops', compact('senderStops', 'recipientStops'));
            }
            if ($type === 'ftl') {
                $loadingType = \App\Services\FreightLoadingTypeService::label((string)($rel['loading_type'] ?? 'side'), (string)($rel['loading_type_other'] ?? ''));
                $price = trim((string)($rel['price'] ?? ''));
                $html .= '<div class="w-pr-facts"><div><span>Trailer</span><strong>'.e(trim((string)($rel['trailer'] ?? '')) !== '' ? (string)$rel['trailer'] : 'Standard-Planentrailer').'</strong></div><div><span>Beladung</span><strong>'.e($loadingType).'</strong></div><div><span>Positionspreis</span><strong>'.e($price !== '' ? $price : 'offen').'</strong></div></div>';
            } else {
                $positions = (array)($rel['positions'] ?? []);
                if (!$positions) { $positions = [['quantity'=>'1','loading_unit_label'=>'LTL/Stückgut / Colli','dimensions'=>'','height_cm'=>'','weight_kg'=>'','price'=>'']]; }
                $html .= '<div class="uk-overflow-auto"><table class="uk-table uk-table-small uk-table-middle w-pr-position-table"><thead><tr><th>Anzahl</th><th>Lademittel</th><th>Höhe</th><th>Gewicht</th><th class="uk-text-right">Positionspreis</th></tr></thead><tbody>';
                foreach ($positions as $pos) {
                    if (!is_array($pos)) { continue; }
                    $unit = trim((string)($pos['loading_unit_label'] ?? '')) ?: (trim((string)($pos['loading_unit_code'] ?? '')) ?: 'LTL/Stückgut / Colli');
                    $dim = trim((string)($pos['dimensions'] ?? ''));
                    $height = trim((string)($pos['height_cm'] ?? ''));
                    $weight = trim((string)($pos['weight_kg'] ?? ''));
                    $price = trim((string)($pos['price'] ?? ''));
                    $html .= '<tr><td>'.e(trim((string)($pos['quantity'] ?? '1')) ?: '1').'</td><td><strong>'.e($unit).'</strong>'.($dim !== '' ? '<small>'.e($dim).'</small>' : '').'</td><td>'.($height !== '' ? e($height).' cm' : '—').'</td><td>'.($weight !== '' ? e($weight).' kg' : '—').'</td><td class="uk-text-right"><strong>'.e($price !== '' ? $price : 'offen').'</strong></td></tr>';
                }
                $html .= '</tbody></table></div>';
            }
            $html .= '</section>';
        }
        $note = trim((string)($payload['note'] ?? ''));
        if ($note !== '') { $html .= '<div class="w-pr-note"><span>Zusatzinformation für die Disposition</span><p>'.nl2br(e($note)).'</p></div>'; }
        return $html.'</div></div>';
    }

    public static function dispatchersPanelHtml(array $request): string {
        $html = '<div class="w-pr-panel"><div class="w-pr-panel-head"><div><h3>Antworten</h3><p>Empfängerstatus: offen, Preis abgegeben oder abgelehnt.</p></div></div><div class="w-pr-dispatcher-list">';
        $dispatchers = (array)($request['dispatchers'] ?? []);
        if (!$dispatchers) { $html .= '<div class="w-pr-empty">Keine Empfänger zugeordnet.</div>'; }
        foreach ($dispatchers as $d) {
            $mailStatus = (string)($d['mail_status'] ?? '');
            $responseStatus = (string)($d['response_status'] ?? 'pending');
            $price = trim((string)($d['response_price'] ?? ''));
            $note = trim((string)($d['response_note'] ?? ''));
            $respondedAt = trim((string)($d['responded_at'] ?? ''));
            $meta = [];
            $responsePayload = json_decode((string)($d['response_data_json'] ?? ''), true);
            $responseMode = is_array($responsePayload) ? (string)($responsePayload['response_price_mode'] ?? '') : '';
            $positionPrices = $responseMode === 'positions'
                ? (new \App\Views\ViewRenderer())->render('offers/price-response-positions', compact('responsePayload')) : '';
            if ($price !== '') { $meta[] = ($responseMode === 'total' ? 'Gesamtpreis: ' : ($responseMode === 'positions' ? 'Summe der Positionspreise: ' : 'Preis: ')).$price; }
            if ($respondedAt !== '') { $meta[] = 'am '.date('d.m.Y H:i', strtotime($respondedAt)); }
            if (!$meta && $mailStatus !== '') { $meta[] = 'Mail: '.$mailStatus; }
            $html .= '<div class="w-pr-dispatcher"><div><strong>'.e((string)($d['name'] ?? '—')).'</strong><span>'.e((string)($d['email'] ?? '')).'</span>'.($meta ? '<span>'.e(implode(' · ', $meta)).'</span>' : '').$positionPrices.($note !== '' ? '<span>'.e($note).'</span>' : '').'</div><em class="'.($responseStatus === 'answered' ? 'is-sent' : ($responseStatus === 'rejected' ? 'is-error' : '')).'">'.e(\App\Services\SpotPriceRequestService::responseStatusLabel($responseStatus)).'</em></div>';
        }
        return $html.'</div></div>';
    }

    public static function responsePanelHtml(array $request, bool $lockedByOther = false, ?array $post = null, string $error = ''): string {
        $id = (int)($request['id'] ?? 0);
        $uid = (int)(current_user_id() ?: 0);
        $own = [];
        foreach ((array)($request['dispatchers'] ?? []) as $d) {
            if ((int)($d['user_id'] ?? 0) === $uid) { $own = $d; break; }
        }
        $form = SpotPriceResponseService::formData($request, $own, $post);
        return (new \App\Views\ViewRenderer())->render('offers/price-response', compact('request', 'form', 'error'));
    }

    public static function takeoverCardHtml(array $request): string {
        $payload = json_decode((string)($request['data_json'] ?? ''), true);
        if (!is_array($payload)) { $payload = []; }
        $id = (int)($request['id'] ?? 0);
        $price = \App\Services\SpotPriceRequestService::priceSummary($request);
        $note = trim((string)($request['dispatcher_note'] ?? ''));
        $customer = trim((string)($request['customer_name'] ?? ''));
        $offerNumber = trim((string)($request['offer_number'] ?? ''));
        $offerTitle = trim((string)($request['offer_title'] ?? ''));
        $respondedAt = trim((string)($request['responded_at'] ?? ''));
        $createdAt = trim((string)($request['created_at'] ?? ''));
        $status = (string)($request['status_code'] ?? 'submitted');
        $ready = \App\Services\SpotPriceRequestService::takeoverReady($request);
        $rowCount = \App\Services\SpotPriceRequestService::takeoverRowCount($request);
        $route = trim(\App\Services\SpotPriceRequestService::routeLabel($payload));
        $date = '';
        $from = trim((string)($payload['loading_date_from'] ?? ''));
        $to = trim((string)($payload['loading_date_to'] ?? ''));
        if ($from !== '') { $date = date('d.m.Y', strtotime($from)); }
        if ($to !== '' && $to !== $from) { $date .= ($date !== '' ? ' bis ' : '').date('d.m.Y', strtotime($to)); }
        $typeLabel = \App\Services\SpotPriceRequestService::typeLabel((string)($request['request_type'] ?? 'ltl'));
        $customerLabel = $customer !== '' ? $customer : 'ohne Kunde';
        $offerLabel = $offerNumber !== '' ? $offerNumber . ($offerTitle !== '' ? ' · '.$offerTitle : '') : 'noch keinem Angebot zugeordnet';
        $statusLabel = \App\Services\SpotPriceRequestService::statusLabel($status);
        $stateClass = $ready ? 'is-ready' : 'is-pending';
        $html = '<label class="w-spot-takeover-card '.$stateClass.'">';
        $html .= '<span class="w-spot-takeover-radio"><input class="uk-radio" type="radio" name="spot_request_id" value="'.$id.'"'.($ready ? ' required' : ' disabled').'></span>';
        $html .= '<span class="w-spot-takeover-body">';
        $html .= '<span class="w-spot-takeover-head"><span><span class="w-spot-takeover-title">#'.$id.' · '.e($typeLabel).'</span><span class="w-spot-takeover-route">'.e($route !== '' ? $route : 'Relation nicht angegeben').'</span></span>';
        $html .= '<span class="w-spot-takeover-state"><span class="w-spot-takeover-status '.($ready ? 'w-spot-status-ready' : 'w-spot-status-pending').'">'.e($ready ? 'Übernehmbar' : $statusLabel).'</span><strong>'.e($price !== '' ? $price : 'kein Dispo-Preis').'</strong></span></span>';
        $html .= '<span class="w-spot-takeover-meta"><span><strong>Kunde</strong>'.e($customerLabel).'</span><span><strong>Angebot</strong>'.e($offerLabel).'</span><span><strong>Ladedatum</strong>'.e($date !== '' ? $date : '—').'</span><span><strong>Zeilen</strong>'.e($rowCount.' Preiszeile'.($rowCount === 1 ? '' : 'n')).'</span>';
        if ($respondedAt !== '') { $html .= '<span><strong>Antwort</strong>'.e(date('d.m.Y H:i', strtotime($respondedAt))).'</span>'; }
        elseif ($createdAt !== '') { $html .= '<span><strong>Erstellt</strong>'.e(date('d.m.Y H:i', strtotime($createdAt))).'</span>'; }
        $html .= '</span>';
        if ($note !== '') { $html .= '<span class="w-spot-takeover-note"><strong>Dispo-Kommentar</strong>'.nl2br(e($note)).'</span>'; }
        $html .= '</span></label>';
        return $html;
    }

    public static function searchCardHtml(array $request, int $offerId, int $blockInstanceId): string {
        $payload = json_decode((string)($request['data_json'] ?? ''), true);
        if (!is_array($payload)) { $payload = []; }
        $id = (int)($request['id'] ?? 0);
        $typeLabel = \App\Services\SpotPriceRequestService::typeLabel((string)($request['request_type'] ?? 'ltl'));
        $status = (string)($request['status_code'] ?? 'submitted');
        $statusLabel = \App\Services\SpotPriceRequestService::statusLabel($status);
        $route = trim(\App\Services\SpotPriceRequestService::routeLabel($payload));
        $price = \App\Services\SpotPriceRequestService::priceSummary($request);
        $customer = trim((string)($request['customer_name'] ?? ''));
        $offerNumber = trim((string)($request['offer_number'] ?? ''));
        $offerTitle = trim((string)($request['offer_title'] ?? ''));
        $createdAt = trim((string)($request['created_at'] ?? ''));
        $respondedAt = trim((string)($request['responded_at'] ?? ''));
        $ready = \App\Services\SpotPriceRequestService::takeoverReady($request);
        $rowCount = \App\Services\SpotPriceRequestService::takeoverRowCount($request);
        $from = trim((string)($payload['loading_date_from'] ?? ''));
        $to = trim((string)($payload['loading_date_to'] ?? ''));
        $date = '';
        if ($from !== '') { $date = date('d.m.Y', strtotime($from)); }
        if ($to !== '' && $to !== $from) { $date .= ($date !== '' ? ' bis ' : '').date('d.m.Y', strtotime($to)); }
        $offerLabel = $offerNumber !== '' ? $offerNumber . ($offerTitle !== '' ? ' · '.$offerTitle : '') : 'keinem Angebot zugeordnet';
        $searchBlob = trim(implode(' ', array_map('strval', [
            $id, $typeLabel, $statusLabel, $route, $price, $customer, $offerLabel, $date, $request['title'] ?? '',
            $request['dispatcher_note'] ?? '', $request['created_by_name'] ?? '', $request['responded_by_name'] ?? ''
        ])));
        $html = '<article class="w-spot-search-card '.($ready ? 'is-ready' : 'is-pending').'" data-search="'.e(mb_strtolower($searchBlob, 'UTF-8')).'">';
        $html .= '<div class="w-spot-search-main"><div class="w-spot-search-kicker"><span>'.e($typeLabel).'</span><span>#'.$id.'</span><span>'.e($statusLabel).'</span></div>';
        $html .= '<h3>'.e($route !== '' ? $route : (string)($request['title'] ?? 'Schnell-Preisanfrage')).'</h3>';
        $html .= '<div class="w-spot-search-meta"><span><strong>Kunde</strong>'.e($customer !== '' ? $customer : 'ohne Kunde').'</span><span><strong>Angebot</strong>'.e($offerLabel).'</span><span><strong>Ladedatum</strong>'.e($date !== '' ? $date : '—').'</span><span><strong>Preis</strong>'.e($price !== '' ? $price : '—').'</span><span><strong>Zeilen</strong>'.(int)$rowCount.'</span>';
        if ($respondedAt !== '') { $html .= '<span><strong>Antwort</strong>'.e(date('d.m.Y H:i', strtotime($respondedAt))).'</span>'; }
        elseif ($createdAt !== '') { $html .= '<span><strong>Erstellt</strong>'.e(date('d.m.Y H:i', strtotime($createdAt))).'</span>'; }
        $html .= '</div></div><div class="w-spot-search-actions">';
        $html .= '<a class="uk-button uk-button-default uk-button-small" target="_blank" rel="noopener" href="/system/offers/price-requests/show?id='.$id.'"><span uk-icon="search"></span> Details</a>';
        $answerSelection = (new \App\Views\ViewRenderer())->render('offers/price-response-selection', ['answers'=>SpotPriceOfferTransferService::answers($request)]);
        if ($ready) {
            $html .= '<form method="post" action="/system/offers/price-requests/apply-to-spot-block" class="w-spot-search-apply-form">'.csrf_field().'<input type="hidden" name="offer_id" value="'.$offerId.'"><input type="hidden" name="block_instance_id" value="'.$blockInstanceId.'"><input type="hidden" name="spot_request_id" value="'.$id.'"><input type="hidden" name="popup" value="1">'.$answerSelection.'<button class="uk-button w-primary uk-button-small" type="submit"><span uk-icon="pull"></span> Übernehmen</button></form>';
        } else {
            $html .= '<button class="uk-button uk-button-default uk-button-small" type="button" disabled>Nicht übernehmbar</button>';
        }
        $html .= '</div></article>';
        return $html;
    }

    public static function listCardHtml(array $r): string {
        $payload = json_decode((string)($r['data_json'] ?? ''), true);
        if (!is_array($payload)) { $payload = []; }
        $id = (int)($r['id'] ?? 0);
        $typeLabel = \App\Services\SpotPriceRequestService::typeLabel((string)($r['request_type'] ?? 'ltl'));
        $status = (string)($r['status_code'] ?? 'submitted');
        $statusLabel = \App\Services\SpotPriceRequestService::statusLabel($status);
        $route = trim(\App\Services\SpotPriceRequestService::routeLabel($payload));
        $title = trim((string)($r['title'] ?? 'Preisanfrage'));
        $customer = trim((string)($r['customer_name'] ?? ''));
        $offerNumber = trim((string)($r['offer_number'] ?? ''));
        $offerTitle = trim((string)($r['offer_title'] ?? ''));
        $dispatcherNames = trim((string)($r['dispatcher_names'] ?? ''));
        $createdAt = trim((string)($r['created_at'] ?? ''));
        $createdBy = trim((string)($r['created_by_name'] ?? ''));
        $lockedBy = (int)($r['locked_by'] ?? 0);
        $lockedAt = trim((string)($r['locked_at'] ?? ''));
        $lockedByName = trim((string)($r['locked_by_name'] ?? ''));
        $price = \App\Services\SpotPriceRequestService::priceSummary($r);
        $ready = \App\Services\SpotPriceRequestService::hasPrice($r);
        $stateClass = $ready ? 'is-ready' : ('is-'.$status);
        $offerLabel = $offerNumber !== '' ? $offerNumber . ($offerTitle !== '' ? ' · '.$offerTitle : '') : 'noch keinem Angebot zugeordnet';
        $html = '<article class="w-spot-request-card '.$stateClass.'">';
        $html .= '<div class="w-spot-request-main"><div class="w-spot-request-top">'.(new \App\Views\ViewRenderer())->render('offers/price-request-card-heading', compact('r', 'payload', 'id', 'title', 'typeLabel', 'route')).'<div class="w-spot-request-actions"><span class="w-spot-request-status">'.e($ready ? 'Preis vorhanden' : $statusLabel).'</span><a class="uk-button uk-button-default uk-button-small" href="/system/offers/price-requests/show?id='.$id.'"><span uk-icon="search"></span> Öffnen</a><a class="uk-button uk-button-default uk-button-small" href="/system/offers/price-requests/edit?id='.$id.'" title="Bearbeiten" aria-label="Bearbeiten"><span uk-icon="pencil" aria-hidden="true"></span></a>'.(current_user_is_superadmin()?'<form method="post" action="/system/offers/price-requests/delete" style="display:inline;margin-left:4px" onsubmit="return confirm(&quot;Preisanfrage endgültig löschen? Diese Aktion kann nicht rückgängig gemacht werden.&quot;);">'.csrf_field().'<input type="hidden" name="id" value="'.$id.'"><button class="uk-button uk-button-danger uk-button-small" type="submit" title="Preisanfrage löschen"><span uk-icon="trash"></span></button></form>':'').'</div></div>';
        $html .= (new \App\Views\ViewRenderer())->render('offers/price-request-conversation-badge', compact('r'));
        $html .= '<div class="w-spot-request-meta"><span><strong>Kunde</strong>'.e($customer !== '' ? $customer : 'ohne Kunde').'</span><span><strong>Angebot</strong>'.e($offerLabel).'</span><span><strong>Disponenten</strong>'.e($dispatcherNames !== '' ? $dispatcherNames : '—').'</span><span><strong>Erstellt</strong>'.e($createdAt !== '' ? date('d.m.Y H:i', strtotime($createdAt)) : '—').($createdBy !== '' ? '<em>'.e($createdBy).'</em>' : '').'</span>';
        if ($lockedBy > 0 && $lockedAt !== '') { $html .= '<span><strong>Sperre</strong>'.e($lockedByName !== '' ? $lockedByName : ('User #'.$lockedBy)).'<em>'.e(date('d.m.Y H:i', strtotime($lockedAt))).'</em></span>'; }
        else { $html .= '<span><strong>Sperre</strong>—</span>'; }
        $html .= '<span><strong>Preis</strong>'.e($price !== '' ? $price : '—').'</span></div></div></article>';
        return $html;
    }
}
