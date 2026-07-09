<?php

$addressTitle = static function (array $address) use ($typeLabels): string {
    $type = (string)($address['address_type'] ?? 'main');
    $label = trim((string)($address['label'] ?? ''));
    $name = trim((string)($address['name'] ?? ''));
    if ($label !== '') {
        return $label;
    }
    if ($name !== '') {
        return $name;
    }
    return (string)($typeLabels[$type] ?? $type);
};

$addressSearch = static function (array $address) use ($typeLabels, $addressTitle): string {
    $type = (string)($address['address_type'] ?? 'main');
    return mb_strtolower(trim(implode(' ', [
        $addressTitle($address),
        (string)($address['name'] ?? ''),
        (string)($address['street'] ?? ''),
        (string)($address['zip'] ?? ''),
        (string)($address['city'] ?? ''),
        (string)($address['country_code'] ?? ''),
        (string)($address['customer_name'] ?? ''),
        (string)($address['main_customer_number'] ?? ''),
        (string)($address['shippingnet_customer_number'] ?? ''),
        (string)($address['shippingnet_address_number'] ?? ''),
        (string)($typeLabels[$type] ?? $type),
        (string)($address['note'] ?? ''),
    ])), 'UTF-8');
};

$customerOptionText = static function (array $customer): string {
    return trim((string)($customer['name'] ?? '')
        .(((string)($customer['main_customer_number'] ?? '')) !== '' ? ' · '.(string)$customer['main_customer_number'] : '')
        .(((string)($customer['city'] ?? '')) !== '' ? ' · '.(string)$customer['city'] : ''));
};

echo '<div class="w-actionbar w-offers-actionbar"><div><h2 class="w-card-title uk-margin-remove">Adressen</h2><p class="w-card-subtitle uk-margin-small-top">Zentrale Suche und Verwaltung von Kundenadressen inklusive Shipping.net-Nummern.</p></div><div class="w-actions"><a class="uk-button uk-button-default" href="/admin/customers"><span uk-icon="users"></span> Unternehmen</a></div></div>';

echo '<form method="get" action="/admin/customer-address/edit" class="w-form-panel" id="customerAddressCreateForm">';
echo '<div class="w-actionbar"><div><h3 class="w-section-title uk-margin-remove">Adresse anlegen</h3><p class="w-card-subtitle uk-margin-small-top">Unternehmen per Livesuche auswählen und Adresse anlegen.</p></div><div class="w-actions"><button class="uk-button w-primary"><span uk-icon="plus-circle"></span> Adresse anlegen</button></div></div>';
echo '<div class="w-linked-select w-customer-address-customer-select"><label class="uk-form-label" for="customerAddressCustomerSearch">Unternehmen</label>';
echo '<input class="uk-input" id="customerAddressCustomerSearch" type="search" autocomplete="off" placeholder="Unternehmen, Kundennummer oder Ort suchen ..." required>';
echo '<div class="w-lead-live-results" id="customerAddressCustomerResults"></div><div class="w-lead-selected-value" id="customerAddressCustomerSelected">Kein Unternehmen ausgewählt</div>';
echo '<select class="w-lead-hidden-select" name="customer_id" id="customerAddressCustomerId" aria-hidden="true" tabindex="-1"><option value="">Bitte wählen</option>';
foreach ($customers as $customer) {
    $label = $customerOptionText($customer);
    $search = mb_strtolower(trim((string)($customer['name'] ?? '').' '.(string)($customer['main_customer_number'] ?? '').' '.(string)($customer['city'] ?? '')), 'UTF-8');
    echo '<option value="'.(int)$customer['id'].'" data-search="'.e($search).'">'.e($label).'</option>';
}
echo '</select><div class="w-small w-muted uk-margin-small-top">Nach Unternehmensname, Kundennummer oder Ort suchen.</div></div></form>';

echo '<div class="w-actionbar uk-margin-top"><form class="w-filter-grid" id="customerAddressFilterForm" method="get"><div><label for="customerAddressLiveSearch">Suche</label><input id="customerAddressLiveSearch" class="uk-input" type="search" placeholder="Adresse, Unternehmen, SN-Nummer, Straße, PLZ, Ort ..." autocomplete="off"></div><div><button class="uk-button uk-button-default" type="button" id="customerAddressReset"><span uk-icon="refresh"></span> Suche zurücksetzen</button></div></form><div class="w-actions"><span id="customerAddressCount" class="uk-label w-badge-inactive">'.count($addresses).' Adressen</span></div></div>';
echo '<div id="customerAddressEmpty" class="uk-alert-primary" uk-alert hidden>Keine Adressen zur aktuellen Suche gefunden.</div>';

echo '<div class="uk-card uk-card-default w-card w-table-card"><div class="w-table-wrap"><table class="uk-table uk-table-small uk-table-divider uk-table-hover uk-table-middle"><thead><tr><th>Adresse</th><th>Unternehmen</th><th>Typ</th><th>SN-Kundennummer</th><th>SN-Adressnummer</th><th>Status</th><th class="uk-text-right">Aktion</th></tr></thead><tbody id="customerAddressesBody">';
foreach ($addresses as $address) {
    $type = (string)($address['address_type'] ?? 'main');
    $title = $addressTitle($address);
    $street = trim((string)($address['street'] ?? ''));
    $place = trim(trim((string)($address['zip'] ?? '')).' '.trim((string)($address['city'] ?? '')));
    $country = strtoupper(trim((string)($address['country_code'] ?? '')));
    $qualityStatus = trim((string)($address['address_quality_status'] ?? ''));
    $qualityReason = trim((string)($address['address_quality_reason'] ?? ''));
    $editUrl = '/admin/customer-address/edit?customer_id='.(int)$address['customer_id'].'&id='.(int)$address['id'];
    $companyName = (string)($address['customer_name'] ?? '');
    $companyHtml = function_exists('wenzel_truncated_tooltip_html') ? wenzel_truncated_tooltip_html($companyName) : e($companyName);
    echo '<tr data-address-search="'.e($addressSearch($address)).'" data-row-link="'.e($editUrl).'">';
    echo '<td><strong>'.e($title).'</strong><div class="w-small w-muted">'.e($street !== '' ? $street : '-').'<br>'.e(trim($place.($country !== '' ? ' · '.$country : '')) ?: '-').'</div></td>';
    echo '<td><strong>'.$companyHtml.'</strong><div class="w-small w-muted">'.e(trim((string)($address['main_customer_number'] ?? '')) ?: '-').'</div></td>';
    echo '<td>'.e((string)($typeLabels[$type] ?? $type)).'</td>';
    echo '<td>'.(trim((string)($address['shippingnet_customer_number'] ?? '')) !== '' ? '<code>'.e((string)$address['shippingnet_customer_number']).'</code>' : '-').'</td>';
    echo '<td>'.(trim((string)($address['shippingnet_address_number'] ?? '')) !== '' ? '<code>'.e((string)$address['shippingnet_address_number']).'</code><div class="w-small w-muted">informativ</div>' : '-').'</td>';
    echo '<td>';
    if ($qualityStatus !== '') {
        echo '<span class="uk-label uk-label-warning">Adresse pruefen</span>';
        if ($qualityReason !== '') { echo '<div class="w-small w-muted">'.nl2br(e($qualityReason)).'</div>'; }
    } else {
        echo !empty($address['is_default']) ? '<span class="uk-label w-badge-active">Standard</span>' : '<span class="uk-label w-badge-inactive">-</span>';
    }
    echo '</td>';
    echo '<td class="uk-text-right"><div class="w-table-actions"><a class="uk-button uk-button-default uk-button-small w-icon-button" href="'.e($editUrl).'" title="Adresse bearbeiten" aria-label="Adresse bearbeiten"><span uk-icon="pencil"></span></a></div></td>';
    echo '</tr>';
}
if (!$addresses) {
    echo '<tr><td colspan="7"><div class="w-empty">Noch keine Adressen angelegt.</div></td></tr>';
}
echo '</tbody></table></div></div>';

echo <<<'HTML'
<script>
(function(){
  function norm(value){
    return String(value || '').toLocaleLowerCase('de-DE').normalize('NFD').replace(/[\u0300-\u036f]/g, '').trim();
  }
  var addressInput = document.getElementById('customerAddressLiveSearch');
  var addressReset = document.getElementById('customerAddressReset');
  var addressRows = Array.prototype.slice.call(document.querySelectorAll('#customerAddressesBody tr[data-address-search]'));
  var addressCount = document.getElementById('customerAddressCount');
  var addressEmpty = document.getElementById('customerAddressEmpty');
  function filterAddresses(){
    var query = norm(addressInput && addressInput.value);
    var visible = 0;
    addressRows.forEach(function(row){
      var ok = !query || norm(row.getAttribute('data-address-search')).indexOf(query) !== -1;
      row.hidden = !ok;
      if (ok) { visible++; }
    });
    if (addressCount) { addressCount.textContent = visible + ' von ' + addressRows.length + ' Adressen'; }
    if (addressEmpty) { addressEmpty.hidden = !(addressRows.length && visible === 0); }
  }
  if (addressInput) { addressInput.addEventListener('input', filterAddresses); }
  if (addressReset) {
    addressReset.addEventListener('click', function(){
      if (addressInput) { addressInput.value = ''; addressInput.focus(); }
      filterAddresses();
    });
  }
  filterAddresses();

  var customerInput = document.getElementById('customerAddressCustomerSearch');
  var customerSelect = document.getElementById('customerAddressCustomerId');
  var customerResults = document.getElementById('customerAddressCustomerResults');
  var customerSelected = document.getElementById('customerAddressCustomerSelected');
  if (!customerInput || !customerSelect || !customerResults) { return; }
  function closeCustomers(){
    customerResults.innerHTML = '';
    customerResults.classList.remove('is-open');
  }
  function renderCustomers(){
    var query = norm(customerInput.value);
    var options = Array.prototype.slice.call(customerSelect.options).filter(function(option){ return option.value; });
    var shown = 0;
    customerResults.innerHTML = '';
    customerResults.classList.add('is-open');
    options.forEach(function(option){
      var haystack = norm((option.dataset.search || '') + ' ' + option.text);
      if (query && haystack.indexOf(query) === -1) { return; }
      if (shown >= 12) { return; }
      var button = document.createElement('button');
      button.type = 'button';
      button.className = 'w-lead-live-result';
      button.textContent = option.text;
      button.addEventListener('click', function(){
        customerSelect.value = option.value;
        customerInput.value = option.text;
        if (customerSelected) { customerSelected.textContent = option.text; }
        customerInput.setCustomValidity('');
        closeCustomers();
      });
      customerResults.appendChild(button);
      shown++;
    });
    if (query && shown === 0) {
      var empty = document.createElement('div');
      empty.className = 'w-live-result-empty';
      empty.textContent = 'Kein passendes Unternehmen gefunden';
      customerResults.appendChild(empty);
    }
  }
  customerInput.addEventListener('input', function(){
    customerSelect.value = '';
    if (customerSelected) { customerSelected.textContent = 'Kein Unternehmen ausgewählt'; }
    customerInput.setCustomValidity('');
    renderCustomers();
  });
  customerInput.addEventListener('focus', renderCustomers);
  document.addEventListener('click', function(event){
    var box = customerInput.closest('.w-customer-address-customer-select');
    if (box && !box.contains(event.target)) { closeCustomers(); }
  });
  var form = customerInput.closest('form');
  if (form) {
    form.addEventListener('submit', function(event){
      if (!customerSelect.value) {
        event.preventDefault();
        customerInput.setCustomValidity('Bitte ein Unternehmen aus der Livesuche auswählen.');
        customerInput.reportValidity();
      }
    });
  }
})();
</script>
HTML;
