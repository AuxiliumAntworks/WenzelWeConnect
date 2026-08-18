<?php declare(strict_types=1);

page_start($id ? 'Adresse bearbeiten' : 'Adresse anlegen');
if (!empty($_SESSION['customer_address_error'])) {
    echo '<div class="uk-alert-danger" uk-alert>'.e((string)$_SESSION['customer_address_error']).'</div>';
    unset($_SESSION['customer_address_error']);
}
echo '<form method="post" class="uk-card uk-card-default uk-card-body w-card">'.csrf_field().'<input type="hidden" name="customer_id" value="'.(int)$customerId.'"><input type="hidden" name="id" value="'.(int)$id.'"><div class="uk-grid-small" uk-grid><div class="uk-width-1-3@m"><label>Adresstyp</label><select class="uk-select" name="address_type">';
foreach ($customerAddressTypeLabels as $key => $label) {
    echo '<option value="'.e($key).'"'.selected($addressData['address_type'], $key).'>'.e($label).'</option>';
}
echo '</select></div>';
foreach (['label'=>'Bezeichnung','name'=>'Name/Firma','street'=>'Straße','zip'=>'PLZ','city'=>'Ort','country_code'=>'Land','region_id'=>'Bundesland / Region'] as $name => $label) {
    echo '<div class="uk-width-1-2@m"><label>'.e($label).'</label>';
    if ($name === 'country_code') {
        echo country_select_html('country_code', (string)($addressData[$name] ?? 'AT'), false);
    } elseif ($name === 'region_id') {
        echo wenzel_region_select_html($pdo, 'region_id', (string)($addressData['country_code'] ?? 'AT'), (int)($addressData['region_id'] ?? 0));
    } else {
        echo '<input class="uk-input" name="'.e($name).'" value="'.e($addressData[$name] ?? '').'">';
    }
    echo '</div>';
}
echo wenzel_region_select_script();
echo '<div class="uk-width-1-1"><hr><h3 class="w-section-title">Ladungssicherung</h3><div class="w-small w-muted uk-margin-small-bottom">Voreinstellungen für Lieferungen an genau diese Adresse.</div></div>';
echo '<div class="uk-width-1-2@m"><label for="customerAddressDefaultDeliveryEquipment">Ausstattung Lieferung – Voreinstellung</label><select class="uk-select" id="customerAddressDefaultDeliveryEquipment" name="default_delivery_equipment">';
foreach ([''=>'Keine Voreinstellung'] + wenzel_public_request_equipment_options() as $equipmentCode=>$equipmentLabel) {
    echo '<option value="'.e((string)$equipmentCode).'"'.selected((string)($addressData['default_delivery_equipment'] ?? ''),(string)$equipmentCode).'>'.e((string)$equipmentLabel).'</option>';
}
echo '</select><div class="w-small w-muted uk-margin-small-top">Wird beim Übernehmen dieser Adresse im Anfrageformular als „Ausstattung Lieferung“ eingesetzt.</div></div>';
echo '<div class="uk-width-1-2@m"><label>Ladezeit – Voreinstellung</label><div class="uk-grid-small" uk-grid><div class="uk-width-1-2"><input class="uk-input" type="time" step="900" name="default_loading_time_from" value="'.e(wenzel_public_request_quarter_time_normalize((string)($addressData['default_loading_time_from'] ?? ''))).'" aria-label="Ladezeit von"><div class="w-small w-muted">von</div></div><div class="uk-width-1-2"><input class="uk-input" type="time" step="900" name="default_loading_time_to" value="'.e(wenzel_public_request_quarter_time_normalize((string)($addressData['default_loading_time_to'] ?? ''))).'" aria-label="Ladezeit bis"><div class="w-small w-muted">bis</div></div></div><div class="w-small w-muted uk-margin-small-top">Wird beim Übernehmen dieser Adresse als Zeitfenster von/bis eingesetzt.</div></div>';
echo '<div class="uk-width-1-1"><hr><h3 class="w-section-title">Shipping.net</h3><div class="w-small w-muted uk-margin-small-bottom">Die Nummern werden direkt bei dieser Adresse gepflegt.</div></div><div class="uk-width-1-2@m"><label>SN-Kundennummer</label><input class="uk-input" name="shippingnet_customer_number" value="'.e((string)($shippingnetAddress['source_customer_number'] ?? '')).'" placeholder="Primärschlüssel für Umsätze"><div class="w-small w-muted">Eindeutig; steuert die automatische Umsatzzuordnung.</div></div><div class="uk-width-1-2@m"><label>SN-Adressnummer</label><input class="uk-input" name="shippingnet_address_number" value="'.e((string)($shippingnetAddress['external_address_id'] ?? '')).'" placeholder="Nur zur Information"><div class="w-small w-muted">Wird gespeichert und angezeigt, aber nicht für die Zuordnung verwendet.</div></div><div class="uk-width-1-1"><label><input class="uk-checkbox" type="checkbox" name="is_default"'.checked((bool)$addressData['is_default']).'> Standardadresse für diesen Typ</label></div><div class="uk-width-1-1"><label>Notiz</label><textarea class="uk-textarea" name="note">'.e($addressData['note']).'</textarea></div></div><div class="uk-margin"><button class="uk-button w-primary">Speichern</button> <a class="uk-button uk-button-default" href="/admin/customers/show?id='.$customerId.'#customer-tab-panel-addresses">Abbrechen</a></div></form>';
page_end();
