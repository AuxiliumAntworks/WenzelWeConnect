<?php declare(strict_types=1);

page_start($id?'Kunde bearbeiten':'Kunde anlegen', $id?'Kundendaten sowie Anfrage- und Bestellzugang in übersichtlichen Bereichen verwalten.':'Unternehmen mit den erforderlichen Basisdaten anlegen.');
if (!empty($_SESSION['customer_duplicate_uid']) && is_array($_SESSION['customer_duplicate_uid'])) {
    $duplicateUidInfo = $_SESSION['customer_duplicate_uid'];
    unset($_SESSION['customer_duplicate_uid']);
    $duplicateCustomerId = (int)($duplicateUidInfo['id'] ?? 0);
    $duplicateCustomerName = trim((string)($duplicateUidInfo['name'] ?? ''));
    $duplicateCustomerNumber = trim((string)($duplicateUidInfo['main_customer_number'] ?? ''));
    $duplicateUid = trim((string)($duplicateUidInfo['uid_normalized'] ?? $duplicateUidInfo['uid_number'] ?? ''));
    echo '<div class="uk-alert-danger" uk-alert><p><strong>UID bereits vorhanden.</strong></p><p>Die UID <code>'.e($duplicateUid).'</code> ist bereits beim Kunden <strong>'.e($duplicateCustomerName !== '' ? $duplicateCustomerName : 'ID '.$duplicateCustomerId).'</strong>'.($duplicateCustomerNumber !== '' ? ' <span class="w-small w-muted">('.e($duplicateCustomerNumber).')</span>' : '').' gespeichert. Ein weiterer Kunde mit derselben UID darf nicht angelegt werden.</p>'.($duplicateCustomerId > 0 ? '<p><a class="uk-button uk-button-default uk-button-small" href="/admin/customers/show?id='.$duplicateCustomerId.'"><span uk-icon="link"></span> Bestehenden Kunden öffnen</a></p>' : '').'</div>';
}
if(!empty($_SESSION['customer_upload_error'])){ echo '<div class="uk-alert-danger" uk-alert>'.e((string)$_SESSION['customer_upload_error']).'</div>'; unset($_SESSION['customer_upload_error']); }
$customerFormName = trim((string)($customer['name'] ?? '')) ?: ($id ? 'Unternehmen #'.$id : 'Neues Unternehmen');
$customerFormNumber = trim((string)($customer['main_customer_number'] ?? ''));
echo '<form method="post" enctype="multipart/form-data" class="w-customer-edit-form" id="customerEditForm" data-customer-id="'.(int)$id.'">'.csrf_field().($newsletterDeliveryId>0?'<input type="hidden" name="newsletter_delivery_id" value="'.(int)$newsletterDeliveryId.'">':'');
echo '<div class="w-customer-edit-toolbar"><div class="w-customer-edit-context"><span class="w-customer-edit-kicker">'.($id ? 'Kundendaten bearbeiten' : 'Kunde anlegen').'</span><strong>'.e($customerFormName).'</strong><span>'.($customerFormNumber !== '' ? e($customerFormNumber) : 'Noch keine Kundennummer').'</span></div><div class="w-actions"><a class="uk-button uk-button-default" href="'.($id?'/admin/customers/show?id='.$id:'/admin/customers').'"><span uk-icon="arrow-left"></span> Abbrechen</a><button class="uk-button w-primary" type="submit"><span uk-icon="check"></span> Speichern</button></div></div>';
echo '<div class="w-customer-edit-source" id="customerEditSectionSource">';
$fieldGroups = [
    ['key'=>'master','title'=>'Stammdaten & Nummern','description'=>'Unternehmensbezeichnung und interne Hauptkundennummer.','icon'=>'database','fields'=>['main_customer_number'=>'Hauptkundennummer','name'=>'Kundenname *','legal_name'=>'Rechtlicher Name','name_addition'=>'Ergänzender Firmenname']],
    ['key'=>'address','title'=>'Hauptadresse & Kontakt','description'=>'Postanschrift und allgemeine Kommunikationsdaten.','icon'=>'location','fields'=>['street'=>'Straße','street_addition'=>'Straße 2. Zeile','zip'=>'PLZ','city'=>'Ort','country_code'=>'Land','region_id'=>'Bundesland / Region','email'=>'E-Mail','phone'=>'Telefon','website'=>'Website']],
];
foreach ($fieldGroups as $fieldGroup) {
    echo '<div class="uk-width-1-1 w-customer-edit-section-marker" data-section-key="'.e((string)$fieldGroup['key']).'" data-section-title="'.e((string)$fieldGroup['title']).'" data-section-description="'.e((string)$fieldGroup['description']).'" data-section-icon="'.e((string)$fieldGroup['icon']).'"><h3 class="w-section-title">'.e((string)$fieldGroup['title']).'</h3><div class="w-small w-muted">'.e((string)$fieldGroup['description']).'</div></div>';
    if ((string)$fieldGroup['key'] === 'master' && !$id) {
        echo '<div class="uk-width-1-1"><label>UID-Nummer</label><div class="uk-flex uk-flex-middle" style="gap:8px"><input class="uk-input" id="customerUidNumber" name="uid_number" value="'.e((string)($customer['uid_number'] ?? '')).'" placeholder="z. B. ATU12345678" autofocus'.(empty($customer['uid_absence_reason'])?' required':'').'><button class="uk-button uk-button-default" type="button" id="customerVatCheckBtn"><span uk-icon="search"></span> Prüfen</button></div><div id="customerUidSyntaxHint" class="w-small w-muted uk-margin-small-top"></div><div id="customerVatCheckResult" class="w-small w-muted uk-margin-small-top">UID eingeben und prüfen, um VIES-Daten mit den Stammdaten abzugleichen.</div></div>';
        require __DIR__.'/uid-absence.php';
    }
    foreach ($fieldGroup['fields'] as $name=>$label) {
        $value=str_starts_with($name,'system_')?($numbers[substr($name,7)] ?? ''):($customer[$name] ?? '');
        echo '<div class="uk-width-1-2@m"><label>'.e($label).'</label>';
        if($name==='country_code'){
            echo $countrySelectHtml;
        } elseif($name==='region_id'){
            echo $regionSelectHtml;
        } else {
            $required = ($name==='name') ? 'required' : '';
            $placeholder = (!$id && $name==='main_customer_number') ? 'placeholder="Automatisch, wenn leer"' : '';
            echo '<input class="uk-input" name="'.e($name).'" value="'.e((string)$value).'" '.$required.' '.$placeholder.'>';
            if(!$id && $name==='main_customer_number'){ echo '<div class="w-small w-muted">Wird bei leerem Feld automatisch aus dem Nummernkreis vergeben. Vorschau: <code>'.e($customerNumberPreview).'</code></div>'; }
        }
        echo '</div>';
    }
    if ((string)$fieldGroup['key'] === 'address') {
        if (!$id) { require __DIR__.'/address-duplicates.php'; }
        echo '<div class="uk-width-1-2@m"><label for="customerMainAddressDefaultDeliveryEquipment">Ausstattung Lieferung – Voreinstellung</label><select class="uk-select" id="customerMainAddressDefaultDeliveryEquipment" name="default_delivery_equipment">';
        foreach ([''=>'Keine Voreinstellung'] + \App\Services\PublicRequestFormatter::equipmentOptions() as $equipmentCode=>$equipmentLabel) {
            echo '<option value="'.e((string)$equipmentCode).'"'.selected((string)($customer['default_delivery_equipment'] ?? ''),(string)$equipmentCode).'>'.e((string)$equipmentLabel).'</option>';
        }
        echo '</select><div class="w-small w-muted uk-margin-small-top">Voreinstellung für Lieferungen an die Hauptadresse.</div></div>';
        echo '<div class="uk-width-1-1"><label>Ladezeiten je Werktag – Hauptadresse</label><div class="w-small w-muted uk-margin-small-bottom">Pro Werktag können mehrere Zeitfenster hinterlegt werden. Diese werden im Bestellformular passend zum gewählten Datum angeboten.</div>'.\App\Views\LoadingScheduleRenderer::editor((string)($customer['default_loading_schedule_json'] ?? ''),(string)($customer['default_loading_time_from'] ?? ''),(string)($customer['default_loading_time_to'] ?? '')).'<input type="hidden" name="default_loading_time_from" value="'.e((string)($customer['default_loading_time_from'] ?? '')).'"><input type="hidden" name="default_loading_time_to" value="'.e((string)($customer['default_loading_time_to'] ?? '')).'"></div>';
    }
}
$companyRegisterNumber = \App\Services\CustomerProfileService::registerNumber($customer['company_register_number'] ?? '');
$zvrNumber = \App\Services\CustomerProfileService::zvrNumber($customer['zvr_number'] ?? '');
$zvrSearchUrl = 'https://citizen.bmi.gv.at/at.gv.bmi.fnsweb-p/zvn/public/Registerauszug';
$registerDescription = $id ? 'UID, Firmenbuch und Vereinsregister zentral prüfen und pflegen.' : 'Firmenbuch und Vereinsregister zentral prüfen und pflegen.';
echo '<div class="uk-width-1-1 w-customer-edit-section-marker" data-section-key="register" data-section-title="Register & Identifikation" data-section-description="'.e($registerDescription).'" data-section-icon="search"><h3 class="w-section-title">Register & Identifikation</h3><div class="w-small w-muted">'.e($registerDescription).'</div></div>';
echo '<div class="uk-width-1-1"><div class="uk-grid-small" uk-grid>';
if ($id) { echo '<div class="uk-width-1-2@m"><label>UID-Nummer</label><div class="uk-flex uk-flex-middle" style="gap:8px"><input class="uk-input" id="customerUidNumber" name="uid_number" value="'.e((string)($customer['uid_number'] ?? '')).'" placeholder="z. B. ATU12345678"><button class="uk-button uk-button-default" type="button" id="customerVatCheckBtn"><span uk-icon="search"></span> Prüfen</button></div><div id="customerUidSyntaxHint" class="w-small w-muted uk-margin-small-top"></div></div>'; }
if ($id) { require __DIR__.'/uid-absence.php'; }
echo '<div class="uk-width-1-2@m"><label>Firmenbuchnummer</label><input class="uk-input" name="company_register_number" value="'.e($companyRegisterNumber).'" placeholder="z. B. 123456a"><div class="w-small w-muted uk-margin-small-top">Wird für den OpenFirmenbuch-Link als <code>fnr</code> übergeben.</div></div>';
echo '<div class="uk-width-1-2@m"><label>ZVR-Zahl / Vereinsregisternummer</label><div class="uk-flex uk-flex-middle" style="gap:8px"><input class="uk-input" name="zvr_number" value="'.e($zvrNumber).'" placeholder="z. B. 123456789"><button class="uk-button uk-button-default" type="button" id="customerZvrSearchBtn" data-zvr-url="'.e($zvrSearchUrl).'"><span uk-icon="search"></span> Verein suchen</button></div><div class="w-small w-muted uk-margin-small-top">Für Vereine verpflichtend. Der Button kopiert Name und Ort als Suchtext und öffnet die offizielle ZVR-Abfrage.</div></div>';
if ($id) { echo '<div class="uk-width-1-1"><div id="customerVatCheckResult" class="w-small w-muted">UID eingeben und prüfen, um VIES-Daten mit den Stammdaten abzugleichen.</div></div>'; }
echo '</div></div>';
$industryOptions = \App\Services\CustomerProfileService::industries();
$selectedIndustry = trim((string)($customer['industry'] ?? ''));
echo '<div class="uk-width-1-1 w-customer-edit-section-marker" data-section-key="profile" data-section-title="Unternehmensprofil & Finanzen" data-section-description="Branche, allgemeine Informationen und dokumentierte Finanzdaten." data-section-icon="info"><h3 class="w-section-title">Unternehmensprofil & Finanzen</h3><div class="w-small w-muted">Branche, allgemeine Informationen und dokumentierte Finanzdaten.</div></div>';
echo '<div class="uk-width-1-2@m"><label>Branche</label><input class="uk-input" name="industry" id="customerIndustrySelect" list="customerIndustryOptions" value="'.e($selectedIndustry).'" placeholder="Branche auswählen oder eintragen"><datalist id="customerIndustryOptions">';
foreach ($industryOptions as $industryValue=>$industryLabel) { if ($industryValue !== '') { echo '<option value="'.e($industryValue).'">'.e($industryLabel).'</option>'; } }
echo '</datalist><div class="w-small w-muted uk-margin-small-top">Vorschlagsliste mit freier Eingabe für zusätzliche Branchen.</div></div>';
echo '<div class="uk-width-1-2@m"><label>BMD-Debitorennummer</label><input class="uk-input" name="bmd_debitor_number" value="'.e((string)($customer['bmd_debitor_number'] ?? '')).'" placeholder="BMD Kto-Nr."><div class="w-small w-muted uk-margin-small-top">Wird beim BMD-Import aus der BMD-Kto-Nr. übernommen.</div></div>';
echo '<div class="uk-width-1-2@m"><label>Finanzdaten Quelle</label><input class="uk-input" name="financial_data_source" value="'.e((string)($customer['financial_data_source'] ?? '')).'" placeholder="z. B. OpenFirmenbuch.at, Jahresabschluss, manuell"><div class="w-small w-muted uk-margin-small-top">Letzte Aktualisierung: '.(!empty($customer['financial_data_updated_at']) ? e(date('d.m.Y H:i', strtotime((string)$customer['financial_data_updated_at']))) : 'noch nicht dokumentiert').'</div></div>';
echo '<div class="uk-width-1-1"><label>Allgemeine Infos</label><textarea class="uk-textarea" name="general_info" rows="4" placeholder="Geschäftsmodell, Standorte, Besonderheiten, Ansprechpartner-Hinweise">'.e(\App\Services\CustomerProfileService::plainText($customer['general_info'] ?? '')).'</textarea></div>';
$openFirmenbuchUrl = $companyRegisterNumber !== '' ? 'https://openfirmenbuch.at/company/?fnr='.rawurlencode($companyRegisterNumber) : '';
echo '<div class="uk-width-1-1"><label>Finanzdaten</label><textarea class="uk-textarea" name="financial_data" rows="5" placeholder="Umsatz, Bilanzsumme, Mitarbeiter, Eigenkapital, Bonitätshinweise, Quelle und Jahr">'.e(\App\Services\CustomerProfileService::plainText($customer['financial_data'] ?? '')).'</textarea><div class="uk-margin-small-top">'.($openFirmenbuchUrl !== '' ? '<a class="uk-button uk-button-default uk-button-small" href="'.e($openFirmenbuchUrl).'" target="_blank" rel="noopener"><span uk-icon="search"></span> OpenFirmenbuch öffnen</a> ' : '<button class="uk-button uk-button-default uk-button-small" type="button" disabled><span uk-icon="search"></span> OpenFirmenbuch öffnen</button> ').'<span class="w-small w-muted">Für den Link muss die Firmenbuchnummer gespeichert sein. Automatischer Import ist vorbereitet, aber noch nicht an eine externe Schnittstelle angebunden.</span></div></div>';
echo '<div class="uk-width-1-1 w-customer-edit-section-marker" data-section-key="payment-terms" data-section-title="Zahlungsbedingungen" data-section-description="Netto-Zahlungsziel, Fakturenlauf und mehrstufige Skontoregeln." data-section-icon="credit-card"><h3 class="w-section-title">Zahlungsbedingungen</h3><div class="w-small w-muted">Netto-Zahlungsziel, Fakturenlauf und mehrstufige Skontoregeln.</div></div>';
echo '<div class="uk-width-1-4@m"><label>Netto-Zahlungsziel</label><div class="uk-inline uk-width-1-1"><span class="uk-form-icon uk-form-icon-flip w-muted">Tage</span><input class="uk-input" type="number" min="0" max="3650" step="1" name="payment_terms_days" value="'.e((string)($customer['payment_terms_days'] ?? '')).'" placeholder="z. B. 30"></div><div class="w-small w-muted uk-margin-small-top">Fälligkeit ohne Abzug.</div></div>';
echo '<div class="uk-width-1-4@m"><label>Fakturenlauf (Tage)</label><div class="uk-inline uk-width-1-1"><span class="uk-form-icon uk-form-icon-flip w-muted">Tage</span><input class="uk-input" inputmode="numeric" name="invoice_cycle" value="'.e((string)($customer['invoice_cycle'] ?? '')).'" placeholder="z. B. 30"></div><div class="w-small w-muted uk-margin-small-top">Abstand zwischen Fakturenläufen.</div></div>';
echo '<div class="uk-width-1-1"><div class="w-soft uk-padding-small"><div class="uk-flex uk-flex-between uk-flex-middle uk-flex-wrap" style="gap:10px"><div><label class="uk-margin-remove">Skontostaffel</label><div class="w-small w-muted">Optional mehrere Stufen, z. B. 2 % in 10 Tagen und 1 % in 20 Tagen.</div></div><button class="uk-button uk-button-default uk-button-small" type="button" id="customerPaymentDiscountAdd"><span uk-icon="plus"></span> Skontostufe</button></div><div id="customerPaymentDiscountTiers" class="uk-margin-small-top">';
foreach ($paymentDiscountTiers as $paymentDiscountTier) {
    $paymentDiscountPercentValue = $paymentDiscountTier['discount_percent'] ?? '';
    if (is_float($paymentDiscountPercentValue) || is_int($paymentDiscountPercentValue)) { $paymentDiscountPercentValue = number_format((float)$paymentDiscountPercentValue, 2, '.', ''); }
    echo '<div class="uk-grid-small uk-flex-middle w-payment-discount-row uk-margin-small-top" uk-grid><div class="uk-width-expand@m"><label class="w-small">Skonto</label><div class="uk-inline uk-width-1-1"><span class="uk-form-icon uk-form-icon-flip w-muted">%</span><input class="uk-input" type="text" inputmode="decimal" pattern="[0-9]+([.,][0-9]{1,2})?" name="payment_discount_percent[]" value="'.e((string)$paymentDiscountPercentValue).'" placeholder="z. B. 2"></div></div><div class="uk-width-expand@m"><label class="w-small">bei Zahlung innerhalb</label><div class="uk-inline uk-width-1-1"><span class="uk-form-icon uk-form-icon-flip w-muted">Tage</span><input class="uk-input" type="number" min="0" max="3650" step="1" name="payment_discount_days[]" value="'.e((string)($paymentDiscountTier['days'] ?? '')).'" placeholder="z. B. 10"></div></div><div class="uk-width-auto@m"><button class="uk-button uk-button-default w-payment-discount-remove" type="button" aria-label="Skontostufe entfernen" title="Skontostufe entfernen"><span uk-icon="trash"></span></button></div></div>';
}
echo '</div></div></div>';
echo <<<'HTML'
<script id="w-customer-payment-discounts-js">
(function(){
  var list=document.getElementById('customerPaymentDiscountTiers');
  var add=document.getElementById('customerPaymentDiscountAdd');
  if(!list||!add){return;}
  function row(){
var item=document.createElement('div');
item.className='uk-grid-small uk-flex-middle w-payment-discount-row uk-margin-small-top';
item.setAttribute('uk-grid','');
item.innerHTML='<div class="uk-width-expand@m"><label class="w-small">Skonto</label><div class="uk-inline uk-width-1-1"><span class="uk-form-icon uk-form-icon-flip w-muted">%</span><input class="uk-input" type="text" inputmode="decimal" pattern="[0-9]+([.,][0-9]{1,2})?" name="payment_discount_percent[]" placeholder="z. B. 2"></div></div><div class="uk-width-expand@m"><label class="w-small">bei Zahlung innerhalb</label><div class="uk-inline uk-width-1-1"><span class="uk-form-icon uk-form-icon-flip w-muted">Tage</span><input class="uk-input" type="number" min="0" max="3650" step="1" name="payment_discount_days[]" placeholder="z. B. 10"></div></div><div class="uk-width-auto@m"><button class="uk-button uk-button-default w-payment-discount-remove" type="button" aria-label="Skontostufe entfernen" title="Skontostufe entfernen"><span uk-icon="trash"></span></button></div>';
return item;
  }
  add.addEventListener('click',function(){
if(list.querySelectorAll('.w-payment-discount-row').length>=10){return;}
list.appendChild(row());
if(window.UIkit&&typeof window.UIkit.update==='function'){window.UIkit.update(list);}
  });
  list.addEventListener('click',function(event){
var button=event.target.closest('.w-payment-discount-remove');
if(button){button.closest('.w-payment-discount-row').remove();}
  });
})();
</script>
HTML;
echo \App\Views\CountryRegionRenderer::script();
echo '<div class="uk-width-1-1 w-customer-edit-section-marker" data-section-key="logistics-portals" data-section-title="Logistikportale" data-section-description="Kunden- und Adressnummern aus Translogica und Shipping.net." data-section-icon="link"><h3 class="w-section-title">Logistikportale</h3><div class="w-small w-muted">Zentrale Zuordnungsnummern des Unternehmens für Translogica und Shipping.net.</div></div>';
echo '<div class="uk-width-1-2@m"><label>SN-Kundennummer</label><input class="uk-input" name="shippingnet_customer_number" value="'.e((string)($shippingnetMain['source_customer_number'] ?? '')).'" placeholder="Shipping.net-Kundennummer der Hauptadresse"><div class="w-small w-muted">Eindeutiger Umsatzschlüssel; darf nur bei einer Adresse aktiv sein.</div></div>';
echo '<div class="uk-width-1-2@m"><label>SN-Adressnummer</label><input class="uk-input" name="shippingnet_address_number" value="'.e((string)($shippingnetMain['external_address_id'] ?? '')).'" placeholder="Nur zur Information"><div class="w-small w-muted">Keine automatische Zuordnungswirkung.</div></div>';
echo '<div class="uk-width-1-2@m"><label>TL-Kundennummer</label><input class="uk-input" name="system_TL" value="'.e((string)($numbers['TL'] ?? '')).'" placeholder="Translogica-Kundennummer der Hauptadresse"><div class="w-small w-muted">Eindeutiger Umsatzschlüssel; darf nur bei einer Adresse aktiv sein.</div></div>';
echo '<div class="uk-width-1-2@m"><label>TL-Adressnummer</label><input class="uk-input" name="translogica_address_number" value="'.e((string)($translogicaMain['external_address_id'] ?? '')).'" placeholder="Translogica-Adressnummer der Hauptadresse"><div class="w-small w-muted">Adressnummer der Hauptadresse in Translogica.</div></div>';


$parentCompanyId = (int)($customer['parent_customer_id'] ?? 0);
$parentCompanyDisplay = $parentCompany ? trim((string)$parentCompany['name'].(\App\Views\CustomerHierarchyRenderer::meta($parentCompany) !== '' ? ' · '.\App\Views\CustomerHierarchyRenderer::meta($parentCompany) : '')) : '';
echo '<div class="uk-width-1-1 w-customer-edit-section-marker" id="customer-company-hierarchy" data-section-key="relationships" data-section-title="Unternehmensstruktur" data-section-description="Muttergesellschaft und daraus abgeleitete Konzernbeziehungen." data-section-icon="git-branch"><h3 class="w-section-title">Unternehmensstruktur</h3><div class="w-small w-muted">Nur die direkte Muttergesellschaft wird gespeichert. Tochter-, Schwester- und weitere Konzernbeziehungen werden automatisch daraus ermittelt.</div></div>';
echo '<div class="uk-width-1-1" style="position:relative"><label for="customerParentCompanySearch">Übergeordnete Gesellschaft / Muttergesellschaft</label><div class="uk-inline uk-width-1-1"><span class="uk-form-icon" uk-icon="icon: search"></span><input class="uk-input" id="customerParentCompanySearch" type="search" autocomplete="off" placeholder="Unternehmen, Kundennummer oder Ort suchen" value="'.e($parentCompanyDisplay).'"><input type="hidden" name="parent_customer_id" id="customerParentCompanyId" value="'.($parentCompanyId > 0 ? $parentCompanyId : '').'"><button class="uk-form-icon uk-form-icon-flip" type="button" id="customerParentCompanyClear" uk-icon="icon: close" aria-label="Zuordnung entfernen" title="Zuordnung entfernen"></button></div><div id="customerParentCompanyResults" class="uk-card uk-card-default uk-card-body uk-padding-small" style="display:none;position:absolute;z-index:1100;max-height:280px;overflow:auto;left:0;right:0;box-shadow:0 12px 35px rgba(17,20,41,.18)"></div><div id="customerParentCompanyHint" class="w-small w-muted uk-margin-small-top">'.($parentCompany ? 'Aktuell zugeordnet: <a href="/admin/customers/show?id='.(int)$parentCompany['id'].'">'.e((string)$parentCompany['name']).'</a>' : 'Keine Muttergesellschaft zugeordnet. Das Unternehmen ist damit eigenständig oder eine Konzernobergesellschaft.').'</div></div>';
echo '<script id="w-customer-company-hierarchy-v1332">
(function(){
  var input=document.getElementById("customerParentCompanySearch"), hidden=document.getElementById("customerParentCompanyId"), results=document.getElementById("customerParentCompanyResults"), clear=document.getElementById("customerParentCompanyClear"), hint=document.getElementById("customerParentCompanyHint");
  if(!input||!hidden||!results){return;}
  var timer=null, controller=null, selectedLabel=input.value;
  function esc(v){return String(v||"").replace(/[&<>"]/g,function(c){if(c==="&"){return "&amp;";}if(c==="<"){return "&lt;";}if(c===">"){return "&gt;";}return "&quot;";});}
  function close(){results.style.display="none";results.innerHTML="";}
  function choose(item){hidden.value=String(item.id||"");input.value=item.display||item.name||"";selectedLabel=input.value;close();if(hint){hint.innerHTML="Ausgewählt: <strong>"+esc(item.name||"")+"</strong>"+(item.subline?" · "+esc(item.subline):"");}input.dispatchEvent(new Event("change",{bubbles:true}));}
  function search(){var q=input.value.trim();if(q===selectedLabel&&hidden.value){close();return;}hidden.value="";if(hint){hint.textContent="Noch keine Muttergesellschaft ausgewählt.";}if(q.length<2){close();return;}if(controller){controller.abort();}controller=new AbortController();results.style.display="block";results.innerHTML="<div class=\"w-small w-muted\">Gesellschaften werden gesucht …</div>";var url="/admin/customers/search?q="+encodeURIComponent(q)+"&exclude_id='.(int)$id.'";fetch(url,{credentials:"same-origin",headers:{Accept:"application/json"},signal:controller.signal}).then(function(r){if(!r.ok){throw new Error("HTTP "+r.status);}return r.json();}).then(function(data){var items=data&&data.ok&&Array.isArray(data.items)?data.items:[];if(!items.length){results.innerHTML="<div class=\"w-small w-muted\">Keine passende Gesellschaft gefunden.</div>";return;}results.innerHTML="";items.forEach(function(item){var btn=document.createElement("button");btn.type="button";btn.className="uk-button uk-button-text uk-width-1-1 uk-text-left";btn.style.cssText="display:block;padding:9px 4px;border-bottom:1px solid #eef0f3;text-transform:none";btn.innerHTML="<strong>"+esc(item.name||"")+"</strong><div class=\"w-small w-muted\">"+esc(item.subline||"Unternehmen")+"</div>";btn.addEventListener("click",function(){choose(item);});results.appendChild(btn);});}).catch(function(err){if(err.name==="AbortError"){return;}results.innerHTML="<div class=\"uk-text-danger w-small\">Gesellschaftssuche fehlgeschlagen.</div>";});}
  input.addEventListener("input",function(){if(input.value!==selectedLabel){hidden.value="";}if(timer){clearTimeout(timer);}timer=setTimeout(search,220);});
  input.addEventListener("focus",function(){if(input.value.trim().length>=2&&input.value!==selectedLabel){search();}});
  if(clear){clear.addEventListener("click",function(){hidden.value="";input.value="";selectedLabel="";close();if(hint){hint.textContent="Keine Muttergesellschaft zugeordnet.";}input.focus();});}
  document.addEventListener("click",function(ev){if(!results.contains(ev.target)&&ev.target!==input){close();}});
  var form=input.closest("form");
  if(form){form.addEventListener("submit",function(ev){if(input.value.trim()!==""&&!hidden.value){ev.preventDefault();input.setCustomValidity("Bitte die Muttergesellschaft aus dem Suchergebnis auswählen oder das Feld vollständig leeren.");input.reportValidity();input.focus();}else{input.setCustomValidity("");}});}
})();
</script>';

    echo '<script id="wenzel-zvr-search-v1347">
(function(){
  var btn=document.getElementById("customerZvrSearchBtn");
  if(!btn){return;}
  function field(name){return document.getElementsByName(name)[0]||null;}
  function value(name){var el=field(name);return el?String(el.value||"").trim():"";}
  function copyText(text){
if(!text){return;}
if(navigator.clipboard&&window.isSecureContext){navigator.clipboard.writeText(text).catch(function(){});}
else {
  var ta=document.createElement("textarea");
  ta.value=text;ta.style.position="fixed";ta.style.left="-9999px";
  document.body.appendChild(ta);ta.focus();ta.select();
  try{document.execCommand("copy");}catch(e){}
  document.body.removeChild(ta);
}
  }
  btn.addEventListener("click",function(){
var searchText=[value("name"), value("city")].filter(Boolean).join(" ");
copyText(searchText);
if(window.UIkit&&UIkit.notification){UIkit.notification({message:"Vereinsname/Ort in die Zwischenablage kopiert.",status:"primary",timeout:2200});}
window.open(btn.getAttribute("data-zvr-url"),"_blank","noopener");
  });
})();
</script>';

    echo '<script id="wenzel-uid-syntax-check-v1433">
(function(){
  var uid=document.getElementById("customerUidNumber");
  var hint=document.getElementById("customerUidSyntaxHint");
  var form=uid?uid.closest("form"):null;
  function countryField(){return document.getElementsByName("country_code")[0]||null;}
  function normalize(value,fallbackCountry){
var raw=String(value||"").toUpperCase().replace(/[^A-Z0-9]/g,"");
var country=raw.slice(0,2), number=raw.slice(2);
if(!/^[A-Z]{2}$/.test(country)){country=String(fallbackCountry||"").toUpperCase().replace(/[^A-Z]/g,"").slice(0,2);number=raw;}
if(country==="GR"){country="EL";} if(country==="UK"){country="GB";}
return {country:country, number:number, display:(country||"")+number};
  }
  function sumDigits(n){return Math.floor(n/10)+(n%10);}
  function check(value,fallbackCountry){
if(!String(value||"").trim()){return {valid:true, empty:true, message:""};}
var n=normalize(value,fallbackCountry), c=n.country, v=n.number;
if(!/^[A-Z]{2}$/.test(c)||!v){return {valid:false, display:n.display, message:"UID-Nummer enthält kein gültiges Länderkennzeichen."};}
var patterns={AT:/^U\d{8}$/,BE:/^0?\d{9}$/,BG:/^\d{9,10}$/,CY:/^\d{8}[A-Z]$/,CZ:/^\d{8,10}$/,DE:/^\d{9}$/,DK:/^\d{8}$/,EE:/^\d{9}$/,ES:/^[A-Z0-9]\d{7}[A-Z0-9]$/,FI:/^\d{8}$/,FR:/^[A-Z0-9]{2}\d{9}$/,EL:/^\d{9}$/,HR:/^\d{11}$/,HU:/^\d{8}$/,IE:/^[A-Z0-9]{7,9}$/,IT:/^\d{11}$/,LT:/^(?:\d{9}|\d{12})$/,LU:/^\d{8}$/,LV:/^\d{11}$/,MT:/^\d{8}$/,NL:/^\d{9}B\d{2}$/,PL:/^\d{10}$/,PT:/^\d{9}$/,RO:/^\d{2,10}$/,SE:/^\d{12}$/,SI:/^\d{8}$/,SK:/^\d{10}$/,GB:/^(?:\d{9}|\d{12}|GD\d{3}|HA\d{3})$/,XI:/^(?:\d{9}|\d{12})$/,CH:/^E\d{9}(?:MWST|TVA|IVA)?$/};
if(patterns[c]&&!patterns[c].test(v)){return {valid:false, display:n.display, message:"UID-Nummer entspricht nicht dem erwarteten Format für "+c+"."};}
var ok=null, m, d, i, s;
if(c==="AT"&&(m=v.match(/^U(\d{8})$/))){
  d=m[1].split("").map(Number); s=0; for(i=0;i<7;i++){s+=sumDigits(d[i]*(i%2===1?2:1));} ok=((10-((s+4)%10))%10)===d[7];
} else if(c==="DE"&&/^\d{9}$/.test(v)){
  d=v.split("").map(Number); var product=10; for(i=0;i<8;i++){s=(d[i]+product)%10;if(s===0){s=10;}product=(2*s)%11;} ok=((11-product)%10)===d[8];
} else if(c==="NL"&&(m=v.match(/^(\d{9})B\d{2}$/))){
  d=m[1].split("").map(Number); s=0; for(i=0;i<8;i++){s+=d[i]*(9-i);} var chk=s%11; ok=chk<10&&chk===d[8];
}
if(ok===false){return {valid:false, display:n.display, message:"UID-Nummer kann formal nicht stimmen: Prüfziffer ist ungültig."};}
return {valid:true, display:n.display, message:ok===true?"UID-Nummer ist formal plausibel.":"UID-Format ist plausibel."};
  }
  function render(){
if(!uid||!hint){return {valid:true};}
var c=countryField(), result=check(uid.value,c?c.value:"");
uid.classList.toggle("uk-form-danger", result.valid===false);
if(!String(uid.value||"").trim()){hint.className="w-small w-muted uk-margin-small-top";hint.textContent="";return result;}
hint.className="w-small uk-margin-small-top "+(result.valid?"uk-text-success":"uk-text-danger");
hint.textContent=result.message;
return result;
  }
  if(uid){uid.addEventListener("input",render);uid.addEventListener("change",render);}
  var country=countryField(); if(country){country.addEventListener("change",render);}
  if(form){form.addEventListener("submit",function(ev){var r=render();if(r.valid===false&&!window.confirm(r.message+" Trotzdem speichern?")){ev.preventDefault();uid.focus();}});}
  render();
})();
</script>';

    echo '<script id="wenzel-vies-check-v1325">
window.wenzelCustomerVatCheck = function(){
  if (window.wenzelCustomerVatCheckRunning) { return false; }
  window.wenzelCustomerVatCheckRunning = true;
  var btn = document.getElementById("customerVatCheckBtn");
  var uid = document.getElementById("customerUidNumber");
  var result = document.getElementById("customerVatCheckResult");
  if(!btn || !uid || !result){
alert("UID-Prüfung nicht initialisiert: Formularfelder nicht gefunden.");
window.wenzelCustomerVatCheckRunning = false;
return false;
  }

  function esc(value){
return String(value || "").replace(/[&<>"]/g, function(c){
  return {"&":"&amp;","<":"&lt;",">":"&gt;","\"":"&quot;"}[c] || c;
});
  }
  function field(name){ return document.getElementsByName(name)[0] || null; }
  function setField(name, value, overwrite){
var el = field(name);
if(!el){ return; }
var v = String(value || "").trim();
if(v === ""){ return; }
if(overwrite || String(el.value || "").trim() === ""){
  el.value = v;
  el.dispatchEvent(new Event("input", {bubbles:true}));
  el.dispatchEvent(new Event("change", {bubbles:true}));
}
  }

  var countryEl = field("country_code");
  var country = countryEl ? countryEl.value : "";
  var body = new URLSearchParams();
  body.set("_csrf", "'.e(csrf_token()).'");
  body.set("uid_number", uid.value || "");
  body.set("country_code", country || "");
  body.set("customer_id", "'.(int)$id.'");
  ["name","legal_name","street","zip","city"].forEach(function(fieldName){
var el = field(fieldName);
body.set(fieldName, el ? el.value : "");
if(fieldName === "name"){ body.set("customer_name", el ? el.value : ""); }
  });

  result.className = "w-small uk-margin-small-top";
  result.innerHTML = "<div class=\"uk-alert-primary\" uk-alert>Firmendaten werden über VIES übernommen …</div>";
  btn.disabled = true;

  fetch("/admin/customers/check-vat", {
method: "POST",
credentials: "same-origin",
headers: {"Content-Type":"application/x-www-form-urlencoded; charset=UTF-8", "Accept":"application/json", "X-Requested-With":"XMLHttpRequest"},
body: body.toString()
  })
  .then(function(response){
return response.text().then(function(text){
  try { return JSON.parse(text); }
  catch(e) { throw new Error("Endpoint liefert keine JSON-Antwort. HTTP " + response.status + ": " + text.substring(0, 220)); }
});
  })
  .then(function(data){
window.wenzelCustomerVatCheckRunning = false;
btn.disabled = false;
if(data.duplicate && data.duplicate_customer){
  var dc = data.duplicate_customer || {};
  var duplicateUid = data.uid || dc.uid_normalized || uid.value;
  var dupHtml = "<div class=\"uk-alert-danger\" uk-alert><strong>UID bereits vorhanden.</strong>";
  dupHtml += "<p>Die UID <code>" + esc(duplicateUid) + "</code> ist bereits beim Kunden <strong>" + esc(dc.name || (dc.id ? ("ID " + dc.id) : "bestehender Kunde")) + "</strong> gespeichert.";
  if(dc.main_customer_number){ dupHtml += " <span class=\"w-small w-muted\">(" + esc(dc.main_customer_number) + ")</span>"; }
  dupHtml += "</p><p>Firmendaten wurden nicht übernommen, damit kein Dubletten-Kunde entsteht.</p>";
  if(dc.url){ dupHtml += "<p><a class=\"uk-button uk-button-default uk-button-small\" href=\"" + esc(dc.url) + "\"><span uk-icon=\"link\"></span> Bestehenden Kunden öffnen</a></p>"; }
  dupHtml += "</div>";
  result.innerHTML = dupHtml;
  if(window.UIkit && UIkit.notification){ UIkit.notification({message:"UID bereits vorhanden. Bestehenden Kunden öffnen statt neu anlegen.", status:"danger"}); }
  return;
}

if(!(data.ok && data.valid)){
  var cls = data.ok ? "uk-alert-danger" : "uk-alert-warning";
  result.innerHTML = "<div class=\"" + cls + "\" uk-alert><strong>" + esc(data.message || "Keine gültigen Firmendaten gefunden.") + "</strong></div>";
  return;
}

var parsed = data.parsed_address || {};
var nameAvailable = data.name_available === true && String(data.name || "").trim() !== "";
var addressAvailable = data.address_available === true && String(data.address || "").trim() !== "";
var companyDataAvailable = nameAvailable || addressAvailable;

setField("uid_number", data.uid || data.normalized && data.normalized.display || uid.value, true);
setField("country_code", data.country_code || parsed.country_code || "", true);
if(nameAvailable){
  setField("name", data.name || "", true);
  setField("legal_name", data.name || "", false);
}
if(addressAvailable){
  setField("street", parsed.street || "", true);
  setField("zip", parsed.zip || "", true);
  setField("city", parsed.city || "", true);
}

var headline = companyDataAvailable
  ? "UID gültig – verfügbare Firmendaten übernommen."
  : "UID laut VIES gültig.";
var html = "<div class=\"uk-alert-success\" uk-alert><strong>" + esc(headline) + "</strong>";
if(data.uid){ html += "<br>UID: <code>" + esc(data.uid) + "</code>"; }
html += nameAvailable ? "<br>Name: " + esc(data.name) : "<br>Name: <span class=\"w-muted\">nicht von VIES bereitgestellt</span>";
html += addressAvailable ? "<br>Adresse: " + esc(String(data.address).replace(/\n/g, ", ")) : "<br>Adresse: <span class=\"w-muted\">nicht von VIES bereitgestellt</span>";
if(addressAvailable && (parsed.street || parsed.zip || parsed.city)){
  html += "<br><span class=\"w-small\">Übernommen: " + esc([parsed.street, [parsed.zip, parsed.city].filter(Boolean).join(" "), data.country_code || parsed.country_code].filter(Boolean).join(", ")) + "</span>";
}
if(!companyDataAvailable){
  html += "<br><span class=\"w-small\">Die vorhandenen Kundenfelder wurden nicht verändert. Firmendaten bitte manuell erfassen.</span>";
}
if(data.request_date_display || data.request_date){ html += "<br>Prüfdatum: " + esc(data.request_date_display || data.request_date); }
html += "</div>";
result.innerHTML = html;
if(window.UIkit && UIkit.notification){
  UIkit.notification({message: companyDataAvailable ? "UID geprüft und verfügbare Firmendaten übernommen." : "UID gültig; VIES stellt keine Firmenstammdaten bereit.", status: companyDataAvailable ? "success" : "warning"});
}
  })
  .catch(function(error){
window.wenzelCustomerVatCheckRunning = false;
btn.disabled = false;
result.innerHTML = "<div class=\"uk-alert-danger\" uk-alert>Firmendaten konnten nicht geladen werden.<br><span class=\"w-small\">" + esc(error && error.message ? error.message : "Unbekannter Fehler") + "</span></div>";
  });

  return false;
};

(function(){
  function init(){
var btn = document.getElementById("customerVatCheckBtn");
var result = document.getElementById("customerVatCheckResult");
if(btn){
  btn.addEventListener("click", function(ev){
    ev.preventDefault();
    window.wenzelCustomerVatCheck();
  });
}
if(result && result.textContent.indexOf("VIES") !== -1){
  result.innerHTML = "UID eingeben und Firmendaten aus EU-VIES übernehmen. <span class=\"w-muted\">(v1325 aktiv)</span>";
}
  }
  if(document.readyState === "loading"){ document.addEventListener("DOMContentLoaded", init); }
  else { init(); }
})();
</script>';
$logoPreview = (!empty($customer['customer_logo_path']) && $id) ? '<div class="uk-margin-small-top"><img src="'.e(\App\Services\StoredAssetService::customerLogoUrl($id)).'" alt="Kundenlogo" style="max-width:220px;max-height:90px;object-fit:contain;border:1px solid #e5e5e5;background:#fff;padding:8px;border-radius:8px"></div><label class="uk-display-block uk-margin-small-top"><input class="uk-checkbox" type="checkbox" name="remove_customer_logo" value="1"> Kundenlogo entfernen</label>' : '<div class="w-small w-muted">Noch kein Kundenlogo hinterlegt.</div>';
echo '<div class="uk-width-1-1 w-customer-edit-section-marker" data-section-key="offers" data-section-title="Angebote & Darstellung" data-section-description="Kundenlogo und Standard-Zuständigkeiten für neue Angebote." data-section-icon="file-text"><h3 class="w-section-title">Angebote & Darstellung</h3><div class="w-small w-muted">Kundenlogo und Standard-Zuständigkeiten für neue Angebote.</div></div>';
echo '<div class="uk-width-1-1"><label>Kundenlogo für Deckseite</label><input class="uk-input" type="file" name="customer_logo_file" accept=".jpg,.jpeg,.png,.webp,.svg,image/*"><div class="w-small w-muted">Wird auf der Angebots-Deckseite rechts ausgerichtet ca. 10 cm von oben platziert. Erlaubt: JPG, PNG, WEBP, SVG; maximal 5 MB.</div>'.$logoPreview.'</div>';
echo '<div class="uk-width-1-1"><h4 class="w-section-title uk-margin-remove-bottom">Standard-Zuständigkeit für Angebote</h4><div class="w-small w-muted uk-margin-small-bottom">Diese Ansprechpartner werden bei neuen Angeboten dieses Kunden automatisch als Innendienst und Außendienst vorbelegt.</div></div>';
echo '<div class="uk-width-1-2@m"><label>Innendienst Standard</label><select class="uk-select" name="default_processor_contact_id"><option value="0">Kein Standard-Innendienst</option>';
foreach (\App\Services\PersonNameService::forList($customerDefaultProcessorOptions) as $wc) { echo '<option value="'.(int)$wc['id'].'"'.selected((int)($customer['default_processor_contact_id'] ?? 0), (int)$wc['id']).'>'.e(\App\Services\OfferContactRoleService::optionLabel($wc)).'</option>'; }
echo '</select></div>';
$salesSelection = ($customer['default_sales_contact_id'] ?? null) === null ? '0' : (string)$customer['default_sales_contact_id'];
echo '<div class="uk-width-1-2@m"><label for="customerDefaultSales">Außendienst Standard'.(!$id ? ' *' : '').'</label><select class="uk-select" id="customerDefaultSales" name="default_sales_contact_id"'.(!$canManageSales?' disabled':'').(!$id?' required':'').'>';
if (!$id) { echo '<option value=""'.selected($salesSelection, '').'>Bitte wählen</option>'; }
echo '<option value="0"'.selected($salesSelection, '0').'>Kein Standard-Außendienst</option>';
foreach (\App\Services\PersonNameService::forList($customerDefaultSalesOptions) as $wc) { echo '<option value="'.(int)$wc['id'].'"'.selected((int)($customer['default_sales_contact_id'] ?? 0), (int)$wc['id']).'>'.e(\App\Services\OfferContactRoleService::optionLabel($wc)).'</option>'; }
echo '</select>'.(!$canManageSales && $id>0 ? '<div class="uk-margin-small-top"><a class="uk-button uk-button-text uk-button-small" href="/admin/sales-assignment-requests/create?entity_type=customer&amp;entity_id='.(int)$id.'">Änderung anfordern</a></div>' : '').'</div>';
$loadSecuringText = (string)($loadSecuringProfile['text'] ?? '');
$loadSecuringImages = (array)($loadSecuringProfile['images'] ?? []);
echo '<div class="uk-width-1-1 w-customer-edit-section-marker" id="customer-load-securing" data-section-key="load-securing" data-section-title="Ladungssicherung" data-section-description="Anforderungen mit Text und Bildern zentral beim Unternehmen hinterlegen." data-section-icon="image"><h3 class="w-section-title">Ladungssicherung</h3><div class="w-small w-muted">Diese Vorgabe kann in Angebote übernommen und bei Preisanfragen als Snapshot an die Disposition weitergegeben werden.</div></div>';
echo '<div class="uk-width-1-1"><label>Anforderungen an die Ladungssicherung</label><textarea class="uk-textarea" data-editorjs="off" name="load_securing_requirements" rows="7" placeholder="Erforderliche Zurrmittel, Kantenschutz, Antirutschmatten, Sperrbalken, besondere Abläufe …">'.e($loadSecuringText).'</textarea></div>';
echo '<div class="uk-width-1-1"><label>Bilder zur Ladungssicherung</label><input class="uk-input" type="file" name="load_securing_images[]" accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp" multiple><div class="w-small w-muted uk-margin-small-top">Mehrfachauswahl möglich. JPG, PNG oder WEBP, maximal 8 MB je Bild.</div>';
if ($loadSecuringImages) {
    echo '<div class="uk-grid-small uk-child-width-1-2@s uk-child-width-1-3@m uk-margin-small-top" uk-grid>';
    foreach ($loadSecuringImages as $loadSecuringImage) {
        $loadSecuringImageId = (int)($loadSecuringImage['id'] ?? 0);
        echo '<div><div class="uk-card uk-card-default uk-card-body uk-padding-small"><a href="/admin/load-securing/image?id='.$loadSecuringImageId.'" target="_blank" rel="noopener"><img src="/admin/load-securing/image?id='.$loadSecuringImageId.'" alt="'.e((string)($loadSecuringImage['original_name'] ?? 'Ladungssicherung')).'" style="width:100%;height:145px;object-fit:cover;border-radius:8px"></a><div class="w-small uk-margin-small-top" style="overflow:hidden;text-overflow:ellipsis;white-space:nowrap">'.e((string)($loadSecuringImage['original_name'] ?? 'Bild')).'</div><label class="w-small uk-display-block uk-margin-small-top"><input class="uk-checkbox" type="checkbox" name="remove_load_securing_image_ids[]" value="'.$loadSecuringImageId.'"> Bild beim Speichern entfernen</label></div></div>';
    }
    echo '</div>';
}
echo '</div>';
echo '<div class="uk-width-1-1 w-customer-edit-section-marker" data-section-key="status" data-section-title="Status & Notizen" data-section-description="Kundenstatus sowie interne und aus CAS übernommene Hinweise." data-section-icon="comment"><h3 class="w-section-title">Status & Notizen</h3><div class="w-small w-muted">Kundenstatus sowie interne und aus CAS übernommene Hinweise.</div></div>';
echo '<div class="uk-width-1-2@m"><label>Status</label><select class="uk-select" name="status"><option value="active"'.selected($customer['status'],'active').'>aktiv</option><option value="inactive"'.selected($customer['status'],'inactive').'>inaktiv</option><option value="blocked"'.selected($customer['status'],'blocked').'>gesperrt</option><option value="archived"'.selected($customer['status'],'archived').'>archiviert</option></select></div><div class="uk-width-1-1"><label>Interne Notiz</label><textarea class="uk-textarea" name="internal_note" rows="5">'.e($customer['internal_note'] ?? '').'</textarea></div><div class="uk-width-1-1"><label>Notizen CAS</label><textarea class="uk-textarea" name="cas_notes" rows="5">'.e(\App\Services\CustomerProfileService::casNotes($customer['cas_notes'] ?? '')).'</textarea><div class="w-small w-muted uk-margin-small-top">Wird aus ADDRESS0 <code>NOTES2</code> befüllt und getrennt von internen WeConnect-Notizen geführt.</div></div></div></form>';
echo <<<'HTML'
<style id="w-customer-edit-layout-v1454">
.w-customer-edit-form{display:grid;gap:16px}
.w-customer-edit-toolbar{display:flex;align-items:center;justify-content:space-between;gap:18px;padding:18px 20px;background:var(--w-dark,#111429);color:#fff;border-radius:18px;box-shadow:var(--w-shadow-soft);border-bottom:4px solid var(--w-primary,#82bc21)}
.w-customer-edit-context{display:grid;gap:2px;min-width:0}
.w-customer-edit-context strong{font-size:20px;line-height:1.25;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
.w-customer-edit-context>span:last-child{color:rgba(255,255,255,.7);font-size:13px}
.w-customer-edit-kicker{color:var(--w-primary,#82bc21);font-size:11px;font-weight:900;letter-spacing:.09em;text-transform:uppercase}
.w-customer-edit-toolbar .uk-button-default{background:#fff;border-color:#fff;color:var(--w-dark,#111429)}
.w-customer-edit-sections{display:grid;gap:12px}
.w-customer-edit-section{margin:0;background:#fff;border:1px solid var(--w-border,#e7e9ee);border-radius:16px;box-shadow:var(--w-shadow-soft);overflow:visible}
.w-customer-edit-section[open]{border-color:rgba(130,188,33,.48);box-shadow:0 12px 34px rgba(17,20,41,.08)}
.w-customer-edit-summary{display:grid;grid-template-columns:38px minmax(0,1fr) auto 20px;gap:12px;align-items:center;padding:16px 18px;cursor:pointer;list-style:none;user-select:none}
.w-customer-edit-summary::-webkit-details-marker{display:none}
.w-customer-edit-summary-icon{display:grid;place-items:center;width:38px;height:38px;border-radius:11px;background:rgba(130,188,33,.13);color:#436d08}
.w-customer-edit-summary-copy{display:grid;gap:2px;min-width:0}
.w-customer-edit-summary-copy strong{font-size:16px;color:var(--w-dark,#111429)}
.w-customer-edit-summary-copy span{font-size:12px;color:var(--w-muted,#687083);white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.w-customer-edit-field-count{padding:4px 8px;border-radius:999px;background:var(--w-soft,#f7f8fa);color:var(--w-muted,#687083);font-size:11px;font-weight:800}
.w-customer-edit-chevron{transition:transform .2s ease;color:var(--w-muted,#687083)}
.w-customer-edit-section[open] .w-customer-edit-chevron{transform:rotate(180deg)}
.w-customer-edit-section-body{padding:4px 20px 22px;border-top:1px solid var(--w-border,#e7e9ee)}
.w-customer-edit-section-body>div{margin-top:18px}
.w-customer-edit-section-body label{font-weight:750}
.w-customer-edit-footer{display:flex;justify-content:flex-end;gap:10px;margin-top:16px;padding:16px 18px;background:#fff;border:1px solid var(--w-border,#e7e9ee);border-radius:16px;box-shadow:var(--w-shadow-soft)}
.w-customer-edit-section-marker{padding:16px;background:#fff;border:1px solid var(--w-border,#e7e9ee);border-radius:14px;margin-bottom:12px}
@media(max-width:760px){
  .w-customer-edit-toolbar{align-items:flex-start;flex-direction:column;padding:16px}
  .w-customer-edit-toolbar .w-actions,.w-customer-edit-toolbar .uk-button{width:100%}
  .w-customer-edit-summary{grid-template-columns:34px minmax(0,1fr) 18px;padding:14px}
  .w-customer-edit-field-count{display:none}
  .w-customer-edit-summary-copy span{white-space:normal}
  .w-customer-edit-section-body{padding:2px 14px 18px}
  .w-customer-edit-footer{flex-direction:column-reverse}
  .w-customer-edit-footer .uk-button{width:100%}
}
</style>
<script id="w-customer-edit-layout-js-v1454">
(function(){
  var form=document.getElementById("customerEditForm");
  var source=document.getElementById("customerEditSectionSource");
  if(!form||!source){return;}
  var nodes=Array.prototype.slice.call(source.children);
  var sections=document.createElement("div");
  sections.className="w-customer-edit-sections";
  var currentBody=null, first=true;
  nodes.forEach(function(node){
if(node.classList&&node.classList.contains("w-customer-edit-section-marker")){
  var key=node.getAttribute("data-section-key")||("section-"+sections.children.length);
  var title=node.getAttribute("data-section-title")||"Bereich";
  var description=node.getAttribute("data-section-description")||"";
  var icon=node.getAttribute("data-section-icon")||"settings";
  var details=document.createElement("details");
  details.className="w-customer-edit-section";
  details.setAttribute("data-customer-edit-section",key);
  if(node.id){details.id=node.id;}
  if(first){details.open=true;first=false;}
  var summary=document.createElement("summary");
  summary.className="w-customer-edit-summary";
  summary.innerHTML='<span class="w-customer-edit-summary-icon" uk-icon="'+icon+'"></span><span class="w-customer-edit-summary-copy"><strong></strong><span></span></span><span class="w-customer-edit-field-count"></span><span class="w-customer-edit-chevron" uk-icon="chevron-down"></span>';
  summary.querySelector("strong").textContent=title;
  summary.querySelector(".w-customer-edit-summary-copy>span").textContent=description;
  currentBody=document.createElement("div");
  currentBody.className="uk-grid-small w-customer-edit-section-body";
  currentBody.setAttribute("uk-grid","");
  details.appendChild(summary);
  details.appendChild(currentBody);
  sections.appendChild(details);
  return;
}
if(currentBody){currentBody.appendChild(node);}
  });
  source.replaceWith(sections);
  Array.prototype.forEach.call(sections.querySelectorAll("[data-customer-edit-section]"),function(details){
var count=details.querySelectorAll("input:not([type=hidden]):not([type=button]):not([type=submit]),select,textarea").length;
var badge=details.querySelector(".w-customer-edit-field-count");
if(badge){badge.textContent=count+" Feld"+(count===1?"":"er");}
  });
  function revealHashTarget(){
var hash=decodeURIComponent(String(window.location.hash||"").replace(/^#/,""));
if(!hash){return;}
var target=document.getElementById(hash);
if(!target){return;}
var details=target.matches("details")?target:target.closest("details[data-customer-edit-section]");
if(details){details.open=true;}
  }
  // Native validation runs before submit; invalid does not bubble.
  form.addEventListener("invalid",function(event){
var field=event.target;
var details=field.closest("details[data-customer-edit-section]");
while(details){
  details.open=true;
  details=details.parentElement&&details.parentElement.closest("details[data-customer-edit-section]");
}
var firstInvalid=form.querySelector("input:invalid,select:invalid,textarea:invalid");
if(field===firstInvalid){
  field.focus({preventScroll:true});
  field.scrollIntoView({block:"center",behavior:"instant"});
}
  },true);
  revealHashTarget();
  window.addEventListener("hashchange",revealHashTarget);
  if(window.UIkit&&typeof window.UIkit.update==="function"){window.UIkit.update();}
})();
</script>
HTML;

// Anfrage- und Bestellzugang bilden einen eigenen Bearbeitungsbereich wie die Stammdatenbereiche.
if ($id > 0) {
    $accessSectionOpen = isset($_GET['access_generated']) || isset($_GET['access_saved']) || isset($_GET['access_error']) || isset($_GET['price_list_generated']) || isset($_GET['price_list_activated']) || isset($_GET['price_list_error']);
    echo '<details id="customer-edit-access" class="w-customer-edit-section w-customer-edit-access-section" data-customer-edit-section="access"'.($accessSectionOpen ? ' open' : '').'><summary class="w-customer-edit-summary"><span class="w-customer-edit-summary-icon" uk-icon="unlock"></span><span class="w-customer-edit-summary-copy"><strong>Anfrage- &amp; Bestellzugang</strong><span>Öffentliche Anfrage- und Bestellformulare mit eigenen Zugangscodes verwalten.</span></span><span class="w-customer-edit-field-count">2 Zugänge</span><span class="w-customer-edit-chevron" uk-icon="chevron-down"></span></summary><div class="w-customer-edit-section-body">';
    $requestAccessCode = trim((string)($customerRequestAccess['code'] ?? ''));
    $requestAccessExpiryDate = !empty($customerRequestAccess['expires_at']) ? date('Y-m-d', strtotime((string)$customerRequestAccess['expires_at'])) : '';
    $activeCustomerPriceLists = array_values(array_filter($customerPriceLists, static fn(array $row): bool => (string)($row['status'] ?? '') === 'active'));
    $renderPriceListFields = static function(array $lists, string $mode, int $selected): void {
        echo '<div class="uk-width-1-2@m"><label>Empfänger-Erfassung</label><select class="uk-select" name="delivery_input_mode"><option value="time_window"'.selected($mode,'time_window').'>Zeitfenster von/bis</option><option value="price_list"'.selected($mode,'price_list').'>Leistungen aus Preisliste</option><option value="both"'.selected($mode,'both').'>Zeitfenster und Leistungen</option></select></div><div class="uk-width-1-2@m"><label>Kundenspezifische Preisliste</label><select class="uk-select" name="price_list_id"><option value="">Keine Preisliste</option>';
        foreach ($lists as $row) { echo '<option value="'.(int)$row['id'].'"'.selected($selected,(int)$row['id']).'>'.e((string)$row['name']).' · '.(int)$row['item_count'].' Position(en)</option>'; }
        echo '</select><div class="w-small w-muted uk-margin-small-top">Nur explizit aktivierte Versionen sind auswählbar.</div></div>';
    };
    $requestDeliveryMode = (string)($customerRequestAccess['delivery_input_mode'] ?? 'time_window');
    $requestPriceListId = (int)($customerRequestAccess['price_list_id'] ?? 0);
    if ($customerPriceListError !== '') { echo '<div class="uk-alert-danger uk-margin-top" uk-alert>'.e($customerPriceListError).'</div>'; }
    if (isset($_GET['price_list_generated'])) { echo '<div class="uk-alert-success uk-margin-top" uk-alert>Preislistenversion wurde als Entwurf erzeugt. Bitte nach Prüfung ausdrücklich aktivieren.</div>'; }
    if (isset($_GET['price_list_activated'])) { echo '<div class="uk-alert-success uk-margin-top" uk-alert>Preislistenversion wurde aktiviert.</div>'; }
    echo '<section id="customer-price-lists" class="w-form-panel uk-margin-top"><h2 class="w-card-title uk-margin-remove">Kundenspezifische Preislisten</h2><p class="w-card-subtitle uk-margin-small-top">Preise werden als Version aus einem Angebot kopiert. Spätere Änderungen am Angebot verändern aktivierte Formularpreise nicht.</p>';
    if ($customerPriceListOfferOptions) {
        echo '<form method="post" action="/admin/customers/price-lists/generate" class="uk-margin-top">'.csrf_field().'<input type="hidden" name="customer_id" value="'.(int)$id.'"><div class="uk-grid-small" uk-grid><div class="uk-width-expand@m"><label>Quellangebot</label><select class="uk-select" name="offer_id" required><option value="">Bitte Angebot wählen</option>';
        foreach ($customerPriceListOfferOptions as $offerRow) { echo '<option value="'.(int)$offerRow['id'].'">'.e((string)$offerRow['offer_number'].' · '.(string)$offerRow['title'].' · '.(string)$offerRow['status']).'</option>'; }
        echo '</select></div><div class="uk-width-auto@m uk-flex uk-flex-bottom"><button class="uk-button w-primary"><span uk-icon="copy"></span> Neue Version erzeugen</button></div></div></form>';
    }
    if ($customerPriceLists) {
        echo '<div class="uk-overflow-auto uk-margin-top"><table class="uk-table uk-table-small uk-table-divider"><thead><tr><th>Version</th><th>Quellangebot</th><th>Positionen</th><th>Status</th><th></th></tr></thead><tbody>';
        foreach ($customerPriceLists as $listRow) { $status=(string)$listRow['status']; echo '<tr><td><strong>'.e((string)$listRow['name']).'</strong></td><td><a href="/admin/offers/show?id='.(int)$listRow['source_offer_id'].'">'.e((string)$listRow['offer_number']).'</a></td><td><details><summary>'.(int)$listRow['item_count'].' Position(en) prüfen</summary><div class="uk-margin-small-top">'; foreach((array)($listRow['items']??[]) as $priceItem){echo '<div class="uk-padding-small uk-background-muted uk-margin-small-bottom"><strong>'.e((string)$priceItem['title']).'</strong><span class="uk-float-right">'.e(number_format((float)$priceItem['unit_price'],2,',','.').' '.(string)$priceItem['currency']).'</span><div class="w-small w-muted">'.nl2br(e((string)($priceItem['description']??''))).($priceItem['unit_label']?' · '.e((string)$priceItem['unit_label']):'').'</div></div>';} echo '</div></details></td><td>'.e($status==='draft'?'Entwurf':($status==='active'?'Aktiv':'Archiviert')).'</td><td>'; if ($status==='draft') { echo '<form method="post" action="/admin/customers/price-lists/activate" onsubmit="return confirm(&quot;Diese Version aktivieren und die bisher aktive Version archivieren?&quot;);">'.csrf_field().'<input type="hidden" name="customer_id" value="'.(int)$id.'"><input type="hidden" name="price_list_id" value="'.(int)$listRow['id'].'"><button class="uk-button uk-button-small uk-button-default">Aktivieren</button></form>'; } echo '</td></tr>'; }
        echo '</tbody></table></div>';
    }
    if ($customerRequestAccess || $customerOrderAccess) {
        if (isset($_GET['price_list_access_saved'])) { echo '<div class="uk-alert-success uk-margin-top" uk-alert>Formular-Einstellung wurde gespeichert.</div>'; }
        echo '<h3 class="uk-margin-medium-top">Zuordnung zu Anfrage und Bestellung</h3><div class="uk-grid-small uk-child-width-1-2@m" uk-grid>';
        foreach (['request'=>'Anfrageformular','order'=>'Bestellformular'] as $accessType=>$label) {
            $accessRow=$accessType==='request'?$customerRequestAccess:$customerOrderAccess;
            if(!$accessRow){continue;}
            $mode=(string)($accessRow['delivery_input_mode']??'time_window');$selectedList=(int)($accessRow['price_list_id']??0);
            echo '<form method="post" action="/admin/customers/price-lists/configure-access"><div class="uk-card uk-card-default uk-card-body">'.csrf_field().'<input type="hidden" name="customer_id" value="'.(int)$id.'"><input type="hidden" name="access_type" value="'.e($accessType).'"><h4>'.e($label).'</h4><label>Empfänger-Erfassung</label><select class="uk-select" name="delivery_input_mode"><option value="time_window"'.selected($mode,'time_window').'>Zeitfenster von/bis</option><option value="price_list"'.selected($mode,'price_list').'>Leistungen aus Preisliste</option><option value="both"'.selected($mode,'both').'>Zeitfenster und Leistungen</option></select><label class="uk-margin-small-top">Aktive Preisliste</label><select class="uk-select" name="price_list_id"><option value="">Keine Preisliste</option>';
            foreach($activeCustomerPriceLists as $listRow){echo '<option value="'.(int)$listRow['id'].'"'.selected($selectedList,(int)$listRow['id']).'>'.e((string)$listRow['name']).'</option>';}
            echo '</select><button class="uk-button uk-button-default uk-margin-top">Zuordnung speichern</button></div></form>';
        }
        echo '</div>';
    }
    echo '</section>';
    if (isset($_GET['access_generated'])) { echo '<div class="uk-alert-success uk-margin-top" uk-alert>Neuer Kundencode wurde generiert. Der bisherige Code ist ungültig.</div>'; }
    if (isset($_GET['access_saved'])) { echo '<div class="uk-alert-success uk-margin-top" uk-alert>Anfragezugang wurde gespeichert.</div>'; }
    if (($_GET['access_error'] ?? '') === 'generate') { echo '<div class="uk-alert-danger uk-margin-top" uk-alert><strong>Kundencode konnte nicht generiert werden.</strong><br>Fehlerreferenz: <code>'.e((string)($_GET['ref'] ?? '')).'</code></div>'; }
    if (($_GET['access_error'] ?? '') === 'update') { echo '<div class="uk-alert-danger uk-margin-top" uk-alert><strong>Anfragezugang konnte nicht gespeichert werden.</strong><br>Fehlerreferenz: <code>'.e((string)($_GET['ref'] ?? '')).'</code></div>'; }
    echo '<section id="customer-request-access" class="w-form-panel uk-margin-top"><div class="uk-flex uk-flex-between uk-flex-middle uk-flex-wrap" style="gap:10px"><div><h2 class="w-card-title uk-margin-remove">Anfragezugang</h2><p class="w-card-subtitle uk-margin-small-top">Unternehmensdaten und Ansprechpartner im öffentlichen Anfrageformular ohne Anmeldung laden.</p></div>';
    if ($customerRequestAccess) { echo '<span class="uk-label '.(!empty($customerRequestAccess['is_active'])?'uk-label-success':'w-badge-inactive').'">'.(!empty($customerRequestAccess['is_active'])?'Aktiv':'Deaktiviert').'</span>'; }
    echo '</div>';
    if ($requestAccessCode !== '') {
        echo '<div class="uk-grid-small uk-margin-top" uk-grid><div class="uk-width-1-2@m"><label>Zugriffscode</label><div class="uk-flex" style="gap:6px"><input class="uk-input" id="customerRequestAccessCode" value="'.e($requestAccessCode).'" readonly><button class="uk-button uk-button-default" type="button" data-copy-target="customerRequestAccessCode" title="Code kopieren"><span uk-icon="copy"></span></button></div></div><div class="uk-width-1-2@m"><label>Direkter Link</label><div class="uk-flex" style="gap:6px"><input class="uk-input" id="customerRequestAccessUrl" value="'.e($requestAccessUrl).'" readonly><button class="uk-button uk-button-default" type="button" data-copy-target="customerRequestAccessUrl" title="Link kopieren"><span uk-icon="copy"></span></button><a class="uk-button uk-button-default" href="'.e($requestAccessUrl).'" target="_blank" rel="noopener" title="Anfrageformular öffnen"><span uk-icon="forward"></span></a></div></div></div>';
        echo '<form method="post" action="/admin/customers/request-access/update" class="uk-margin-top">'.csrf_field().'<input type="hidden" name="customer_id" value="'.(int)$id.'"><div class="uk-grid-small" uk-grid><div class="uk-width-1-3@m"><label>Gültig bis</label><input class="uk-input" type="date" name="expires_at" value="'.e($requestAccessExpiryDate).'"><div class="w-small w-muted uk-margin-small-top">Leer bedeutet unbefristet.</div></div><div class="uk-width-1-3@m"><label>Status</label><label class="uk-display-block uk-margin-small-top"><input class="uk-checkbox" type="checkbox" name="is_active" value="1"'.checked(!empty($customerRequestAccess['is_active'])).'> Zugang aktiv</label></div><div class="uk-width-1-3@m"><label>Nutzung</label><div class="uk-margin-small-top"><strong>'.(int)($customerRequestAccess['use_count'] ?? 0).' Aufruf'.((int)($customerRequestAccess['use_count'] ?? 0)===1?'':'e').'</strong><div class="w-small w-muted">Zuletzt: '.(!empty($customerRequestAccess['last_used_at'])?e(date('d.m.Y H:i',strtotime((string)$customerRequestAccess['last_used_at']))):'noch nie').'</div></div></div><div class="uk-width-1-1"><button class="uk-button w-primary"><span uk-icon="check"></span> Anfragezugang speichern</button></div></div></form>';
        echo '<form method="post" action="/admin/customers/request-access/generate" class="uk-margin-top" onsubmit="return confirm(&quot;Der bisherige Kundencode wird sofort ungültig. Neuen Code erzeugen?&quot;);">'.csrf_field().'<input type="hidden" name="customer_id" value="'.(int)$id.'"><input type="hidden" name="expires_at" value="'.e($requestAccessExpiryDate).'"><button class="uk-button uk-button-danger" type="submit"><span uk-icon="refresh"></span> Neuen Code generieren</button></form>';
    } else {
        echo '<div class="uk-alert-primary uk-margin-top" uk-alert>Für dieses Unternehmen wurde noch kein Kundencode angelegt.</div>';
        echo '<form method="post" action="/admin/customers/request-access/generate">'.csrf_field().'<input type="hidden" name="customer_id" value="'.(int)$id.'"><div class="uk-grid-small" uk-grid><div class="uk-width-1-3@m"><label>Optional gültig bis</label><input class="uk-input" type="date" name="expires_at"></div><div class="uk-width-1-1"><button class="uk-button w-primary"><span uk-icon="plus-circle"></span> Kundencode generieren</button></div></div></form>';
    }
    echo '<div class="w-small w-muted uk-margin-top">Der Code erlaubt ausschließlich das Vorausfüllen des öffentlichen Anfrageformulars. Angebote, Leads und interne Kundendaten sind damit nicht zugänglich.</div>';

    $orderAccessCode = trim((string)($customerOrderAccess['code'] ?? ''));
    $orderAccessExpiryDate = !empty($customerOrderAccess['expires_at']) ? date('Y-m-d', strtotime((string)$customerOrderAccess['expires_at'])) : '';
    $orderPickupAddressId = $customerOrderAccess ? (int)($customerOrderAccess['pickup_address_id'] ?? 0) : -1;
    $orderDeliveryAddressId = $customerOrderAccess ? (int)($customerOrderAccess['delivery_address_id'] ?? 0) : -1;
    $renderOrderAddressOptions = static function(array $addresses, int $selectedAddressId): void {
        echo '<option value="-1"'.selected($selectedAddressId,-1).'>Bitte Adresse auswählen</option>';
        foreach ($addresses as $addressRow) {
            $addressId = (int)($addressRow['id'] ?? 0);
            $place = trim((string)($addressRow['zip'] ?? '').' '.(string)($addressRow['city'] ?? ''));
            $label = trim((string)($addressRow['label'] ?? 'Adresse')).' · '.trim(implode(', ', array_filter([(string)($addressRow['street'] ?? ''),$place,(string)($addressRow['country_code'] ?? '')])));
            echo '<option value="'.$addressId.'"'.selected($selectedAddressId,$addressId).'>'.e(trim($label,' ·')).'</option>';
        }
    };
    $orderServiceOptions = \App\Services\PublicRequestFormatter::serviceOptions();
    $orderAllowedServiceTypes = \App\Services\CustomerOrderAccessPolicy::allowed($customerOrderAccess['allowed_service_types'] ?? null,$orderServiceOptions);
    $orderAllowedPackageTypes = \App\Services\CustomerOrderAccessPolicy::allowed($customerOrderAccess['allowed_package_types'] ?? null,$orderPackageOptions);
    $orderAllowDangerousGoods = !$customerOrderAccess || (int)($customerOrderAccess['allow_dangerous_goods'] ?? 1) === 1;
    $orderDefaultStackable = \App\Services\CustomerOrderAccessPolicy::stackable($customerOrderAccess['default_stackable'] ?? null);
    $orderDeliveryMode = (string)($customerOrderAccess['delivery_input_mode'] ?? 'time_window');
    $orderPriceListId = (int)($customerOrderAccess['price_list_id'] ?? 0);
    $renderOrderAvailability = static function(array $serviceOptions,array $packageOptions,array $allowedServices,array $allowedPackages,bool $allowDangerousGoods,?string $defaultStackable): void {
        echo '<div class="uk-width-1-1"><h4 class="uk-margin-small-bottom">Verfügbare Eingaben</h4><div class="w-small w-muted">Festlegen, welche Auswahlmöglichkeiten diese Bestellvorlage anbietet.</div></div>';
        echo '<div class="uk-width-1-2@m"><label>Leistungen</label><div class="uk-grid-small uk-child-width-1-2@s" uk-grid>';
        foreach ($serviceOptions as $code=>$label) { echo '<label><input class="uk-checkbox" type="checkbox" name="allowed_service_types[]" value="'.e((string)$code).'"'.checked(in_array((string)$code,$allowedServices,true)).'> '.e((string)$label).'</label>'; }
        echo '</div></div><div class="uk-width-1-2@m"><label>Lademittel</label><div class="uk-grid-small uk-child-width-1-2@s" uk-grid>';
        foreach ($packageOptions as $code=>$label) { echo '<label><input class="uk-checkbox" type="checkbox" name="allowed_package_types[]" value="'.e((string)$code).'"'.checked(in_array((string)$code,$allowedPackages,true)).'> '.e((string)$label).'</label>'; }
        echo '</div></div><div class="uk-width-1-2@m"><label class="wc-switch"><input class="wc-switch__control" type="checkbox" name="allow_dangerous_goods" value="1"'.checked($allowDangerousGoods).'><span>Gefahrgut im Bestellformular verfügbar</span></label></div>';
        echo '<div class="uk-width-1-2@m"><label for="orderDefaultStackable">Stapelbar – Voreinstellung</label><select class="uk-select" id="orderDefaultStackable" name="default_stackable"><option value=""'.selected($defaultStackable,'').'>Keine Voreinstellung</option><option value="yes"'.selected($defaultStackable,'yes').'>Ja</option><option value="no"'.selected($defaultStackable,'no').'>Nein</option></select><div class="w-small w-muted uk-margin-small-top">Ohne Voreinstellung muss der Kunde die Auswahl treffen.</div></div>';
    };
    echo '<hr class="uk-margin-medium-top uk-margin-medium-bottom"><div class="uk-flex uk-flex-between uk-flex-middle uk-flex-wrap" style="gap:10px"><div><h3 class="w-section-title uk-margin-remove">Bestellformular</h3><div class="w-small w-muted uk-margin-small-top">Eigener Code mit festem Absender und Empfänger. Termine und Lieferdetails erfasst der Kunde schrittweise im Bestellformular.</div></div>';
    if ($customerOrderAccess) { echo '<span class="uk-label '.(!empty($customerOrderAccess['is_active'])?'uk-label-success':'w-badge-inactive').'">'.(!empty($customerOrderAccess['is_active'])?'Aktiv':'Deaktiviert').'</span>'; }
    echo '</div>';
    if ($orderAccessCode !== '') {
        echo '<div class="uk-grid-small uk-margin-top" uk-grid><div class="uk-width-1-2@m"><label>Bestellcode</label><div class="uk-flex" style="gap:6px"><input class="uk-input" id="customerOrderAccessCode" value="'.e($orderAccessCode).'" readonly><button class="uk-button uk-button-default" type="button" data-copy-target="customerOrderAccessCode" title="Code kopieren"><span uk-icon="copy"></span></button></div></div><div class="uk-width-1-2@m"><label>Direkter Link</label><div class="uk-flex" style="gap:6px"><input class="uk-input" id="customerOrderAccessUrl" value="'.e($orderAccessUrl).'" readonly><button class="uk-button uk-button-default" type="button" data-copy-target="customerOrderAccessUrl" title="Link kopieren"><span uk-icon="copy"></span></button><a class="uk-button uk-button-default" href="'.e($orderAccessUrl).'" target="_blank" rel="noopener" title="Bestellformular öffnen"><span uk-icon="forward"></span></a></div></div></div>';
        echo '<form method="post" action="/admin/customers/request-access/update" class="uk-margin-top">'.csrf_field().'<input type="hidden" name="customer_id" value="'.(int)$id.'"><input type="hidden" name="access_type" value="order"><div class="uk-grid-small" uk-grid><div class="uk-width-1-2@m"><label>Absenderadresse</label><select class="uk-select" name="pickup_address_id" required>';
        $renderOrderAddressOptions($customerOrderAddresses,$orderPickupAddressId);
        echo '</select></div><div class="uk-width-1-2@m"><label>Empfängeradresse</label><select class="uk-select" name="delivery_address_id" required>';
        $renderOrderAddressOptions($customerOrderAddresses,$orderDeliveryAddressId);
        echo '</select></div>';
        $renderOrderAvailability($orderServiceOptions,$orderPackageOptions,$orderAllowedServiceTypes,$orderAllowedPackageTypes,$orderAllowDangerousGoods,$orderDefaultStackable);
        $renderPriceListFields($activeCustomerPriceLists,$orderDeliveryMode,$orderPriceListId);
        echo '<div class="uk-width-1-3@m"><label>Gültig bis</label><input class="uk-input" type="date" name="expires_at" value="'.e($orderAccessExpiryDate).'"></div><div class="uk-width-1-3@m"><label>Status</label><label class="uk-display-block uk-margin-small-top"><input class="uk-checkbox" type="checkbox" name="is_active" value="1"'.checked(!empty($customerOrderAccess['is_active'])).'> Zugang aktiv</label></div><div class="uk-width-1-3@m"><label>Nutzung</label><div class="uk-margin-small-top"><strong>'.(int)($customerOrderAccess['use_count'] ?? 0).' Aufruf'.((int)($customerOrderAccess['use_count'] ?? 0)===1?'':'e').'</strong><div class="w-small w-muted">Zuletzt: '.(!empty($customerOrderAccess['last_used_at'])?e(date('d.m.Y H:i',strtotime((string)$customerOrderAccess['last_used_at']))):'noch nie').'</div></div></div><div class="uk-width-1-1"><button class="uk-button w-primary"><span uk-icon="check"></span> Bestellzugang speichern</button></div></div></form>';
        echo '<form method="post" action="/admin/customers/request-access/generate" class="uk-margin-top" onsubmit="return confirm(&quot;Der bisherige Bestellcode wird sofort ungültig. Neuen Code erzeugen?&quot;);">'.csrf_field().'<input type="hidden" name="customer_id" value="'.(int)$id.'"><input type="hidden" name="access_type" value="order"><input type="hidden" name="pickup_address_id" value="'.$orderPickupAddressId.'"><input type="hidden" name="delivery_address_id" value="'.$orderDeliveryAddressId.'"><input type="hidden" name="expires_at" value="'.e($orderAccessExpiryDate).'">';
        foreach ($orderAllowedServiceTypes as $code) { echo '<input type="hidden" name="allowed_service_types[]" value="'.e($code).'">'; }
        foreach ($orderAllowedPackageTypes as $code) { echo '<input type="hidden" name="allowed_package_types[]" value="'.e($code).'">'; }
        if ($orderAllowDangerousGoods) { echo '<input type="hidden" name="allow_dangerous_goods" value="1">'; }
        if ($orderDefaultStackable !== null) { echo '<input type="hidden" name="default_stackable" value="'.e($orderDefaultStackable).'">'; }
        echo '<input type="hidden" name="delivery_input_mode" value="'.e($orderDeliveryMode).'"><input type="hidden" name="price_list_id" value="'.($orderPriceListId ?: '').'">';
        echo '<button class="uk-button uk-button-danger" type="submit"><span uk-icon="refresh"></span> Neuen Bestellcode generieren</button></form>';
    } else {
        echo '<div class="uk-alert-primary uk-margin-top" uk-alert>Für dieses Unternehmen wurde noch kein Bestellcode angelegt.</div><form method="post" action="/admin/customers/request-access/generate">'.csrf_field().'<input type="hidden" name="customer_id" value="'.(int)$id.'"><input type="hidden" name="access_type" value="order"><div class="uk-grid-small" uk-grid><div class="uk-width-1-2@m"><label>Absenderadresse</label><select class="uk-select" name="pickup_address_id" required>';
        $renderOrderAddressOptions($customerOrderAddresses,-1);
        echo '</select></div><div class="uk-width-1-2@m"><label>Empfängeradresse</label><select class="uk-select" name="delivery_address_id" required>';
        $renderOrderAddressOptions($customerOrderAddresses,-1);
        echo '</select></div>';
        $renderOrderAvailability($orderServiceOptions,$orderPackageOptions,array_keys($orderServiceOptions),array_keys($orderPackageOptions),true,null);
        $renderPriceListFields($activeCustomerPriceLists,'time_window',0);
        echo '<div class="uk-width-1-3@m"><label>Optional gültig bis</label><input class="uk-input" type="date" name="expires_at"></div><div class="uk-width-1-1"><button class="uk-button w-primary"><span uk-icon="plus-circle"></span> Bestellcode generieren</button></div></div></form>';
    }
    echo '</section>';
    echo '<script>(function(){document.addEventListener("click",function(ev){var btn=ev.target.closest("[data-copy-target]");if(!btn)return;var input=document.getElementById(btn.getAttribute("data-copy-target"));if(!input)return;var text=input.value||"";if(navigator.clipboard&&window.isSecureContext){navigator.clipboard.writeText(text);}else{input.focus();input.select();document.execCommand("copy");}if(window.UIkit&&UIkit.notification){UIkit.notification({message:"In Zwischenablage kopiert.",status:"success",timeout:1800});}});})();</script>';
    echo '</div></details>';
    echo <<<'HTML'
<style id="w-customer-edit-access-section-v1">
.w-customer-edit-access-section{margin-top:16px}
.w-customer-edit-access-section>.w-customer-edit-section-body{display:block;padding-top:4px}
.w-customer-edit-access-section #customer-request-access{margin-top:14px!important}
</style>
<script id="w-customer-edit-access-section-js-v1">
(function(){
  function revealHashTarget(){
    var hash=decodeURIComponent(String(window.location.hash||"").replace(/^#/,""));
    if(!hash){return;}
    var target=document.getElementById(hash);
    var details=target&&(target.matches("details[data-customer-edit-section]")?target:target.closest("details[data-customer-edit-section]"));
    if(details){details.open=true;}
  }
  revealHashTarget();
  window.addEventListener("hashchange",revealHashTarget);
})();
</script>
HTML;
}
echo '<div class="w-customer-edit-footer"><a class="uk-button uk-button-default" href="'.($id?'/admin/customers/show?id='.$id:'/admin/customers').'">Abbrechen</a><button class="uk-button w-primary" type="submit" form="customerEditForm"><span uk-icon="check"></span> Änderungen speichern</button></div>';
page_end();
