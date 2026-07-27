<?php

\page_start('Ansprechpartner', 'Zentrale Suche und Anlage von Kunden-Ansprechpartnern');

if (isset($_GET['saved'])) { echo '<div class="uk-alert-success" uk-alert>Ansprechpartner wurde angelegt.</div>'; }
if (isset($_GET['deleted'])) { echo '<div class="uk-alert-success" uk-alert>Ansprechpartner wurde gelöscht und archiviert. Historische Verknüpfungen bleiben erhalten.</div>'; }
if (isset($_GET['address_book_queued'])) { echo '<div class="uk-alert-primary" uk-alert>Ansprechpartner wurde zur Adressbuch-Synchronisierung eingereiht.</div>'; }
if (isset($_GET['address_book_error'])) { echo '<div class="uk-alert-danger" uk-alert><strong>Adressbuch-Synchronisierung fehlgeschlagen.</strong>'.(!empty($_GET['reason']) ? '<br>Grund: '.e((string)$_GET['reason']) : '').(!empty($_GET['ref']) ? '<br>Fehlerreferenz: <code>'.e((string)$_GET['ref']).'</code>' : '').'</div>'; }
if (isset($_GET['address_book_bulk_queued'])) {
    $bulkTotal = max(0, (int)($_GET['total'] ?? 0));
    $bulkQueued = max(0, (int)($_GET['queued'] ?? 0));
    $bulkFailed = max(0, (int)($_GET['failed'] ?? 0));
    if ($bulkTotal === 0) {
        echo '<div class="uk-alert-primary" uk-alert>Es wurden keine aktiven Ansprechpartner bei Ihren zugeordneten Kunden gefunden.</div>';
    } elseif ($bulkFailed > 0) {
        echo '<div class="uk-alert-warning" uk-alert><strong>Synchronisierung teilweise eingereiht.</strong> '.e((string)$bulkQueued).' von '.e((string)$bulkTotal).' Kontakten wurden vorgemerkt; bei '.e((string)$bulkFailed).' Kontakten ist ein Fehler aufgetreten.</div>';
    } else {
        echo '<div class="uk-alert-primary" uk-alert><strong>Synchronisierung eingereiht.</strong> Alle '.e((string)$bulkQueued).' betreffenden Kontakte werden im Hintergrund verarbeitet.</div>';
    }
}
if (!empty($_GET['delete_error'])) { echo '<div class="uk-alert-danger" uk-alert>Ansprechpartner konnte nicht gelöscht werden.</div>'; }
if (isset($_GET['introduction_sent'])) { echo '<div class="uk-alert-success" uk-alert>Vorstellungsmail wurde gesendet und als Lead protokolliert.'.(!empty($_GET['lead_id']) ? ' <a href="/admin/leads/show?id='.(int)$_GET['lead_id'].'">Lead öffnen</a>' : '').'</div>'; }
if (($error ?? '') === 'customer') { echo '<div class="uk-alert-danger" uk-alert>Bitte ein gültiges Unternehmen auswählen.</div>'; }
if (($error ?? '') === 'save') { echo '<div class="uk-alert-danger" uk-alert><strong>Ansprechpartner konnte nicht gespeichert werden.</strong><br>Fehlerreferenz: <code>'.e((string)($_GET['ref'] ?? '')).'</code></div>'; }
if (!empty($tablesUnavailable)) {
    echo '<div class="uk-alert-warning" uk-alert>Die Kundentabellen sind noch nicht vollständig eingerichtet.</div>';
    \page_end();
    return;
}
if (($loadErrorReference ?? '') !== '') {
    echo '<div class="uk-alert-danger" uk-alert><strong>Ansprechpartner konnten nicht geladen werden.</strong><br>Fehlerreferenz: <code>'.e((string)$loadErrorReference).'</code></div>';
    \page_end();
    return;
}

$contactDisplayName = static function (array $row): string {
    $title = trim((string)($row['title'] ?? ''));
    $firstName = trim((string)($row['first_name'] ?? ''));
    $lastName = trim((string)($row['last_name'] ?? ''));
    $lastName = $title !== '' && $lastName !== '' ? $title.' '.$lastName : $lastName;
    $name = trim($lastName.($firstName !== '' ? ', '.$firstName : ''));
    if ($name === '') {
        $name = trim($title.' '.$firstName);
    }

    return $name !== '' ? $name : 'Ohne Namen';
};
$addressBookIsFieldSales = !empty($addressBookContext['is_field_sales']);
$addressBookAvailable = !empty($addressBookContext['available']);
$addressBookEligibleCustomers = array_fill_keys(array_map('intval', (array)($addressBookContext['eligible_customer_ids'] ?? [])), true);
$addressBookStatuses = (array)($addressBookContext['statuses'] ?? []);
$addressBookConnection = is_array($addressBookContext['connection'] ?? null) ? $addressBookContext['connection'] : [];
$addressBookEmail = trim((string)($addressBookConnection['microsoft_email'] ?? ''));
$addressBookConnectUrl = '/admin/leads/microsoft/connect?mode=contacts&return='.rawurlencode('/admin/customer-contacts');
if ($addressBookEmail !== '') { $addressBookConnectUrl .= '&login_hint='.rawurlencode($addressBookEmail); }

echo '<div class="uk-grid-large" uk-grid>';
echo '<div class="uk-width-1-1"><div class="uk-card uk-card-default uk-card-body w-card">';
if ($addressBookIsFieldSales) {
    if ($addressBookAvailable) {
        echo '<div class="uk-alert-primary" uk-alert><strong>Adressbuch-Synchronisierung aktiv.</strong> Zugeordnete Kundenkontakte werden beim Speichern automatisch eingereiht und im Hintergrund synchronisiert. Über das Aktualisieren-Symbol kann die Synchronisierung einzeln erneut vorgemerkt werden.'.($addressBookEmail !== '' ? '<br><span class="w-small">Microsoft-Konto: '.e($addressBookEmail).'</span>' : '')
            .'<form method="post" action="/admin/customer-contacts/address-book-sync-all" class="uk-margin-small-top" onsubmit="return confirm(&quot;Alle aktiven Ansprechpartner Ihrer zugeordneten Kunden zur Synchronisierung einreihen?&quot;);">'.csrf_field().'<button class="uk-button uk-button-primary uk-button-small" type="submit"><span uk-icon="refresh"></span> Alle Kontakte einreihen</button></form></div>';
    } else {
        echo '<div class="uk-alert-warning" uk-alert><strong>Adressbuchzugriff noch nicht freigegeben.</strong> Synchronisiert werden ausschließlich Kontakte von Kunden, bei denen Sie als „Außendienst Standard“ zugeordnet sind.<br><a class="uk-button uk-button-default uk-button-small uk-margin-small-top" href="'.e($addressBookConnectUrl).'">Adressbuch-Zugriff freigeben</a></div>';
    }
}
echo '<div class="uk-flex uk-flex-between uk-flex-middle uk-margin-small-bottom"><div><h2 class="uk-margin-remove">Ansprechpartner suchen</h2><div class="w-small w-muted">Livesuche über alle Ansprechpartner in der Datenbank. Die aktuell geöffnete Seite begrenzt die Suche nicht. Über das Mail-Icon kann eine Vorstellungsmail an den Kundenkontakt gesendet werden.</div></div><span id="customerContactCount" class="uk-label w-badge-inactive">'.(int)$contactTotal.' Kontakte</span></div>';
echo '<div id="customerContactPaginationTop">'.wenzel_admin_pagination_controls($pagination).'</div>';
echo '<div class="w-contact-toolbar"><input id="customerContactLiveSearch" class="uk-input" type="search" placeholder="Suche nach Kontakt, Unternehmen, E-Mail, Telefon, Rolle …" autocomplete="off"><div class="w-contact-filterbar" role="group" aria-label="Statusfilter"><button type="button" class="is-active" data-contact-status-filter="all">Alle</button><button type="button" data-contact-status-filter="active">Aktiv</button><button type="button" data-contact-status-filter="inactive">Inaktiv</button><button type="button" data-contact-status-filter="archived">Archiviert</button></div></div>';
echo '<div id="customerContactEmpty" class="uk-alert-primary" uk-alert hidden>Keine Ansprechpartner zur aktuellen Suche gefunden.</div>';
if (($error ?? '') === 'email_required') {
    echo '<div class="uk-alert-danger" uk-alert><strong>E-Mail ist Pflicht.</strong><br>Bitte eine gültige E-Mail-Adresse eintragen.</div>';
}
if (($error ?? '') === 'required_fields') {
    echo '<div class="uk-alert-danger" uk-alert><strong>Pflichtfelder fehlen.</strong><br>Anrede, Vorname, Nachname und E-Mail müssen gepflegt sein.</div>';
}
if (($error ?? '') === 'birthday') {
    echo '<div class="uk-alert-danger" uk-alert><strong>Geburtstag ungültig.</strong><br>Bitte ein gültiges Datum eintragen.</div>';
}
echo '<div class="uk-overflow-auto"><table class="uk-table uk-table-small uk-table-middle w-contact-worktable" id="customerContactsTable"><colgroup><col class="w-contact-col-contact"><col class="w-contact-col-company"><col class="w-contact-col-channels"><col class="w-contact-col-roles"><col class="w-contact-col-actions"></colgroup><thead><tr><th>Kontakt</th><th>Unternehmen</th><th>Kontaktwege</th><th>Rollen / Verwendung</th><th class="uk-text-right">Aktion</th></tr></thead><tbody id="customerContactsBody">';
foreach ($contacts as $r) {
    $name = $contactDisplayName($r);
    $jobParts = array_filter([trim((string)($r['position'] ?? '')), trim((string)($r['department'] ?? ''))], static fn($v) => $v !== '');
    $jobLine = implode(' · ', $jobParts);
    $search = mb_strtolower($name.' '.($r['customer_name'] ?? '').' '.($r['main_customer_number'] ?? '').' '.($r['email'] ?? '').' '.($r['phone'] ?? '').' '.($r['mobile'] ?? '').' '.($r['position'] ?? '').' '.($r['department'] ?? ''), 'UTF-8');
    $email = trim((string)($r['email'] ?? ''));
    $phone = trim((string)($r['phone'] ?? ''));
    $mobile = trim((string)($r['mobile'] ?? ''));
    $channels = [];
    if ($email !== '') { $channels[] = '<div class="w-contact-channel"><span uk-icon="mail"></span><a href="mailto:'.e($email).'">'.e($email).'</a></div>'; }
    if ($phone !== '') { $channels[] = '<div class="w-contact-channel"><span uk-icon="receiver"></span><span>'.e($phone).'</span></div>'; }
    if ($mobile !== '') { $channels[] = '<div class="w-contact-channel"><span uk-icon="phone"></span><span>'.e($mobile).'</span></div>'; }
    if (!$channels) { $channels[] = '<span class="w-small w-muted">Keine Kontaktdaten</span>'; }
    $roles = [];
    if ((int)($r['is_primary'] ?? 0) === 1) { $roles[] = '<span class="w-contact-role">Hauptkontakt</span>'; }
    if ((int)($r['is_offer_contact'] ?? 0) === 1) { $roles[] = '<span class="w-contact-role">Angebot</span>'; }
    if ((int)($r['is_invoice_contact'] ?? 0) === 1) { $roles[] = '<span class="w-contact-role">Rechnung</span>'; }
    if ((int)($r['is_operations_contact'] ?? 0) === 1) { $roles[] = '<span class="w-contact-role">Dispo</span>'; }
    if (!$roles) { $roles[] = '<span class="w-contact-role is-muted">keine Rolle</span>'; }
    $status = (string)($r['status'] ?? 'active');
    $statusLabel = ['active'=>'Aktiv','inactive'=>'Inaktiv','archived'=>'Archiviert'][$status] ?? $status;
    $statusClass = $status === 'active' ? 'is-active' : ($status === 'archived' ? 'is-archived' : 'is-inactive');
    $introButton = filter_var($email, FILTER_VALIDATE_EMAIL) ? '<a class="uk-button uk-button-default uk-button-small" href="/admin/customer-contact/introduction?id='.(int)$r['id'].'" title="Vorstellung senden"><span uk-icon="mail"></span><span class="uk-visible@m"> Vorstellung</span></a>' : '<button class="uk-button uk-button-default uk-button-small w-contact-disabled" disabled title="Keine E-Mail-Adresse"><span uk-icon="mail"></span><span class="uk-visible@m"> Vorstellung</span></button>';
    $addressBookButton = '';
    $addressBookStatus = '';
    if ($addressBookIsFieldSales && isset($addressBookEligibleCustomers[(int)$r['customer_id']])) {
        $syncRow = is_array($addressBookStatuses[(int)$r['id']] ?? null) ? $addressBookStatuses[(int)$r['id']] : [];
        $lastStatus = (string)($syncRow['last_status'] ?? 'never');
        $queueStatus = (string)($syncRow['queue_status'] ?? '');
        $addressBookStatus = in_array($queueStatus, ['queued', 'running'], true)
            ? '<span class="w-contact-role is-muted">Sync vorgemerkt</span>'
            : ($queueStatus === 'failed'
                ? '<span class="w-contact-role is-muted">Sync fehlgeschlagen</span>'
                : ($lastStatus === 'synced'
            ? '<span class="w-contact-role">Adressbuch aktuell</span>'
            : ($lastStatus === 'error' ? '<span class="w-contact-role is-muted">Sync fehlgeschlagen</span>' : '<span class="w-contact-role is-muted">Nicht synchronisiert</span>')));
        if ($addressBookAvailable) {
            $addressBookButton = '<form method="post" action="/admin/customer-contact/address-book-sync" class="uk-display-inline">'.csrf_field().'<input type="hidden" name="id" value="'.(int)$r['id'].'"><input type="hidden" name="customer_id" value="'.(int)$r['customer_id'].'"><input type="hidden" name="return_to" value="list"><button class="wc-button wc-button--secondary wc-button--small wc-button--icon" type="submit" title="Mit Microsoft-Adressbuch synchronisieren" aria-label="Mit Microsoft-Adressbuch synchronisieren"><span uk-icon="refresh" aria-hidden="true"></span></button></form>';
        }
    }
    $editUrl = '/admin/customer-contact/edit?customer_id='.(int)$r['customer_id'].'&id='.(int)$r['id'];
    echo '<tr data-contact-search="'.e($search).'" data-contact-status="'.e($status).'" data-row-link="'.e($editUrl).'">';
    $companyInfo = '<div class="w-contact-companyline"><a href="/admin/customers/show?id='.(int)$r['customer_id'].'">'.e((string)$r['customer_name']).'</a></div><div class="w-contact-companymeta">'.(($r['main_customer_number'] ?? '') !== '' ? 'Kundennr. '.e((string)$r['main_customer_number']) : 'Keine Kundennummer').(($r['customer_city'] ?? '') !== '' ? ' · '.e((string)$r['customer_city']) : '').'</div>';
    echo '<td><div class="w-contact-main"><div class="w-contact-name-row"><span class="w-contact-name">'.e($name).'</span><span class="w-contact-status '.$statusClass.'">'.e($statusLabel).'</span></div>'.($jobLine !== '' ? '<div class="w-contact-sub">'.e($jobLine).'</div>' : '<div class="w-contact-sub">Funktion/Abteilung nicht gepflegt</div>').'</div></td>';
    echo '<td><div class="w-contact-companycell">'.$companyInfo.'</div></td>';
    echo '<td><div class="w-contact-channels">'.implode('', $channels).'</div></td>';
    echo '<td><div class="w-contact-rolepanel"><div class="w-contact-role-badges">'.implode('', $roles).$addressBookStatus.'</div><div class="w-contact-notehint">'.($email !== '' ? 'Vorstellung möglich' : 'Keine E-Mail für Vorstellung').'</div></div></td>';
    $deleteButton = $status !== 'archived' ? '<form method="post" action="/admin/customer-contact/delete" class="uk-display-inline" onsubmit="return confirm(&quot;Ansprechpartner wirklich löschen? Der Kontakt wird archiviert; historische Verknüpfungen bleiben erhalten.&quot;);">'.csrf_field().'<input type="hidden" name="id" value="'.(int)$r['id'].'"><input type="hidden" name="customer_id" value="'.(int)$r['customer_id'].'"><input type="hidden" name="return_to" value="list"><button class="wc-button wc-button--danger wc-button--small wc-button--icon" type="submit" aria-label="Ansprechpartner löschen" title="Ansprechpartner löschen"><span uk-icon="trash" aria-hidden="true"></span></button></form>' : '';
    echo '<td><div class="w-contact-actions w-table-actions">'.$introButton.$addressBookButton.'<a class="wc-button wc-button--secondary wc-button--small wc-button--icon" href="'.e($editUrl).'" title="Bearbeiten" aria-label="Ansprechpartner bearbeiten"><span uk-icon="pencil" aria-hidden="true"></span></a>'.$deleteButton.'</div></td>';
    echo '</tr>';
}
if (!$contacts) { echo '<tr><td colspan="5" class="w-muted">Noch keine Ansprechpartner vorhanden.</td></tr>'; }
echo '</tbody></table></div><div id="customerContactPaginationBottom">'.wenzel_admin_pagination_controls($pagination).'</div></div></div>';

echo '<div class="uk-width-1-1"><form method="post" class="uk-card uk-card-default uk-card-body w-card w-customer-contact-create-form">'.csrf_field();
echo '<h2 class="uk-margin-remove">Ansprechpartner anlegen</h2><div class="w-small w-muted uk-margin-small-bottom">Direkt einem Unternehmen zuordnen.</div>';
echo '<div class="uk-alert-primary" uk-alert>Bitte den Kontakt so vollständig wie möglich befüllen. Anrede, Vorname, Nachname und E-Mail sind Pflicht.</div>';
echo '<div class="uk-width-1-1"><div class="w-signature-parser-box js-contact-signature-parser"><label>Signatur des Kunden einfügen</label><textarea class="uk-textarea" rows="6" data-signature-source data-editorjs="off" data-plain-text="1" placeholder="Kundensignatur hier einfügen, z. B. aus einer E-Mail …"></textarea><div class="w-signature-parser-actions"><button class="uk-button uk-button-default uk-button-small" type="button" data-signature-parse><span uk-icon="bolt"></span> Kontaktdaten aus Signatur auslesen</button><span class="w-small w-muted" data-signature-status>Die Felder darunter können danach manuell korrigiert werden.</span></div></div></div>';

echo '<div class="uk-margin-small"><label class="uk-form-label" for="customerContactCustomerSearch">Unternehmen</label>';
echo '<div class="w-linked-select w-customer-contact-customer-select">';
echo '<input class="uk-input" id="customerContactCustomerSearch" type="search" autocomplete="off" placeholder="Unternehmen oder Kundennummer suchen …" required>';
echo '<input type="hidden" name="customer_id" id="customerContactCustomerId" value="">';
echo '<div class="w-lead-live-results" id="customerContactCustomerResults"></div>';
echo '<div class="w-lead-selected-value" id="customerContactCustomerSelected">Kein Unternehmen ausgewählt</div>';
echo '<div class="w-small w-muted uk-margin-small-top">Die Suche lädt maximal 20 passende Unternehmen direkt aus der Kundendatenbank.</div></div></div>';
echo '<div class="uk-grid-small uk-margin-small-top" uk-grid>';
echo '<div class="uk-width-1-2"><label class="uk-form-label" for="customerContactSalutation">Anrede</label><select class="uk-select" id="customerContactSalutation" name="salutation" required><option value=""></option><option value="frau">Frau</option><option value="herr">Herr</option><option value="divers">Divers</option></select></div>';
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
echo '</div><div class="uk-margin"><button class="uk-button w-primary">Ansprechpartner speichern</button></div></form></div></div>';

echo '<script type="application/json" id="customerContactCsrfToken">'.json_encode(csrf_token(), JSON_UNESCAPED_SLASHES).'</script>';
echo <<<'HTML'
<script id="w-customer-contacts-page-v1345">
(function(){
  function escapeHtml(value){return String(value==null?'':value).replace(/[&<>'"]/g,function(ch){return {'&':'&amp;','<':'&lt;','>':'&gt;',"'":'&#039;','"':'&quot;'}[ch];});}
  function contactName(item){
    var title=String(item.title||'').trim();
    var first=String(item.first_name||'').trim();
    var last=String(item.last_name||'').trim();
    if(title&&last){last=title+' '+last;}
    var name=(last+(first?', '+first:'')).trim();
    if(!name){name=(title+' '+first).trim();}
    return name||'Ohne Namen';
  }
  function validEmail(value){return /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(String(value||'').trim());}
  function renderContactRow(item){
var name=contactName(item);
var job=[String(item.position||'').trim(),String(item.department||'').trim()].filter(Boolean).join(' · ');
var status=String(item.status||'active');
var statusLabels={active:'Aktiv',inactive:'Inaktiv',archived:'Archiviert'};
var statusClass=status==='active'?'is-active':(status==='archived'?'is-archived':'is-inactive');
var email=String(item.email||'').trim(), phone=String(item.phone||'').trim(), mobile=String(item.mobile||'').trim();
var channels=[];
if(email){channels.push('<div class="w-contact-channel"><span uk-icon="mail"></span><a href="'+escapeHtml(encodeURI('mailto:'+email))+'">'+escapeHtml(email)+'</a></div>');}
if(phone){channels.push('<div class="w-contact-channel"><span uk-icon="receiver"></span><span>'+escapeHtml(phone)+'</span></div>');}
if(mobile){channels.push('<div class="w-contact-channel"><span uk-icon="phone"></span><span>'+escapeHtml(mobile)+'</span></div>');}
if(!channels.length){channels.push('<span class="w-small w-muted">Keine Kontaktdaten</span>');}
var roles=[];
if(Number(item.is_primary)===1){roles.push('<span class="w-contact-role">Hauptkontakt</span>');}
if(Number(item.is_offer_contact)===1){roles.push('<span class="w-contact-role">Angebot</span>');}
if(Number(item.is_invoice_contact)===1){roles.push('<span class="w-contact-role">Rechnung</span>');}
if(Number(item.is_operations_contact)===1){roles.push('<span class="w-contact-role">Dispo</span>');}
if(!roles.length){roles.push('<span class="w-contact-role is-muted">keine Rolle</span>');}
var customerId=Number(item.customer_id)||0, contactId=Number(item.id)||0;
var customerName=String(item.customer_name||'').trim()||'Ohne Unternehmen';
var customerLink=customerId>0?'<a href="/admin/customers/show?id='+customerId+'">'+escapeHtml(customerName)+'</a>':escapeHtml(customerName);
var number=String(item.main_customer_number||'').trim(), city=String(item.customer_city||'').trim();
var companyMeta=(number?'Kundennr. '+escapeHtml(number):'Keine Kundennummer')+(city?' · '+escapeHtml(city):'');
var intro=validEmail(email)
  ? '<a class="uk-button uk-button-default uk-button-small" href="/admin/customer-contact/introduction?id='+contactId+'" title="Vorstellung senden"><span uk-icon="mail"></span><span class="uk-visible@m"> Vorstellung</span></a>'
  : '<button class="uk-button uk-button-default uk-button-small w-contact-disabled" disabled title="Keine E-Mail-Adresse"><span uk-icon="mail"></span><span class="uk-visible@m"> Vorstellung</span></button>';
var editUrl='/admin/customer-contact/edit?customer_id='+customerId+'&id='+contactId;
var edit='<a class="wc-button wc-button--secondary wc-button--small wc-button--icon" href="'+editUrl+'" title="Bearbeiten" aria-label="Ansprechpartner bearbeiten"><span uk-icon="pencil" aria-hidden="true"></span></a>';
var remove=status!=='archived'?'<form method="post" action="/admin/customer-contact/delete" class="uk-display-inline" onsubmit="return confirm(\'Ansprechpartner wirklich löschen? Der Kontakt wird archiviert; historische Verknüpfungen bleiben erhalten.\');"><input type="hidden" name="_csrf" value="'+escapeHtml(customerContactCsrf)+'"><input type="hidden" name="id" value="'+contactId+'"><input type="hidden" name="customer_id" value="'+customerId+'"><input type="hidden" name="return_to" value="list"><button class="wc-button wc-button--danger wc-button--small wc-button--icon" type="submit" aria-label="Ansprechpartner löschen" title="Ansprechpartner löschen"><span uk-icon="trash" aria-hidden="true"></span></button></form>':'';
return '<tr data-contact-status="'+escapeHtml(status)+'" data-row-link="'+escapeHtml(editUrl)+'">'
  +'<td><div class="w-contact-main"><div class="w-contact-name-row"><span class="w-contact-name">'+escapeHtml(name)+'</span><span class="w-contact-status '+statusClass+'">'+escapeHtml(statusLabels[status]||status)+'</span></div>'
  +(job?'<div class="w-contact-sub">'+escapeHtml(job)+'</div>':'<div class="w-contact-sub">Funktion/Abteilung nicht gepflegt</div>')
  +'</div></td>'
  +'<td><div class="w-contact-companycell"><div class="w-contact-companyline">'+customerLink+'</div><div class="w-contact-companymeta">'+companyMeta+'</div></div></td>'
  +'<td><div class="w-contact-channels">'+channels.join('')+'</div></td>'
  +'<td><div class="w-contact-rolepanel"><div class="w-contact-role-badges">'+roles.join('')+'</div><div class="w-contact-notehint">'+(email?'Vorstellung möglich':'Keine E-Mail für Vorstellung')+'</div></div></td>'
  +'<td><div class="w-contact-actions w-table-actions">'+intro+edit+remove+'</div></td></tr>';
  }

  var input=document.getElementById('customerContactLiveSearch');
  var customerContactCsrfNode=document.getElementById('customerContactCsrfToken');
  var customerContactCsrf=customerContactCsrfNode?JSON.parse(customerContactCsrfNode.textContent||'""'):'';
  var table=document.getElementById('customerContactsTable');
  var body=document.getElementById('customerContactsBody')||(table?table.querySelector('tbody'):null);
  var count=document.getElementById('customerContactCount');
  var empty=document.getElementById('customerContactEmpty');
  var paginationTop=document.getElementById('customerContactPaginationTop');
  var paginationBottom=document.getElementById('customerContactPaginationBottom');
  var filterButtons=Array.prototype.slice.call(document.querySelectorAll('[data-contact-status-filter]'));
  var statusFilter='all', searchPage=1, searchPerPage=parseInt(new URLSearchParams(window.location.search).get('per_page')||'25',10);
  if([25,50,100].indexOf(searchPerPage)===-1){searchPerPage=25;}
  var searchTimer=null, searchController=null;
  var staticRows=body?body.innerHTML:'', staticCount=count?count.textContent:'', staticTop=paginationTop?paginationTop.innerHTML:'', staticBottom=paginationBottom?paginationBottom.innerHTML:'';

  function searchActive(){return !!(input&&String(input.value||'').trim())||statusFilter!=='all';}
  function refreshUi(){if(window.UIkit&&typeof window.UIkit.update==='function'){window.UIkit.update();}}
  function restoreStatic(){
if(searchController){searchController.abort();searchController=null;}
if(body){body.innerHTML=staticRows;}
if(count){count.textContent=staticCount;}
if(paginationTop){paginationTop.innerHTML=staticTop;}
if(paginationBottom){paginationBottom.innerHTML=staticBottom;}
if(empty){empty.hidden=true;empty.textContent='Keine Ansprechpartner zur aktuellen Suche gefunden.';}
refreshUi();
  }
  function paginationHtml(meta){
var total=Number(meta.total)||0,page=Number(meta.page)||1,pages=Math.max(1,Number(meta.pages)||1),from=Number(meta.from)||0,to=Number(meta.to)||0,perPage=Number(meta.per_page)||25;
var html='<div class="w-paginationbar"><div class="w-pagination-meta">'+from+'–'+to+' von '+total+'</div>';
html+='<div class="w-pagination-size"><label>Einträge pro Seite</label><select class="uk-select uk-form-small" data-contact-search-per-page>';
[25,50,100].forEach(function(option){html+='<option value="'+option+'"'+(option===perPage?' selected':'')+'>'+option+'</option>';});
html+='</select></div><div class="w-pagination-links">';
html+='<button type="button" class="uk-button uk-button-default uk-button-small" data-contact-search-page="'+(page-1)+'"'+(page<=1?' disabled':'')+'>‹ Zurück</button>';
var start=Math.max(1,page-2),end=Math.min(pages,page+2);
if(start>1){html+='<button type="button" class="uk-button uk-button-default uk-button-small" data-contact-search-page="1">1</button>';if(start>2){html+='<span class="w-pagination-ellipsis">…</span>';}}
for(var i=start;i<=end;i++){html+='<button type="button" class="uk-button '+(i===page?'uk-button-primary':'uk-button-default')+' uk-button-small" data-contact-search-page="'+i+'"'+(i===page?' disabled':'')+'>'+i+'</button>';}
if(end<pages){if(end<pages-1){html+='<span class="w-pagination-ellipsis">…</span>';}html+='<button type="button" class="uk-button uk-button-default uk-button-small" data-contact-search-page="'+pages+'">'+pages+'</button>';}
html+='<button type="button" class="uk-button uk-button-default uk-button-small" data-contact-search-page="'+(page+1)+'"'+(page>=pages?' disabled':'')+'>Weiter ›</button></div></div>';
return html;
  }
  function renderSearchResult(data){
var items=data&&Array.isArray(data.items)?data.items:[], meta=data&&data.pagination?data.pagination:{total:0,page:1,pages:1,per_page:searchPerPage,from:0,to:0};
if(body){body.innerHTML=items.map(renderContactRow).join('');}
if(count){count.textContent=(Number(meta.total)||0)+' Treffer';}
var pager=paginationHtml(meta);
if(paginationTop){paginationTop.innerHTML=pager;}
if(paginationBottom){paginationBottom.innerHTML=pager;}
if(empty){empty.hidden=(Number(meta.total)||0)!==0;empty.textContent='Keine Ansprechpartner zur aktuellen Suche gefunden.';}
refreshUi();
  }
  function loadContacts(){
if(!input||!body){return;}
if(!searchActive()){restoreStatic();return;}
if(searchController){searchController.abort();}
searchController=new AbortController();
if(count){count.textContent='Suche …';}
if(empty){empty.hidden=true;}
var url='/admin/customer-contacts/search?q='+encodeURIComponent(String(input.value||'').trim())+'&status='+encodeURIComponent(statusFilter)+'&page='+searchPage+'&per_page='+searchPerPage;
fetch(url,{headers:{'Accept':'application/json'},signal:searchController.signal})
  .then(function(response){return response.json().catch(function(){throw new Error('Ungültige Serverantwort');}).then(function(data){if(!response.ok||!data||data.ok!==true){var err=new Error('Suche fehlgeschlagen');err.reference=data&&data.reference?data.reference:'';throw err;}return data;});})
  .then(renderSearchResult)
  .catch(function(error){
    if(error&&error.name==='AbortError'){return;}
    if(body){body.innerHTML='';}
    if(count){count.textContent='Suche fehlgeschlagen';}
    if(paginationTop){paginationTop.innerHTML='';}
    if(paginationBottom){paginationBottom.innerHTML='';}
    if(empty){empty.hidden=false;empty.textContent='Ansprechpartner konnten nicht durchsucht werden.'+(error&&error.reference?' Fehlerreferenz: '+error.reference:'');}
  });
  }
  function scheduleSearch(resetPage){
if(resetPage){searchPage=1;}
window.clearTimeout(searchTimer);
searchTimer=window.setTimeout(loadContacts,220);
  }
  function paginationEvent(event){
var pageButton=event.target.closest('[data-contact-search-page]');
if(pageButton&&!pageButton.disabled){searchPage=Math.max(1,parseInt(pageButton.getAttribute('data-contact-search-page')||'1',10));loadContacts();}
  }
  function paginationChange(event){
if(event.target.matches('[data-contact-search-per-page]')){searchPerPage=parseInt(event.target.value||'25',10);searchPage=1;loadContacts();}
  }
  if(input&&table&&body){
input.addEventListener('input',function(){scheduleSearch(true);});
filterButtons.forEach(function(btn){
  btn.addEventListener('click',function(){
    statusFilter=btn.getAttribute('data-contact-status-filter')||'all';
    filterButtons.forEach(function(b){b.classList.remove('is-active');});
    btn.classList.add('is-active');
    scheduleSearch(true);
  });
});
[paginationTop,paginationBottom].forEach(function(box){if(box){box.addEventListener('click',paginationEvent);box.addEventListener('change',paginationChange);}});
  }

  var customerInput=document.getElementById('customerContactCustomerSearch');
  var customerId=document.getElementById('customerContactCustomerId');
  var customerResults=document.getElementById('customerContactCustomerResults');
  var customerSelected=document.getElementById('customerContactCustomerSelected');
  var timer=null, controller=null;
  function closeResults(){if(customerResults){customerResults.innerHTML='';customerResults.classList.remove('is-open');}}
  function chooseCustomer(item){
customerId.value=String(item.id||'');
customerInput.value=String(item.display||item.name||'');
customerSelected.textContent=String(item.display||item.name||'Kein Unternehmen ausgewählt');
customerInput.setCustomValidity('');
closeResults();
  }
  function renderHint(text){
if(!customerResults){return;}
customerResults.innerHTML='';
var div=document.createElement('div');
div.className='w-live-result-empty';
div.textContent=text;
customerResults.appendChild(div);
customerResults.classList.add('is-open');
  }
  function loadCustomers(){
var q=String(customerInput.value||'').trim();
if(q.length<2){renderHint('Mindestens 2 Zeichen eingeben.');return;}
if(controller){controller.abort();}
controller=new AbortController();
renderHint('Unternehmen werden gesucht …');
fetch('/admin/customers/search?q='+encodeURIComponent(q),{headers:{'Accept':'application/json'},signal:controller.signal})
  .then(function(response){if(!response.ok){throw new Error('HTTP '+response.status);}return response.json();})
  .then(function(data){
    customerResults.innerHTML='';
    var items=data&&data.ok&&Array.isArray(data.items)?data.items:[];
    if(!items.length){renderHint('Kein passendes Unternehmen gefunden.');return;}
    items.forEach(function(item){
      var button=document.createElement('button');
      button.type='button';
      button.className='w-lead-live-result';
      var strong=document.createElement('strong');
      strong.textContent=String(item.name||item.display||'Unternehmen');
      button.appendChild(strong);
      if(item.subline){var span=document.createElement('span');span.textContent=String(item.subline);button.appendChild(span);}
      button.addEventListener('click',function(){chooseCustomer(item);});
      customerResults.appendChild(button);
    });
    customerResults.classList.add('is-open');
  })
  .catch(function(error){if(error&&error.name==='AbortError'){return;}renderHint('Unternehmenssuche konnte nicht geladen werden.');});
  }
  if(customerInput&&customerId&&customerResults){
customerInput.addEventListener('input',function(){
  customerId.value='';
  if(customerSelected){customerSelected.textContent='Kein Unternehmen ausgewählt';}
  customerInput.setCustomValidity('');
  window.clearTimeout(timer);
  timer=window.setTimeout(loadCustomers,250);
});
customerInput.addEventListener('focus',function(){if(String(customerInput.value||'').trim().length>=2){loadCustomers();}});
document.addEventListener('click',function(event){var box=customerInput.closest('.w-customer-contact-customer-select');if(box&&!box.contains(event.target)){closeResults();}});
var form=customerInput.closest('form');
if(form){form.addEventListener('submit',function(event){if(!customerId.value){event.preventDefault();customerInput.setCustomValidity('Bitte ein Unternehmen aus der Livesuche auswählen.');customerInput.reportValidity();}});}
  }
})();
</script>
HTML;

echo <<<'HTML'
<script id="w-contact-signature-parser-v1264">
(function(){
  if(window.wenzelContactSignatureParserLoaded){return;}
  window.wenzelContactSignatureParserLoaded=true;
  function normLine(v){return String(v||'').replace(/\u00a0/g,' ').replace(/^[\s\-–—•|]+/,'').replace(/[\s|]+$/,'').trim();}
  function setField(form,name,value){
value=String(value||'').trim(); if(!value){return false;}
var field=form.querySelector('[name="'+name+'"]'); if(!field){return false;}
field.value=value; field.dispatchEvent(new Event('input',{bubbles:true})); field.dispatchEvent(new Event('change',{bubbles:true})); return true;
  }
  function cleanPhone(v){
v=String(v||'').replace(/\s*(E-?Mail|Mail|Telefon|Tel\.?|Phone|Mobil|Mobile|Handy|GSM|Fax)\s*:?\s*/ig,' ');
var m=v.match(/(?:\+|00)?\d[\d\s()\/\-.]{5,}\d/g); if(!m){return '';}
return m.sort(function(a,b){return b.length-a.length;})[0].replace(/\s+/g,' ').trim();
  }
  function looksLikeCompanyOrAddress(line){
return /(gmbh|gesmbh|kg\b|ag\b|e\.u\.|llc|ltd|inc\b|logistics|spedition|transport|straße|strasse|str\.|gasse|weg\b|platz\b|office|headquarters|www\.|http|uid|fn\b|firmenbuch|gericht|bank|iban|bic|disclaimer|confidential|vertraulich|austria|österreich|deutschland|tel\.|telefon|mobile|mobil|handy|fax|@)/i.test(line) || /\b\d{4,5}\b/.test(line);
  }
  function extractEmail(text){var m=String(text||'').match(/[A-Z0-9._%+\-]+@[A-Z0-9.\-]+\.[A-Z]{2,}/i); return m ? m[0].trim().toLowerCase() : '';}
  function extractPhones(lines){
var candidates=[]; lines.forEach(function(line){var p=cleanPhone(line); if(p){candidates.push({line:line,phone:p});}});
var mobile='', phone='';
candidates.forEach(function(c){
  if(!mobile && /(mobil|mobile|handy|cell|gsm|\bm\s*[:.])/i.test(c.line)){mobile=c.phone;}
  if(!phone && /(tel|telefon|phone|direct|durchwahl|\bt\s*[:.])/i.test(c.line) && !/(mobil|mobile|handy|cell|gsm)/i.test(c.line)){phone=c.phone;}
});
if(!mobile){var mob=candidates.find(function(c){return /(\+\s*43|0043|0)\s*[\/\-. ]?6\d{2}/.test(c.phone);}); if(mob){mobile=mob.phone;}}
if(!phone){var tel=candidates.find(function(c){return c.phone && c.phone!==mobile;}); if(tel){phone=tel.phone;}}
return {phone:phone,mobile:mobile};
  }
  function extractName(lines){
var skip=/^(mit freundlichen grüßen|freundliche grüße|best regards|kind regards|beste grüße|viele grüße|lg|mfg)$/i;
var titleTokens=['Dr.','Dr','Mag.','Mag','Ing.','Ing','DI','Dipl.-Ing.','Dipl.-Ing','Prof.','Prof','MBA','MSc','BSc','BA','MA','LL.M.','LLM'];
for(var i=0;i<lines.length;i++){
  var line=lines[i]; if(!line || skip.test(line) || looksLikeCompanyOrAddress(line)){continue;}
  if(/\d|@|www\.|http/i.test(line)){continue;}
  var compact=line.replace(/[,;|]+/g,' ').replace(/\s+/g,' ').trim();
  var tokens=compact.split(' ').filter(Boolean);
  if(tokens.length<2 || tokens.length>7){continue;}
  var letters=tokens.filter(function(t){return /[A-Za-zÄÖÜäöüß]/.test(t);});
  if(letters.length<2){continue;}
  var tks=tokens.slice(); var titles=[];
  while(tks.length && titleTokens.indexOf(tks[0].replace(/,$/,''))!==-1){titles.push(tks.shift().replace(/,$/,''));}
  if(tks.length<2){continue;}
  return {line:line,index:i,title:titles.join(' '),first:tks.shift(),last:tks.join(' ')};
}
return {line:'',index:-1,title:'',first:'',last:''};
  }
  function extractRole(lines,nameIndex){
var roleWords=/(sales|manager|leitung|leiter|head|geschäftsführung|prokurist|einkauf|vertrieb|disposition|dispo|logistik|customer service|assistenz|innendienst|außendienst|aussendienst|key account|account|operations|export|import|warehouse|lager)/i;
var position='', department='';
lines.forEach(function(line,idx){
  if(idx===nameIndex || looksLikeCompanyOrAddress(line)){return;}
  if(!position && roleWords.test(line) && line.length<90){position=line;}
  if(!department && /(abteilung|department|team|bereich|vertrieb|einkauf|logistik|disposition|dispo|sales|operations|export|import|lager|warehouse)/i.test(line) && line.length<90){department=line.replace(/^(abteilung|department|team|bereich)\s*:?\s*/i,'').trim();}
});
if(!position && nameIndex>=0){
  for(var i=nameIndex+1;i<Math.min(lines.length,nameIndex+4);i++){
    var l=lines[i]; if(l && !looksLikeCompanyOrAddress(l) && !/\d|@|www\.|http/i.test(l) && l.length<90){position=l; break;}
  }
}
if(department && position && department.toLowerCase()===position.toLowerCase()){department='';}
return {position:position,department:department};
  }
  function parseSignature(text){
var raw=String(text||'');
var lines=raw.replace(/\r/g,'\n').split('\n').map(normLine).filter(Boolean);
var email=extractEmail(raw), phones=extractPhones(lines), name=extractName(lines), role=extractRole(lines,name.index);
var salutation='';
if(name.line){
  var before=raw.slice(0, raw.indexOf(name.line)+name.line.length);
  if(new RegExp('\\bFrau\\s+'+name.first.replace(/[.*+?^${}()|[\]\\]/g,'\\$&'),'i').test(before)){salutation='frau';}
  if(new RegExp('\\bHerr\\s+'+name.first.replace(/[.*+?^${}()|[\]\\]/g,'\\$&'),'i').test(before)){salutation='herr';}
}
return {salutation:salutation,title:name.title,first_name:name.first,last_name:name.last,position:role.position,department:role.department,email:email,phone:phones.phone,mobile:phones.mobile};
  }
  function stripHtml(html){
var box=document.createElement('div'); box.innerHTML=String(html||'').replace(/<br\s*\/?>(?=.)/gi,'\n');
return String(box.textContent||box.innerText||'').replace(/\u00a0/g,' ').trim();
  }
  function editorDataToText(data){
if(!data || !Array.isArray(data.blocks)){return '';}
return data.blocks.map(function(block){
  var d=block && block.data ? block.data : {};
  if(block.type==='list' && Array.isArray(d.items)){
    return d.items.map(function(item){return stripHtml(typeof item==='string'?item:(item&&item.content?item.content:''));}).filter(Boolean).join('\n');
  }
  return stripHtml(d.text || d.content || d.caption || '');
}).filter(Boolean).join('\n');
  }
  function readSignatureText(source){
if(!source){return Promise.resolve('');}
var direct=String(source.value||'').trim();
if(direct){return Promise.resolve(direct);}
if(source._wenzelEditorJS && typeof source._wenzelEditorJS.save==='function'){
  return source._wenzelEditorJS.save().then(function(data){
    var text=editorDataToText(data);
    if(text){source.value=text;}
    return text;
  }).catch(function(){return direct;});
}
var holder=source.nextElementSibling;
if(holder && holder.classList && holder.classList.contains('w-editorjs-holder')){
  var text=String(holder.innerText||'').trim();
  if(text){source.value=text; return Promise.resolve(text);}
}
return Promise.resolve(direct);
  }
  document.addEventListener('click',function(ev){
var btn=ev.target.closest('[data-signature-parse]'); if(!btn){return;}
var block=btn.closest('.js-contact-signature-parser'); var form=btn.closest('form'); if(!block||!form){return;}
var source=block.querySelector('[data-signature-source]'); var status=block.querySelector('[data-signature-status]');
if(status){status.textContent='Signatur wird ausgelesen …';status.className='w-small w-muted';}
readSignatureText(source).then(function(text){
  if(!String(text||'').trim()){if(status){status.textContent='Bitte zuerst eine Signatur einfügen.';status.className='w-small w-signature-parser-warn';} return;}
  var data=parseSignature(text); var count=0;
  Object.keys(data).forEach(function(k){if(setField(form,k,data[k])){count++;}});
  if(status){status.textContent=count>0 ? (count+' Feld(er) automatisch befüllt. Bitte kurz prüfen.') : 'Es konnten keine eindeutigen Kontaktdaten erkannt werden.'; status.className='w-small '+(count>0?'w-signature-parser-hit':'w-signature-parser-warn');}
});
  });
})();
</script>
HTML;

\page_end();
