<?php declare(strict_types=1);
use App\Services\IntermodalRelationData as RelationData;

$base='spot_request_ftl_relations['.$index.']';
$isTemplate=$index==='__FTL_INDEX__';
$uid=$isTemplate ? '__UID__' : 'im'.bin2hex(random_bytes(4));
$view=RelationData::view($relation);
$neutral=!empty($neutral);
$loading=\App\Services\FreightLoadingTypeService::normalize((string)($relation['loading_type'] ?? 'side'));
$preserve=!empty($relation['preserve_missing_countries']);
$senderStops=$preserve ? (array)($relation['sender_stops'] ?? []) : \App\Services\SpotPriceRequestService::relationStops($relation,'sender',true);
$recipientStops=$preserve ? (array)($relation['recipient_stops'] ?? []) : \App\Services\SpotPriceRequestService::relationStops($relation,'recipient',true);
$equipmentOptions=\App\Services\LoadUnitOptionOrder::sortMap(array_column($equipment,'name','code'));
if ($view['load_equipment_code']!=='' && !isset($equipmentOptions[$view['load_equipment_code']])) {
    $equipmentOptions[$view['load_equipment_code']]=($view['load_equipment_label'] ?: $view['load_equipment_code']).' (gespeichert)';
}
$flag=static fn(string $key): bool => (string)($relation[$key] ?? '')==='1';
$rowArgs=static fn(string $row,array $price): array => ['base'=>$base,'row'=>$row,'price'=>$price,'uid'=>$uid,'equipment'=>$equipmentOptions];
$view_=new \App\Views\ViewRenderer();
$editorAttributes=\App\Services\EditorVariableCatalogService::attributes('offer-text');
$fromName=trim((string)($relation['from_terminal']['name'] ?? ''));
$equipmentHelp=$view['legacy_trailer']!=='' ? 'Bisher gespeichert: '.$view['legacy_trailer'] : ($equipmentOptions ? '' : 'Im Lademittelkatalog ist noch kein Lademittel der Kategorie „Intermodal“ aktiv.');
$toName=trim((string)($relation['to_terminal']['name'] ?? ''));
// Akkordeonkopf: Kurzinfo aus Terminalpaar, Lademittel und Preisanzahl (wird im Browser bei Änderungen nachgeführt).
$terminalNames=array_column($terminals,'name','id');
$summaryFrom=(string)($terminalNames[(int)($relation['from_terminal_id'] ?? 0)] ?? $fromName);
$summaryTo=(string)($terminalNames[(int)($relation['to_terminal_id'] ?? 0)] ?? $toName);
$summaryParts=array_values(array_filter([
    $summaryFrom!=='' && $summaryTo!=='' ? $summaryFrom.' → '.$summaryTo : '',
    (string)($view['load_equipment_code']!=='' ? ($equipmentOptions[$view['load_equipment_code']] ?? '') : ''),
    $view['prices'] ? count($view['prices']).' '.(count($view['prices'])===1 ? 'Preis' : 'Preise') : '',
],static fn(string $part): bool => $part!==''));
?>
<details class="wc-accordion js-spot-ftl-relation w-intermodal-relation" data-intermodal-relation data-intermodal-fixed-side="<?= e(RelationData::fixedSide($view)) ?>"<?= !empty($open) ? ' open' : '' ?>>
    <summary class="wc-accordion__summary">
        <span class="wc-accordion__icon" uk-icon="location" aria-hidden="true"></span>
        <span class="wc-accordion__heading"><span class="wc-accordion__title" data-intermodal-relation-title>Relation</span><span class="wc-accordion__subtitle" data-intermodal-relation-summary><?= e($summaryParts ? implode(' · ',$summaryParts) : 'Noch nicht erfasst') ?></span></span>
        <span class="wc-accordion__chevron" uk-icon="chevron-down" aria-hidden="true"></span>
    </summary>
    <div class="wc-accordion__body">
    <input type="hidden" name="<?= e($base) ?>[trailer]" value="<?= e($view['legacy_trailer']) ?>">

    <?php /* Seitenumbruch je Relation wie im SPOT-Baustein, oben im Inhalt (Nutzerentscheidung 10.11.2026). */ ?>
    <div class="wc-form-grid w-intermodal-relation__page-break">
        <div class="wc-field wc-form-grid__third">
            <label for="<?= e($uid) ?>-page-break">Seitenumbruch im PDF</label>
            <select class="uk-select" id="<?= e($uid) ?>-page-break" name="<?= e($base) ?>[relation_page_break]">
                <?php foreach (['none'=>'Kein Umbruch','before'=>'Vor der Relation','after'=>'Nach der Relation','both'=>'Vor und nach der Relation'] as $code=>$label): ?><option value="<?= e($code) ?>"<?= selected($view['relation_page_break'],$code) ?>><?= e($label) ?></option><?php endforeach; ?>
            </select>
        </div>
    </div>

    <div class="w-intermodal-relation__route">
    <?= $view_->render('intermodal/terminal-fields',['base'=>$base,'relation'=>$relation,'terminals'=>$terminals,'tableOptional'=>true]) ?>
    <input type="hidden" name="<?= e($base) ?>[vice_versa]" value="0">
    <label class="wc-check w-intermodal-relation__vice-versa"><input class="wc-check__control" type="checkbox" name="<?= e($base) ?>[vice_versa]" value="1"<?= $view['vice_versa']==='1'?' checked':'' ?>><span class="wc-check__text">vice versa<small>Preise gelten auch in Gegenrichtung</small></span></label>
    </div>

    <?php /* Feste Seite in der PDF-Tabelle je Relation (Nutzerentscheidung 26.11.2026); nur bei Ausgabe „Tabelle“ und Direkt sichtbar.
       Als Fokusfläche hervorgehoben (Nutzerentscheidung 26.11.2026, dokumentierte Ausnahme in den Designregeln).
       „Beide“ (Nutzerentscheidung 27.11.2026): beide Adressblöcke bearbeitbar, Adressfelder je Preis ausgeblendet. */ ?>
    <div class="wc-field wc-focus-surface w-intermodal-relation__fixed-side" role="radiogroup" aria-labelledby="<?= e($uid) ?>-fixed-side-label" data-intermodal-table-only>
        <span class="uk-form-label wc-field__label" id="<?= e($uid) ?>-fixed-side-label">Feste Adresse in der Tabelle</span>
        <div class="wc-actions">
            <?php foreach (RelationData::TABLE_FIXED_SIDES as $code=>$label): ?><label class="wc-radio"><input class="wc-radio__control" type="radio" name="<?= e($base) ?>[table_fixed_side]" value="<?= e($code) ?>"<?= RelationData::fixedSide($view)===$code?' checked':'' ?> data-intermodal-fixed-side-choice><span class="wc-radio__text"><?= e($label) ?><small><?= ['sender'=>'Zeile vor der Tabelle, Spalte „Empfänger“','recipient'=>'Zeile unter der Tabelle, Spalte „Absender“','both'=>'Zeilen vor der Tabelle, ohne Adressspalte'][$code] ?></small></span></label><?php endforeach; ?>
        </div>
    </div>
    <div class="uk-grid-small" uk-grid data-intermodal-direct-only>
        <?= \App\Services\SpotPriceRequestRenderer::stopsEditorHtml($base,'sender',$senderStops,false,$preserve) ?>
        <?= \App\Services\SpotPriceRequestRenderer::stopsEditorHtml($base,'recipient',$recipientStops,false,$preserve) ?>
    </div>

    <div class="wc-form-grid w-intermodal-relation__block w-intermodal-relation__load">
        <div class="wc-field wc-form-grid__wide w-intermodal-relation__equipment">
            <?php /* Bei Direkt nicht Pflicht, nur bei Neutral (Nutzerentscheidungen 27.11.2026); Stern und required schaltet intermodal-relations.js. */ ?>
            <label for="<?= e($uid) ?>-equipment">Lademittel <span class="wc-field__required" aria-hidden="true" data-intermodal-equipment-required-mark>*</span></label>
            <select class="uk-select" id="<?= e($uid) ?>-equipment" name="<?= e($base) ?>[load_equipment_code]"<?= $view['legacy_trailer']==='' ? ' required data-intermodal-equipment-required' : '' ?><?= $equipmentHelp!=='' ? ' aria-describedby="'.e($uid).'-equipment-help"' : '' ?>>
                <option value="">Bitte auswählen</option>
                <?php foreach ($equipmentOptions as $code=>$name): ?><option value="<?= e((string)$code) ?>"<?= selected($view['load_equipment_code'],(string)$code) ?>><?= e((string)$name) ?></option><?php endforeach; ?>
            </select>
            <?php if ($equipmentHelp!==''): ?><p class="wc-field__help" id="<?= e($uid) ?>-equipment-help"><?= e($equipmentHelp) ?></p><?php endif; ?>
        </div>
        <div class="wc-field wc-form-grid__third w-intermodal-relation__quantity">
            <label for="<?= e($uid) ?>-quantity">Anzahl</label>
            <input class="uk-input uk-text-right" id="<?= e($uid) ?>-quantity" inputmode="decimal" name="<?= e($base) ?>[quantity]" value="<?= e((string)($relation['quantity'] ?? '1')) ?>">
        </div>
        <div class="wc-field wc-form-grid__third w-intermodal-relation__loading" data-intermodal-direct-visible>
            <label for="<?= e($uid) ?>-loading">Beladung</label>
            <select class="uk-select js-ftl-loading-type" id="<?= e($uid) ?>-loading" name="<?= e($base) ?>[loading_type]">
                <?php foreach (['define','side','rear','side_rear','crane','other'] as $code): ?><option value="<?= e($code) ?>"<?= selected($loading,$code) ?>><?= e(\App\Services\FreightLoadingTypeService::label($code)) ?></option><?php endforeach; ?>
            </select>
        </div>
        <div class="wc-field wc-form-grid__third w-intermodal-relation__pair">
            <label for="<?= e($uid) ?>-description">Beschreibung der Ladung</label>
            <input class="uk-input" id="<?= e($uid) ?>-description" name="<?= e($base) ?>[description]" value="<?= e((string)($relation['description'] ?? '')) ?>">
        </div>
        <div class="wc-field wc-form-grid__third w-intermodal-relation__pair">
            <label for="<?= e($uid) ?>-transit">Regellaufzeit</label>
            <input class="uk-input" id="<?= e($uid) ?>-transit" name="<?= e($base) ?>[transit_time]" value="<?= e($view['transit_time']) ?>" maxlength="200">
        </div>
        <div class="wc-field wc-form-grid__full js-ftl-loading-other" data-intermodal-direct-visible<?= $loading==='other'?'':' hidden' ?>>
            <label for="<?= e($uid) ?>-loading-other">Beladung – Beschreibung</label>
            <input class="uk-input" id="<?= e($uid) ?>-loading-other" name="<?= e($base) ?>[loading_type_other]" value="<?= e((string)($relation['loading_type_other'] ?? '')) ?>">
        </div>
    </div>

    <div class="w-intermodal-relation__block" data-intermodal-prices>
        <div class="wc-table-heading w-intermodal-relation__docked-heading">
            <h5 class="wc-table-heading__title">Preise</h5>
            <?php /* „Fixplatz im PDF“ (Nutzerauftrag 10.11.2026) und „Lademitteltausch im PDF“ (Nutzerauftrag 26.11.2026) je Relation, auf allen Geräten in der Titelzeile. */ ?>
            <div class="wc-actions w-intermodal-relation__pdf-switches">
                <input type="hidden" name="<?= e($base) ?>[pdf_fixed_slot]" value="0">
                <label class="wc-check"><input class="wc-check__control" type="checkbox" name="<?= e($base) ?>[pdf_fixed_slot]" value="1"<?= RelationData::showsFixedSlot($view)?' checked':'' ?> data-intermodal-pdf-fixed-slot><span class="wc-check__text">Fixplatz im PDF</span></label>
                <input type="hidden" name="<?= e($base) ?>[pdf_pallet_exchange]" value="0">
                <label class="wc-check"><input class="wc-check__control" type="checkbox" name="<?= e($base) ?>[pdf_pallet_exchange]" value="1"<?= RelationData::showsPalletExchange($view)?' checked':'' ?> data-intermodal-pdf-pallet-exchange><span class="wc-check__text">Lademitteltausch im PDF</span></label>
            </div>
        </div>
        <?php /* Preispositionen als Formularkarten im Standardraster (Nutzerentscheidungen 26.11.2026). */ ?>
        <div class="wc-table-wrap w-intermodal-prices" data-intermodal-price-rows>
            <?php /* Zwischenzeilen an ihrer Position vor dem jeweiligen Preis bzw. am Ende (Nutzerauftrag 26.11.2026). */
            $separatorAt=static fn(int $position): string => implode('',array_map(static fn(int $k): string => $view_->render('intermodal/price-separator',['base'=>$base,'row'=>'s'.$k]),array_keys(array_filter($view['table_separators'],static fn(int $s): bool => $s===$position))));
            $priceList=array_values($view['prices']); ?>
            <?php foreach ($priceList as $p=>$price): ?><?= $separatorAt($p) ?><?= $view_->render('intermodal/price-row',$rowArgs((string)$p,$price)) ?><?php endforeach; ?><?= $separatorAt(count($priceList)) ?>
        </div>
        <template data-intermodal-price-template><?= $view_->render('intermodal/price-row',['base'=>$base,'row'=>'__ROW__','price'=>['weight'=>'','fixed_slot'=>'0','load_state'=>'na','pallet_exchange'=>'na','price'=>'','recipient_name'=>'','recipient_zip'=>'','recipient_city'=>'','recipient_country'=>'','pallets_per_shipment'=>'','packages_per_shipment'=>'','planned_shipments'=>'','transit_time'=>'','load_equipment_code'=>'','load_quantity'=>''],'uid'=>$uid,'equipment'=>$equipmentOptions]) ?></template>
        <p class="w-small w-muted" data-intermodal-prices-empty<?= $view['prices'] ? ' hidden' : '' ?>>Noch kein Preis erfasst.</p>
        <template data-intermodal-separator-template><?= $view_->render('intermodal/price-separator',['base'=>$base,'row'=>'__ROW__']) ?></template>
        <div class="wc-actions"><button type="button" class="uk-button uk-button-default uk-button-small" data-intermodal-add-price><span uk-icon="plus"></span> Preis hinzufügen</button><button type="button" class="uk-button uk-button-default uk-button-small" data-intermodal-add-separator data-intermodal-table-only><span uk-icon="minus"></span> Zwischenzeile einfügen</button></div>
    </div>

    <div class="w-intermodal-relation__block" data-intermodal-fixed-slots<?= RelationData::hasFixedSlotPrice($view) ? '' : ' hidden' ?>>
        <div class="wc-table-heading"><h5 class="wc-table-heading__title">Fixplätze je Werktag</h5></div>
        <div class="wc-table-wrap">
            <table class="wc-table wc-table--responsive w-intermodal-table">
                <thead><tr><th scope="col">Richtung</th><?php foreach (RelationData::DAYS as $label): ?><th scope="col"><?= e($label) ?></th><?php endforeach; ?></tr></thead>
                <tbody>
                <?php foreach (RelationData::SLOT_DIRECTIONS as $direction=>$directionLabel): ?>
                    <tr>
                        <td data-label="Richtung"><strong><?= e($directionLabel) ?></strong></td>
                        <?php foreach (RelationData::DAYS as $day=>$label): ?>
                        <td data-label="<?= e($label) ?>"><input class="uk-input uk-text-right" inputmode="numeric" pattern="\d{0,3}" maxlength="3" aria-label="<?= e($directionLabel.' '.$label) ?>" name="<?= e($base) ?>[fixed_slots][<?= e($day) ?>][<?= e($direction) ?>]" value="<?= e($view['fixed_slots'][$day][$direction]) ?>"></td>
                        <?php endforeach; ?>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>

    <div class="w-intermodal-relation__block" data-intermodal-adr>
        <div class="wc-actions w-intermodal-relation__flags">
            <input type="hidden" name="<?= e($base) ?>[adr]" value="0">
            <label class="wc-check"><input class="wc-check__control" type="checkbox" name="<?= e($base) ?>[adr]" value="1"<?= $flag('adr')?' checked':'' ?> data-intermodal-adr-toggle><span class="wc-check__text">ADR</span></label>
            <?php foreach (['b2c'=>'B2C','aviso'=>'Aviso','pallet_exchange'=>'Lademitteltausch'] as $key=>$label): ?>
            <input type="hidden" name="<?= e($base) ?>[<?= e($key) ?>]" value="0">
            <label class="wc-check"<?= $key==='b2c' ? ' data-intermodal-direct-visible' : '' ?>><input class="wc-check__control" type="checkbox" name="<?= e($base) ?>[<?= e($key) ?>]" value="1"<?= $flag($key)?' checked':'' ?>><span class="wc-check__text"><?= e($label) ?></span></label>
            <?php endforeach; ?>
        </div>
        <?php /* „Merkmale im PDF“ je Relation in eigener Zeile (Nutzerauftrag 10.11.2026); Vorbelegung bei Neutral aus. */ ?>
        <div class="wc-actions w-intermodal-relation__flags">
            <input type="hidden" name="<?= e($base) ?>[pdf_features]" value="0">
            <label class="wc-check"><input class="wc-check__control" type="checkbox" name="<?= e($base) ?>[pdf_features]" value="1"<?= RelationData::showsFeatures($view,$neutral)?' checked':'' ?> data-intermodal-pdf-features><span class="wc-check__text">Merkmale im PDF</span></label>
        </div>
        <div class="wc-form-grid w-intermodal-relation__adr-fields" data-intermodal-adr-fields<?= $flag('adr') ? '' : ' hidden' ?>>
            <div class="wc-field">
                <label for="<?= e($uid) ?>-adr-text">ADR – Text</label>
                <input class="uk-input" id="<?= e($uid) ?>-adr-text" name="<?= e($base) ?>[adr_text]" value="<?= e($view['adr_text']) ?>" maxlength="500">
            </div>
            <div class="wc-field">
                <label for="<?= e($uid) ?>-adr-surcharge">ADR-Zuschlag</label>
                <input class="uk-input uk-text-right" id="<?= e($uid) ?>-adr-surcharge" inputmode="decimal" name="<?= e($base) ?>[adr_surcharge]" value="<?= e($view['adr_surcharge']) ?>" maxlength="40">
            </div>
            <div class="wc-field">
                <label for="<?= e($uid) ?>-adr-unit">Zuschlag in</label>
                <select class="uk-select" id="<?= e($uid) ?>-adr-unit" name="<?= e($base) ?>[adr_unit]">
                    <?php foreach (RelationData::ADR_UNITS as $code=>$label): ?><option value="<?= e($code) ?>"<?= selected($view['adr_unit'],$code) ?>><?= e($code==='percent' ? '% vom Relationspreis' : $label) ?></option><?php endforeach; ?>
                </select>
            </div>
            <div class="wc-field">
                <label for="<?= e($uid) ?>-adr-display">Anzeige im PDF</label>
                <select class="uk-select" id="<?= e($uid) ?>-adr-display" name="<?= e($base) ?>[adr_display]">
                    <?php foreach (RelationData::ADR_DISPLAYS as $code=>$label): ?><option value="<?= e($code) ?>"<?= selected($view['adr_display'],$code) ?>><?= e($label) ?></option><?php endforeach; ?>
                </select>
            </div>
        </div>
    </div>

    <div class="w-intermodal-relation__block" data-intermodal-services>
        <div class="wc-table-heading w-intermodal-relation__docked-heading"><h5 class="wc-table-heading__title">Enthaltene Leistungen</h5></div>
        <div class="wc-table-wrap">
            <table class="wc-table wc-table--responsive w-intermodal-table">
                <thead><tr><th scope="col" class="w-intermodal-table__quantity">Anzahl</th><th scope="col">Leistung</th><th scope="col"><span class="uk-hidden-visually">Aktion</span></th></tr></thead>
                <tbody data-intermodal-service-rows>
                    <?php foreach ($view['included_services'] as $s=>$service): ?><?= $view_->render('intermodal/service-row',['base'=>$base,'row'=>(string)$s,'service'=>$service]) ?><?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <template data-intermodal-service-template><?= $view_->render('intermodal/service-row',['base'=>$base,'row'=>'__ROW__','service'=>['source_id'=>'0','quantity'=>'','text'=>'']]) ?></template>
        <p class="w-small w-muted" data-intermodal-services-empty<?= $view['included_services'] ? ' hidden' : '' ?>>Keine enthaltenen Leistungen.</p>
        <div class="wc-actions">
            <?php if ($includedCatalog): ?>
            <label class="uk-hidden-visually" for="<?= e($uid) ?>-catalog">Leistung aus Katalog</label>
            <select class="uk-select w-intermodal-catalog-select" id="<?= e($uid) ?>-catalog" data-intermodal-catalog>
                <option value="">Leistung aus Katalog …</option>
                <?php foreach ($includedCatalog as $item): ?><option value="<?= (int)$item['id'] ?>" data-quantity="<?= e((string)$item['default_quantity']) ?>" data-text="<?= e((string)$item['label']) ?>"><?= e(trim($item['default_quantity'].' '.$item['label'])) ?></option><?php endforeach; ?>
            </select>
            <button type="button" class="uk-button uk-button-default uk-button-small" data-intermodal-add-catalog-service><span uk-icon="plus"></span> aus Katalog</button>
            <?php endif; ?>
            <button type="button" class="uk-button uk-button-default uk-button-small" data-intermodal-add-service><span uk-icon="plus"></span> eigene Leistung</button>
        </div>
    </div>

    <div class="wc-form-grid w-intermodal-relation__block">
        <div class="wc-field wc-form-grid__full">
            <label for="<?= e($uid) ?>-securing">Ladungssicherung</label>
            <textarea class="uk-textarea" id="<?= e($uid) ?>-securing" rows="3" name="<?= e($base) ?>[load_securing]" data-intermodal-default-field="load_securing" data-intermodal-editor<?= $editorAttributes ?>><?= e($view['load_securing']) ?></textarea>
        </div>
        <div class="wc-field wc-form-grid__full">
            <label for="<?= e($uid) ?>-notes">Besonderheiten</label>
            <textarea class="uk-textarea" id="<?= e($uid) ?>-notes" rows="3" name="<?= e($base) ?>[special_notes]" data-intermodal-default-field="special_notes" data-intermodal-editor<?= $editorAttributes ?>><?= e($view['special_notes']) ?></textarea>
        </div>
    </div>

    <div class="wc-actions w-intermodal-relation__block">
        <?php /* Nutzerauftrag 05.11.2026: Duplizieren neben Entfernen; Entfernen mit destruktiver Semantik (Designregeln). */ ?>
        <button type="button" class="uk-button uk-button-default uk-button-small" data-intermodal-duplicate-relation title="Kopie dieser Relation mit allen Eingaben direkt darunter anlegen" uk-tooltip><span uk-icon="copy" aria-hidden="true"></span> Relation duplizieren</button>
        <button type="button" class="uk-button uk-button-danger uk-button-small js-spot-ftl-remove-relation"><span uk-icon="trash" aria-hidden="true"></span> Relation entfernen</button>
    </div>
    </div>
</details>
