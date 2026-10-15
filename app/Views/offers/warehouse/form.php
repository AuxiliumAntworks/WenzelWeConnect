<?php
    // ViewRenderer keeps the render context in $data (EXTR_SKIP).
    $warehouseFormData = (array)($data['data'] ?? []);
    $html = '<input type="hidden" name="warehouse_form_present" value="1">';
    $html .= '<div class="uk-width-1-1"><div class="uk-alert-primary" uk-alert><strong>Lagerlogistik als Module</strong><br>Leistungen können einzeln hinzugefügt und mehrfach verwendet werden. Jedes Modul erhält eigene Einheit, Preis und Beschreibung.</div></div>';
    $html .= '<div class="uk-width-1-1"><input type="hidden" name="warehouse_locations_present" value="1"><div class="wc-form-grid">';
    foreach(['internal','external'] as $group){
        $html .= (new \App\Views\ViewRenderer())->render('offers/warehouse/location-selection', ['group'=>$group,'candidates'=>$locationGroups[$group],'selectedRows'=>$selectedGroups[$group]]);
    }
    $html .= '</div></div>';
    $html .= '<div class="uk-width-1-3@m"><label>Verfügbar ab</label><input class="uk-input" type="date" name="warehouse_available_from" value="'.e((string)($warehouseFormData['warehouse_available_from'] ?? '')).'"></div>';
    $html .= '<div class="uk-width-2-3@m"><label>Allgemeiner Hinweis optional</label><input class="uk-input" name="warehouse_notes" value="'.e((string)($warehouseFormData['warehouse_notes'] ?? '')).'" placeholder="z. B. Preise gültig nach Verfügbarkeit und technischer Prüfung"></div>';
    $html .= '<div class="uk-width-1-1"><div class="w-form-section"><div class="uk-flex uk-flex-between uk-flex-middle uk-margin-small-bottom"><div><h3 class="w-section-title">Module</h3><div class="w-small w-muted">Module können mehrfach angelegt werden, z. B. Einlagern je Lademittel, je Tonne und zusätzlich je Vorgang.</div></div><button type="button" class="uk-button w-primary uk-button-small" data-add-warehouse-module><span uk-icon="plus"></span> Modul hinzufügen</button></div><div id="warehouseModules">';
    foreach ($modules as $i => $module) { $html .= \App\Views\OfferWarehouseRenderer::moduleFormCard((array)$module, (int)$i); }
    $html .= '</div></div></div>';
    echo $html;
?>
<script src="/assets/admin/accordion-sort.js?v=<?= e(substr(hash_file('sha256', dirname(__DIR__, 4).'/public/assets/admin/accordion-sort.js'), 0, 16)) ?>"></script>
<script src="/assets/admin/offer-warehouse.js?v=<?= e(substr(hash_file('sha256', dirname(__DIR__, 4).'/public/assets/admin/offer-warehouse.js'), 0, 16)) ?>" data-warehouse-definitions="<?= e(json_encode($defs, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '{}') ?>" data-warehouse-storage-options="<?= e(json_encode($storageOptions, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '{}') ?>"></script>
