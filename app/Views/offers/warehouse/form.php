<?php
    $html = '<input type="hidden" name="warehouse_form_present" value="1">';
    $html .= '<div class="uk-width-1-1"><div class="uk-alert-primary" uk-alert><strong>Lagerlogistik als Module</strong><br>Leistungen können einzeln hinzugefügt und mehrfach verwendet werden. Jedes Modul erhält eigene Einheit, Preis und Beschreibung.</div></div>';
    $html .= '<div class="uk-width-1-3@m"><label>Lagerstandort</label><select class="uk-select" name="warehouse_location" id="warehouseLocationSelect"><option value="">Bitte wählen</option>';
    foreach ($locationRows as $locationRow) {
        $html .= '<option value="'.e((string)$locationRow['name']).'" data-order-email="'.e((string)($locationRow['order_email'] ?? '')).'" data-order-name="'.e((string)($locationRow['order_email_name'] ?? '')).'"'.selected($selectedLocation, (string)$locationRow['name']).'>'.e((string)$locationRow['name']).'</option>';
    }
    $html .= '</select><div class="w-small w-muted">Der Standort bestimmt die Auftragsmail für Lagerlogistik.</div></div>';
    $html .= '<div class="uk-width-1-3@m"><label>Auftragsmail aus Standort</label><input class="uk-input" id="warehouseOrderEmailPreview" value="'.e($selectedOrderEmail).'" readonly placeholder="keine Mailadresse gepflegt"></div>';
    $html .= '<div class="uk-width-1-3@m"><label>Anzeigename Auftragsmail</label><input class="uk-input" id="warehouseOrderNamePreview" value="'.e($selectedOrderName).'" readonly placeholder="wird aus Standort gebildet"></div>';
    $html .= '<div class="uk-width-1-3@m"><label>Verfügbar ab</label><input class="uk-input" type="date" name="warehouse_available_from" value="'.e((string)($data['warehouse_available_from'] ?? '')).'"></div>';
    $html .= '<div class="uk-width-2-3@m"><label>Allgemeiner Hinweis optional</label><input class="uk-input" name="warehouse_notes" value="'.e((string)($data['warehouse_notes'] ?? '')).'" placeholder="z. B. Preise gültig nach Verfügbarkeit und technischer Prüfung"></div>';
    $html .= '<div class="uk-width-1-1"><div class="w-form-section"><div class="uk-flex uk-flex-between uk-flex-middle uk-margin-small-bottom"><div><h3 class="w-section-title">Module</h3><div class="w-small w-muted">Module können mehrfach angelegt werden, z. B. Einlagern je Lademittel, je Tonne und zusätzlich je Vorgang.</div></div><button type="button" class="uk-button w-primary uk-button-small" data-add-warehouse-module><span uk-icon="plus"></span> Modul hinzufügen</button></div><div id="warehouseModules">';
    foreach ($modules as $i => $module) { $html .= \App\Views\OfferWarehouseRenderer::moduleFormCard((array)$module, (int)$i); }
    $html .= '</div></div></div>';
    echo $html;
?>
<script src="/assets/admin/accordion-sort.js?v=<?= e(substr(hash_file('sha256', dirname(__DIR__, 4).'/public/assets/admin/accordion-sort.js'), 0, 16)) ?>"></script>
<script src="/assets/admin/offer-warehouse.js?v=<?= e(substr(hash_file('sha256', dirname(__DIR__, 4).'/public/assets/admin/offer-warehouse.js'), 0, 16)) ?>" data-warehouse-definitions="<?= e(json_encode($defs, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '{}') ?>" data-warehouse-storage-options="<?= e(json_encode($storageOptions, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '{}') ?>"></script>
