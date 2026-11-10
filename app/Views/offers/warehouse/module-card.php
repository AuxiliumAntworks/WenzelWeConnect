<?php
    $summaryPrice = trim((string)$module['price_value']);
    $summaryPrice = $summaryPrice === '' ? 'auf Anfrage' : 'EUR '.$summaryPrice.' '.\App\Services\OfferWarehouseCatalogService::moduleUnitLabel((string)$module['type'], (string)$module['unit']);
    $html = '<details class="w-warehouse-module wc-accordion" data-warehouse-module>';
    $html .= '<summary class="wc-accordion__summary"><button type="button" class="wc-accordion__handle" data-accordion-sort-handle disabled aria-label="Reihenfolge ändern" aria-pressed="false" title="Reihenfolge ändern: ziehen oder Pfeiltasten verwenden; Escape bricht ab"><span class="wc-accordion__icon" uk-icon="database" aria-hidden="true"></span></button><span class="wc-accordion__heading"><span class="wc-accordion__title uk-text-break" data-warehouse-summary-title>'.e($moduleTitle).'</span><span class="wc-accordion__subtitle uk-text-break" data-warehouse-summary-price>'.e($summaryPrice).'</span></span><span class="wc-accordion__chevron" uk-icon="chevron-down" aria-hidden="true"></span></summary>';
    $html .= '<div class="wc-accordion__body">';
    $html .= '<div class="uk-flex uk-flex-between uk-flex-middle uk-flex-wrap uk-margin-small-bottom"><strong class="uk-text-nowrap">Modul <span data-module-no>'.($index + 1).'</span></strong><div class="wc-actions"><button type="button" class="uk-button uk-button-default uk-button-small" data-duplicate-warehouse-module title="Kopie dieses Moduls mit allen Eingaben direkt darunter anlegen"><span uk-icon="copy" aria-hidden="true"></span> Duplizieren</button><button type="button" class="uk-button uk-button-default uk-button-small" data-remove-warehouse-module><span uk-icon="trash"></span> Entfernen</button></div></div>';
    $html .= '<div class="uk-grid-small" uk-grid>';
    $html .= '<div class="uk-width-1-3@m"><label>Modulart</label><select class="uk-select" name="warehouse_module_type[]" data-warehouse-module-type>';
    foreach ($defs as $type => $def) { $html .= '<option value="'.e($type).'"'.selected((string)$module['type'], $type).'>'.e((string)$def['label']).'</option>'; }
    $html .= '</select><div class="w-small w-muted" data-module-hint>'.e((string)($defs[$module['type']]['hint'] ?? '')).'</div></div>';
    $html .= '<div class="uk-width-2-3@m"><label>Bezeichnung im Angebot</label><input class="uk-input" name="warehouse_module_title[]" value="'.e($moduleTitle).'" placeholder="z. B. Einlagern" data-warehouse-module-title data-warehouse-title-auto="'.e($moduleTitleAuto).'" data-default-title="'.e($moduleDefaultTitle).'"></div>';
    $html .= '<div class="uk-width-1-4@m"><label>Einheit / Berechnung</label><select class="uk-select" name="warehouse_module_unit[]" data-warehouse-module-unit>';
    foreach ((array)$defs[$module['type']]['units'] as $unit => $label) { $html .= '<option value="'.e($unit).'"'.selected((string)$module['unit'], (string)$unit).'>'.e((string)$label).'</option>'; }
    $html .= '</select></div>';
    $html .= '<div class="uk-width-1-4@m"><label>Preis in EUR</label><input class="uk-input" name="warehouse_module_price_value[]" value="'.e((string)$module['price_value']).'" placeholder="z. B. 12,50"></div>';
    $html .= '<div class="uk-width-1-4@m"><label>Menge / Basis optional</label><input class="uk-input" name="warehouse_module_quantity[]" value="'.e((string)$module['quantity']).'" placeholder="z. B. 20"></div>';
    $html .= '<div class="uk-width-1-4@m"><label>Lademittel optional</label><input class="uk-input" name="warehouse_module_loading_unit[]" value="'.e((string)$module['loading_unit']).'" placeholder="Palette, Gitterbox …"></div>';
    $html .= '<div class="uk-width-1-4@m"><label>Art der Lagerung</label><select class="uk-select" name="warehouse_module_storage_type[]">';
    foreach (\App\Services\OfferWarehouseCatalogService::storageTypeOptions() as $k => $v) { $html .= '<option value="'.e($k).'"'.selected((string)$module['storage_type'], (string)$k).'>'.e($v).'</option>'; }
    $html .= '</select></div>';
    $html .= '<div class="uk-width-3-4@m"><label>Lagerbereich / Halle optional</label><input class="uk-input" name="warehouse_module_storage_location[]" value="'.e((string)$module['storage_location']).'" placeholder="z. B. Halle 2, Regalfeld A"></div>';
    $html .= '<div class="uk-width-1-1"><label>Beschreibung / Leistungsumfang</label><textarea class="uk-textarea" data-editorjs="off" rows="3" name="warehouse_module_description[]">'.e((string)$module['description']).'</textarea></div>';
    $html .= '<input type="hidden" name="warehouse_module_active[]" value="1">';
    $html .= '</div></div></details>';
    echo $html;
