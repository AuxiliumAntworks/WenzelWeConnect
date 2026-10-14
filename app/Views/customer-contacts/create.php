<?php
\page_start('Ansprechpartner anlegen', 'Neuen Kunden-Ansprechpartner einem Unternehmen zuordnen');
echo '<div class="w-actionbar"><a class="uk-button uk-button-default" href="/system/customer-contacts">Zurück zu den Ansprechpartnern</a></div>';
if (($error ?? '') === 'customer') { echo '<div class="uk-alert-danger" uk-alert>Bitte ein gültiges Unternehmen auswählen.</div>'; }
if (($error ?? '') === 'save') { echo '<div class="uk-alert-danger" uk-alert><strong>Ansprechpartner konnte nicht gespeichert werden.</strong><br>Fehlerreferenz: <code>'.e((string)($_GET['ref'] ?? '')).'</code></div>'; }
if (($error ?? '') === 'email_required') {
    echo '<div class="uk-alert-danger" uk-alert><strong>E-Mail ist Pflicht.</strong><br>Bitte eine gültige E-Mail-Adresse eintragen.</div>';
}
if (($error ?? '') === 'required_fields') {
    echo '<div class="uk-alert-danger" uk-alert><strong>Pflichtfelder fehlen.</strong><br>Anrede, Vorname, Nachname und E-Mail müssen gepflegt sein.</div>';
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
echo '<div class="uk-alert-primary" uk-alert>Bitte den Kontakt so vollständig wie möglich befüllen. Anrede, Vorname, Nachname und E-Mail sind Pflicht.</div>';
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
echo '<div class="uk-width-1-2"><label class="uk-form-label" for="customerContactSalutation">Anrede *</label><select class="uk-select" id="customerContactSalutation" name="salutation" required><option value=""></option><option value="frau">Frau</option><option value="herr">Herr</option><option value="divers">Divers</option></select></div>';
echo '<div class="uk-width-1-2"><label class="uk-form-label" for="customerContactTitle">Titel</label><input class="uk-input" id="customerContactTitle" name="title"></div>';
foreach (["first_name"=>"Vorname","last_name"=>"Nachname","position"=>"Position","department"=>"Abteilung","email"=>"E-Mail","phone"=>"Telefon","mobile"=>"Mobil"] as $n=>$l) {
    $fieldId = 'customerContact'.str_replace(' ', '', ucwords(str_replace('_', ' ', $n)));
    $required = in_array($n, ['first_name', 'last_name', 'email'], true) ? ' required' : '';
    echo '<div class="uk-width-1-1"><label class="uk-form-label" for="'.e($fieldId).'">'.e($l).'</label><input class="uk-input" id="'.e($fieldId).'" name="'.e($n).'"'.($n==='email'?' type="email"':'').$required.'></div>';
}
echo '<div class="uk-width-1-1"><h3 class="uk-margin-small-bottom">Details</h3></div>';
echo '<div class="uk-width-1-2@m"><label class="uk-form-label" for="customerContactBirthday">Geburtstag</label><input class="uk-input" id="customerContactBirthday" type="date" name="birthday"></div>';
echo '<div class="uk-width-1-1"><div class="w-form-check-grid" role="group" aria-label="Kontaktrollen">';
echo '<label class="w-form-check"><input class="uk-checkbox" type="checkbox" name="is_primary"> <span>Hauptkontakt</span></label>';
echo '<label class="w-form-check"><input class="uk-checkbox" type="checkbox" name="is_offer_contact"> <span>Angebot</span></label>';
echo '<label class="w-form-check"><input class="uk-checkbox" type="checkbox" name="is_invoice_contact"> <span>Rechnung</span></label>';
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
})();
</script>
HTML;
echo '<script src="/assets/admin/offer-contact-signature-parser.js?v=a4d6098c1a73" defer></script>';

echo (new \App\Views\ViewRenderer())->render('shared/detail-pane', ['paneEntity'=>'customer-contacts', 'paneTitle'=>'Ansprechpartner bearbeiten']);
\page_end();
