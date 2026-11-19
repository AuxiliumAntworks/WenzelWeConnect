<?php
\page_start('Ansprechpartner anlegen', 'Neuen Kunden-Ansprechpartner einem Unternehmen zuordnen');
echo '<div class="w-actionbar"><a class="uk-button uk-button-default" href="/system/customer-contacts">Zurück zu den Ansprechpartnern</a></div>';
if (($error ?? '') === 'customer') { echo '<div class="uk-alert-danger" uk-alert>Bitte ein gültiges Unternehmen auswählen.</div>'; }
if (($error ?? '') === 'save') { echo '<div class="uk-alert-danger" uk-alert><strong>Ansprechpartner konnte nicht gespeichert werden.</strong><br>Fehlerreferenz: <code>'.e((string)($_GET['ref'] ?? '')).'</code></div>'; }
if (($error ?? '') === 'email_required') {
    echo '<div class="uk-alert-danger" uk-alert><strong>E-Mail ist Pflicht.</strong><br>Bitte eine gültige E-Mail-Adresse eintragen.</div>';
}
if (($error ?? '') === 'required_fields') {
    echo '<div class="uk-alert-danger" uk-alert><strong>Pflichtfelder fehlen.</strong><br>Anrede, Nachname und E-Mail müssen gepflegt sein.</div>';
}
if (($error ?? '') === 'function_label') {
    echo '<div class="uk-alert-danger" uk-alert><strong>Bezeichnung fehlt.</strong><br>Bitte für das Funktionspostfach eine Bezeichnung eintragen.</div>';
}
if (($error ?? '') === 'additional') {
    echo '<div class="uk-alert-danger" uk-alert><strong>Eingaben prüfen.</strong><br>Bitte für E-Mail 2 eine gültige E-Mail-Adresse eintragen und eine Niederlassung des gewählten Unternehmens wählen.</div>';
}
if (($error ?? '') === 'birthday') {
    echo '<div class="uk-alert-danger" uk-alert><strong>Geburtstag ungültig.</strong><br>Bitte ein gültiges Datum eintragen.</div>';
}
if (!empty($tablesUnavailable)) {
    echo '<div class="uk-alert-warning" uk-alert>Die Kundentabellen sind noch nicht vollständig eingerichtet.</div>';
    \page_end();
    return;
}
echo '<div class="uk-grid-large" uk-grid>';
echo '<div class="uk-width-1-1"><form id="customer-contact-create-form" tabindex="-1" method="post" action="/system/customer-contact/create" class="uk-card uk-card-default uk-card-body w-card w-customer-contact-create-form">'.csrf_field();
echo '<h2 class="uk-margin-remove">Ansprechpartner anlegen</h2><div class="w-small w-muted uk-margin-small-bottom">Direkt einem Unternehmen zuordnen.</div>';
echo '<div class="uk-alert-primary" uk-alert>Bitte den Kontakt so vollständig wie möglich befüllen. Anrede, Nachname und E-Mail sind Pflicht, bei einem Funktionspostfach Bezeichnung und E-Mail.</div>';
echo '<div class="uk-width-1-1"><div class="w-signature-parser-box js-contact-signature-parser"><label for="customer-contact-signature">Signatur oder kopierten Text einfügen</label><textarea class="uk-textarea" rows="6" id="customer-contact-signature" data-signature-source data-editorjs="off" data-plain-text="1" placeholder="Kundensignatur hier einfügen, z. B. aus einer E-Mail …"></textarea><div class="w-signature-parser-actions"><button class="uk-button uk-button-default uk-button-small" type="button" data-signature-parse><span uk-icon="bolt"></span> Kontaktdaten aus Signatur auslesen</button><span class="w-small w-muted" data-signature-status role="status" aria-live="polite">Die Felder darunter können danach manuell korrigiert werden.</span></div>';
$signatureEndpoint = '/system/customer-contact/signature-extract';
require __DIR__.'/signature-ai-controls.php';
echo '</div></div>';

echo '<div class="uk-margin-small"><label class="uk-form-label" for="customerContactCustomerSearch">Unternehmen</label>';
echo '<div class="w-linked-select w-customer-contact-customer-select">';
echo '<input class="uk-input" id="customerContactCustomerSearch" type="search" autocomplete="off" placeholder="Unternehmen oder Kundennummer suchen …" required>';
echo '<input type="hidden" name="customer_id" id="customerContactCustomerId" value="">';
echo '<div class="w-lead-live-results" id="customerContactCustomerResults"></div>';
echo '<div class="w-lead-selected-value" id="customerContactCustomerSelected">Kein Unternehmen ausgewählt</div>';
echo '<div class="w-small w-muted uk-margin-small-top">Die Suche lädt maximal 20 passende Unternehmen direkt aus der Kundendatenbank.</div></div></div>';
echo '<div class="uk-grid-small uk-margin-small-top" uk-grid>';
// Funktionspostfach (Nutzerauftrag 19.11.2026, Migration 522, Layout freigegeben): nur mit migrierter Spalte.
$contactColumns = is_array($contactColumns ?? null) ? $contactColumns : [];
$functionMailboxAvailable = isset($contactColumns[\App\Services\CustomerContactFunctionMailbox::FLAG], $contactColumns[\App\Services\CustomerContactFunctionMailbox::LABEL]);
if ($functionMailboxAvailable) {
    echo '<div class="uk-width-1-1"><label class="w-form-check"><input class="uk-checkbox" type="checkbox" name="is_function_mailbox" value="1" data-function-mailbox-toggle> <span>Funktionspostfach</span></label></div>';
    echo '<div class="uk-width-1-1" data-function-mailbox-field hidden><label class="uk-form-label" for="customerContactFunctionLabel">Bezeichnung *</label><input class="uk-input" id="customerContactFunctionLabel" name="function_label" maxlength="'.\App\Services\CustomerContactFunctionMailbox::LABEL_MAX.'" aria-describedby="customerContactFunctionLabelError"><div class="w-small uk-text-danger" id="customerContactFunctionLabelError" data-function-mailbox-error hidden>Bitte eine Bezeichnung eintragen.</div></div>';
}
echo '<div class="uk-width-1-2" data-contact-person-field><label class="uk-form-label" for="customerContactSalutation">Anrede *</label><select class="uk-select" id="customerContactSalutation" name="salutation" required><option value=""></option><option value="frau">Frau</option><option value="herr">Herr</option><option value="divers">Divers</option></select></div>';
echo '<div class="uk-width-1-2" data-contact-person-field><label class="uk-form-label" for="customerContactTitle">Titel</label><input class="uk-input" id="customerContactTitle" name="title"></div>';
// Zusatzfelder (Nutzerauftrag 19.11.2026, Migration 521): Reihenfolge wie in der Bearbeiten-Maske, nur vorhandene Spalten.
$createFields = ["first_name"=>"Vorname","last_name"=>"Nachname","position"=>"Position","department"=>"Abteilung","customer_address_id"=>"Niederlassung","language_code"=>"Sprache","email"=>"E-Mail","email_2"=>"E-Mail 2","phone"=>"Telefon","mobile"=>"Mobil","phone_private"=>"Privattelefon","phone_2"=>"Telefon 2"];
foreach ($createFields as $n=>$l) {
    if (in_array($n, ['language_code', 'email_2', 'phone_private', 'phone_2'], true) && !isset($contactColumns[$n])) { continue; }
    $fieldId = 'customerContact'.str_replace(' ', '', ucwords(str_replace('_', ' ', $n)));
    if ($n === 'customer_address_id') {
        echo '<div class="uk-width-1-1"><label class="uk-form-label" for="'.e($fieldId).'">'.e($l).'</label><select class="uk-select" id="'.e($fieldId).'" name="customer_address_id" data-contact-branch-select disabled><option value="">Hauptadresse</option></select></div>';
        continue;
    }
    if ($n === 'language_code') {
        echo '<div class="uk-width-1-1"><label class="uk-form-label" for="'.e($fieldId).'">'.e($l).'</label><select class="uk-select" id="'.e($fieldId).'" name="language_code" data-country-select="1" data-search-placeholder="Sprache suchen ..." data-empty-text="Keine Sprache gefunden" data-invalid-text="Bitte eine Sprache aus der Liste auswählen."><option value="">Keine Angabe</option>';
        foreach (\App\Services\ContactLanguageCatalog::all() as $languageCode => $languageName) { echo '<option value="'.e($languageCode).'">'.e($languageName).'</option>'; }
        echo '</select></div>';
        continue;
    }
    $required = in_array($n, ['last_name', 'email'], true) ? ' required' : '';
    $type = in_array($n, ['email', 'email_2'], true) ? ' type="email"' : (in_array($n, ['phone', 'mobile', 'phone_private', 'phone_2'], true) ? ' type="tel"' : '');
    $personField = in_array($n, ['first_name', 'last_name'], true) ? ' data-contact-person-field' : '';
    echo '<div class="uk-width-1-1"'.$personField.'><label class="uk-form-label" for="'.e($fieldId).'">'.e($l).'</label><input class="uk-input" id="'.e($fieldId).'" name="'.e($n).'"'.$type.$required.'></div>';
}
echo '<div class="uk-width-1-1" data-contact-person-only><h3 class="uk-margin-small-bottom">Details</h3></div>';
echo '<div class="uk-width-1-2@m" data-contact-person-only><label class="uk-form-label" for="customerContactBirthday">Geburtstag</label><input class="uk-input" id="customerContactBirthday" type="date" name="birthday"></div>';
echo '<div class="uk-width-1-1"><div class="w-form-check-grid" role="group" aria-label="Kontaktrollen">';
echo '<label class="w-form-check"><input class="uk-checkbox" type="checkbox" name="is_primary"> <span>Hauptkontakt</span></label>';
echo '<label class="w-form-check"><input class="uk-checkbox" type="checkbox" name="is_offer_contact"> <span>Angebot</span></label>';
echo '<label class="w-form-check"><input class="uk-checkbox" type="checkbox" name="is_invoice_contact"> <span>Rechnung</span></label>';
foreach (\App\Services\CustomerContactAdditionalFields::FLAGS as $flagColumn => $flagLabel) { if (isset($contactColumns[$flagColumn])) { echo '<label class="w-form-check"><input class="uk-checkbox" type="checkbox" name="'.e($flagColumn).'"> <span>'.e($flagLabel).'</span></label>'; } }
echo '<label class="w-form-check"><input class="uk-checkbox" type="checkbox" name="is_operations_contact"> <span>Dispo/Operativ</span></label>';
echo '</div></div>';
echo '<div class="uk-width-1-1"><label class="uk-form-label" for="customerContactStatus">Status</label><select class="uk-select" id="customerContactStatus" name="status"><option value="active">Aktiv</option><option value="inactive">Inaktiv</option><option value="archived">Archiviert</option></select></div>';
echo '<div class="uk-width-1-1"><label class="uk-form-label" for="customerContactNote">Notiz</label><textarea class="uk-textarea" id="customerContactNote" name="note" rows="3"></textarea></div>';
echo '<div class="uk-width-1-1"><label class="uk-form-label" for="customerContactCasNotes">Notizen CAS</label><textarea class="uk-textarea" id="customerContactCasNotes" name="cas_notes" rows="3"></textarea></div>';
echo '</div><div class="uk-margin"><a class="uk-button uk-button-default" href="/system/customer-contacts">Abbrechen</a> <button class="uk-button w-primary">Ansprechpartner speichern</button></div></form></div></div>';

echo <<<'HTML'
<script>
(function(){
  var customerInput=document.getElementById('customerContactCustomerSearch');
  var customerId=document.getElementById('customerContactCustomerId');
  var customerResults=document.getElementById('customerContactCustomerResults');
  var customerSelected=document.getElementById('customerContactCustomerSelected');
  if(customerInput&&customerId){
    customerResults.hidden=true;customerSelected.hidden=true;
    WenzelCompanyPicker.mount({input:customerInput,value:customerId,label:'Unternehmen *',
      search:async(q,signal)=>{const response=await fetch('/system/customers/search?q='+encodeURIComponent(q),{signal,headers:{Accept:'application/json'}});if(!response.ok)throw Error();return (await response.json()).items||[];}
    });
  }
  // Niederlassungen des gewählten Unternehmens laden (Nutzerauftrag 19.11.2026).
  var branchSelect=document.querySelector('[data-contact-branch-select]');
  if(branchSelect&&customerId){
    var loadedFor='';var branchRequest=null;
    function resetBranches(){branchSelect.replaceChildren(new Option('Hauptadresse',''));branchSelect.value='';}
    function loadBranches(){
      var id=String(customerId.value||'').trim();
      if(id===loadedFor)return;
      loadedFor=id;resetBranches();branchSelect.disabled=!id;
      if(branchRequest)branchRequest.abort();
      if(!id)return;
      branchRequest=new AbortController();
      fetch('/system/customer-contact/branches?customer_id='+encodeURIComponent(id),{signal:branchRequest.signal,headers:{Accept:'application/json'}})
        .then(function(r){return r.ok?r.json():{items:[]};})
        .then(function(data){if(loadedFor!==id)return;(data.items||[]).forEach(function(item){branchSelect.appendChild(new Option(String(item.label||''),String(item.id||'')));});})
        .catch(function(){});
    }
    customerId.addEventListener('change',loadBranches);
  }
})();
</script>
HTML;
echo '<script src="/assets/admin/offer-contact-signature-parser.js?v=a4d6098c1a73" defer></script>';
if ($functionMailboxAvailable) { echo '<script src="/assets/admin/customer-contact-function-mailbox.js?v='.e(substr((string)@hash_file('sha256', dirname(__DIR__, 3).'/public/assets/admin/customer-contact-function-mailbox.js'), 0, 16)).'" defer></script>'; }

echo (new \App\Views\ViewRenderer())->render('shared/detail-pane', ['paneEntity'=>'customer-contacts', 'paneTitle'=>'Ansprechpartner bearbeiten']);
\page_end();
