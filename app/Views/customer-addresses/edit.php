<?php declare(strict_types=1);

page_start($id ? 'Adresse bearbeiten' : 'Adresse anlegen');
require __DIR__.'/delete-flash.php';
if (!empty($_SESSION['customer_address_error'])) {
    echo '<div class="uk-alert-danger" uk-alert>'.e((string)$_SESSION['customer_address_error']).'</div>';
    unset($_SESSION['customer_address_error']);
}
echo '<form method="post" class="uk-card uk-card-default uk-card-body w-card">'.csrf_field().'<input type="hidden" name="customer_id" value="'.(int)$customerId.'"><input type="hidden" name="id" value="'.(int)$id.'">'.(!empty($sourceAddressId) ? '<input type="hidden" name="source_address" value="'.(int)$sourceAddressId.'">' : '').'<div class="uk-grid-small" uk-grid><div class="uk-width-1-3@m"><label>Adresstyp</label><select class="uk-select" name="address_type">';
foreach ($customerAddressTypeLabels as $key => $label) {
    echo '<option value="'.e($key).'"'.selected($addressData['address_type'], $key).'>'.e($label).'</option>';
}
echo '</select>';
// Kennzeichen „Rechnungsadresse“ direkt unter „Adresstyp“ (freigegeben 19.11.2026, Migration 527).
if (!empty($billingInstalled)) {
    echo '<input type="hidden" name="is_billing_form" value="1"><label class="uk-display-block uk-margin-small-top"><input class="uk-checkbox" type="checkbox" name="is_billing" value="1" id="customerAddressIsBilling"'.checked(!empty($addressData['is_billing'])).'> Rechnungsadresse</label>';
}
echo '</div>';
foreach (['label'=>'Bezeichnung','name'=>'Name/Firma','street'=>'Straße','zip'=>'PLZ','city'=>'Ort','country_code'=>'Land','region_id'=>'Bundesland / Region'] as $name => $label) {
    if ($name === 'name') {
        echo '<div class="uk-width-1-1"><div class="wc-form-grid">';
        foreach (['name'=>'Name/Firma', 'name_addition'=>'Weiterer Firmenname'] as $companyField=>$companyLabel) {
            echo '<div class="wc-field"><label for="customer-address-'.e($companyField).'">'.e($companyLabel).'</label><input class="wc-input" id="customer-address-'.e($companyField).'" name="'.e($companyField).'" maxlength="255" value="'.e((string)($addressData[$companyField] ?? '')).'"></div>';
        }
        echo '</div></div>';
        continue;
    }
    echo '<div class="uk-width-1-2@m"><label>'.e($label).'</label>';
    if ($name === 'country_code') {
        echo \App\Views\CountrySelectRenderer::select($countryOptions, 'country_code', (string)($addressData[$name] ?? 'AT'), false);
    } elseif ($name === 'region_id') {
        echo \App\Views\CountryRegionRenderer::select($regionOptions, 'region_id', (string)($addressData['country_code'] ?? 'AT'), (int)($addressData['region_id'] ?? 0));
    } else {
        echo '<input class="uk-input" name="'.e($name).'" value="'.e($addressData[$name] ?? '').'">';
    }
    echo '</div>';
}
echo \App\Views\CountryRegionRenderer::script();
echo '<div class="uk-width-1-1"><hr><h3 class="w-section-title">Ladungssicherung</h3><div class="w-small w-muted uk-margin-small-bottom">Voreinstellungen für Lieferungen an genau diese Adresse.</div></div>';
echo '<div class="uk-width-1-2@m"><label for="customerAddressDefaultDeliveryEquipment">Ausstattung Lieferung – Voreinstellung</label><select class="uk-select" id="customerAddressDefaultDeliveryEquipment" name="default_delivery_equipment">';
foreach ([''=>'Keine Voreinstellung'] + \App\Services\PublicRequestFormatter::equipmentOptions() as $equipmentCode=>$equipmentLabel) {
    echo '<option value="'.e((string)$equipmentCode).'"'.selected((string)($addressData['default_delivery_equipment'] ?? ''),(string)$equipmentCode).'>'.e((string)$equipmentLabel).'</option>';
}
echo '</select><div class="w-small w-muted uk-margin-small-top">Wird beim Übernehmen dieser Adresse im Anfrageformular als „Ausstattung Lieferung“ eingesetzt.</div></div>';
echo '<div class="uk-width-1-1"><label>Ladezeiten je Werktag</label><div class="w-small w-muted uk-margin-small-bottom">Mehrere Zeitfenster je Werktag sind möglich und werden im Bestellformular passend zum Abhol- oder Lieferdatum angeboten.</div>'.\App\Views\LoadingScheduleRenderer::editor((string)($addressData['default_loading_schedule_json'] ?? ''),(string)($addressData['default_loading_time_from'] ?? ''),(string)($addressData['default_loading_time_to'] ?? '')).'<input type="hidden" name="default_loading_time_from" value="'.e((string)($addressData['default_loading_time_from'] ?? '')).'"><input type="hidden" name="default_loading_time_to" value="'.e((string)($addressData['default_loading_time_to'] ?? '')).'"></div>';
echo '<div class="uk-width-1-1"><label for="default-loading-note">Ladezeiten – ergänzende Hinweise</label><textarea class="uk-textarea" id="default-loading-note" name="default_loading_note" rows="3" placeholder="z. B. Freitags nur nach Voranmeldung">'.e((string)($addressData['default_loading_note'] ?? '')).'</textarea><div class="w-small w-muted">Wird bei der Angebotserstellung zur gewählten Adresse angezeigt.</div></div>';
?>
<div class="uk-width-1-1">
    <hr>
    <h3 class="w-section-title" id="customer-address-translogica">Translogica</h3>
    <div class="wc-form-grid" role="group" aria-labelledby="customer-address-translogica">
        <?php if (!empty($tlTenantNumbersEnabled)): ?>
        <?php // TL-/BMD-Nummer je Mandant, immer alle Mandanten untereinander (Nutzerentscheidung 19.11.2026). ?>
        <?php foreach ($tlTenants as $tlTenantId => $tlTenantName): $tlEditable = in_array((int)$tlTenantId, $tlEditableTenants ?? [], true); ?>
        <div class="wc-field">
            <label for="customer-address-tl-number-<?= (int)$tlTenantId ?>">TL-/BMD-Nummer <?= e($tlTenantName) ?></label>
            <input class="wc-input" id="customer-address-tl-number-<?= (int)$tlTenantId ?>"<?= $tlEditable ? ' name="tl_numbers['.(int)$tlTenantId.']"' : ' readonly' ?> maxlength="100" value="<?= e((string)($tlTenantValues[$tlTenantId] ?? '')) ?>" aria-describedby="customer-address-tl-help-<?= (int)$tlTenantId ?>">
            <div class="wc-field__help" id="customer-address-tl-help-<?= (int)$tlTenantId ?>"><?= $tlEditable ? 'Eindeutiger Umsatzschlüssel je Mandant; entspricht der BMD-Nummer.' : 'Nur im Mandanten '.e($tlTenantName).' änderbar.' ?></div>
        </div>
        <?php endforeach; ?>
        <?php else: ?>
        <div class="wc-field">
            <label for="customer-address-tl-number">TL-/BMD-Nummer</label>
            <input class="wc-input" id="customer-address-tl-number" name="translogica_customer_number" maxlength="100" value="<?= e((string)($translogicaAddress['source_customer_number'] ?? '')) ?>" aria-describedby="customer-address-tl-help">
            <div class="wc-field__help" id="customer-address-tl-help">TL-Kundennummer dieser Adresse; eindeutiger Umsatzschlüssel. Entspricht der BMD-Nummer.</div>
        </div>
        <?php endif; ?>
        <?php // TL-Matchcode nur lesend; befüllt vom Translogica-Abgleich (Nutzerauftrag 19.11.2026, Migration 525). ?>
        <div class="wc-field">
            <label for="customer-address-tl-match-code">TL-Matchcode</label>
            <input class="wc-input" id="customer-address-tl-match-code" value="<?= e((string)($addressData['tl_match_code'] ?? '')) ?>" readonly placeholder="Noch kein Matchcode" aria-describedby="customer-address-tl-match-code-help">
            <div class="wc-field__help" id="customer-address-tl-match-code-help">aus Translogica</div>
        </div>
        <input type="hidden" name="translogica_address_number" value="<?= e((string)($translogicaAddress['external_address_id'] ?? '')) ?>">
    </div>
</div>
<?php
echo '<div class="uk-width-1-1"><hr><h3 class="w-section-title">Shipping.net</h3><div class="w-small w-muted uk-margin-small-bottom">Die Nummern werden direkt bei dieser Adresse gepflegt.</div></div><div class="uk-width-1-2@m"><label>SN-Kundennummer</label><input class="uk-input" name="shippingnet_customer_number" value="'.e((string)($shippingnetAddress['source_customer_number'] ?? '')).'" placeholder="Primärschlüssel für Umsätze"><div class="w-small w-muted">Eindeutig; steuert die automatische Umsatzzuordnung.</div></div><input type="hidden" name="shippingnet_address_number" value="'.e((string)($shippingnetAddress['external_address_id'] ?? '')).'"><div class="uk-width-1-1"><label><input class="uk-checkbox" type="checkbox" name="is_default"'.checked((bool)$addressData['is_default']).'> Standardadresse für diesen Typ</label></div><div class="uk-width-1-1"><label>Notiz</label><textarea class="uk-textarea" name="note">'.e($addressData['note']).'</textarea></div></div><div class="uk-margin"><button class="uk-button w-primary">Speichern</button> <a class="uk-button uk-button-default" href="/system/customers/show?id='.$customerId.'#customer-tab-panel-addresses">Abbrechen</a></div></form>';
if ($id>0) {$deleteCustomerId=$customerId;$deleteAddressId=$id;$deleteReturnTo='edit';require __DIR__.'/delete-button.php';}
page_end();
