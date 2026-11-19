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
if (isset($_GET['introduction_sent'])) { echo '<div class="uk-alert-success" uk-alert>Vorstellungsmail wurde gesendet und als Lead protokolliert.'.(!empty($_GET['lead_id']) ? ' <a href="/system/leads/show?id='.(int)$_GET['lead_id'].'">Lead öffnen</a>' : '').'</div>'; }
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

$contactDisplayName = static fn(array $row): string => \App\Services\PersonNameService::listLabel($row) ?: 'Ohne Namen';
$addressBookIsFieldSales = !empty($addressBookContext['is_field_sales']);
$addressBookAvailable = !empty($addressBookContext['available']);
$addressBookEligibleCustomers = array_fill_keys(array_map('intval', (array)($addressBookContext['eligible_customer_ids'] ?? [])), true);
$addressBookStatuses = (array)($addressBookContext['statuses'] ?? []);
$addressBookConnection = is_array($addressBookContext['connection'] ?? null) ? $addressBookContext['connection'] : [];
$addressBookEmail = trim((string)($addressBookConnection['microsoft_email'] ?? ''));
$addressBookConnectUrl = '/system/leads/microsoft/connect?mode=contacts&return='.rawurlencode('/system/customer-contacts');
if ($addressBookEmail !== '') { $addressBookConnectUrl .= '&login_hint='.rawurlencode($addressBookEmail); }

echo '<div class="w-actionbar"><div class="w-contact-toolbar uk-flex-1"><input id="customerContactLiveSearch" class="uk-input" type="search" placeholder="Suche nach Kontakt, Unternehmen, E-Mail, Telefon, Rolle …" autocomplete="off"><div class="w-contact-filterbar" role="group" aria-label="Statusfilter"><button type="button" class="is-active" data-contact-status-filter="all">Alle</button><button type="button" data-contact-status-filter="active">Aktiv</button><button type="button" data-contact-status-filter="inactive">Inaktiv</button><button type="button" data-contact-status-filter="archived">Archiviert</button></div></div><div class="w-actions">';
if ($addressBookIsFieldSales && $addressBookAvailable) {
    echo '<form method="post" action="/system/customer-contacts/address-book-sync-all" class="uk-margin-remove" onsubmit="return confirm(&quot;Alle aktiven Ansprechpartner Ihrer zugeordneten Kunden zur Synchronisierung einreihen?&quot;);">'.csrf_field().'<button class="uk-button uk-button-default" type="submit"><span uk-icon="refresh"></span> Alle Kontakte einreihen</button></form>';
}
echo '<a class="wc-button wc-button--primary" href="/system/customer-contact/create"><span uk-icon="plus" aria-hidden="true"></span> Ansprechpartner anlegen</a></div></div>';

if ($addressBookIsFieldSales && !$addressBookAvailable) {
    echo '<div class="uk-alert-warning" uk-alert><strong>Adressbuchzugriff noch nicht freigegeben.</strong> Synchronisiert werden ausschließlich Kontakte von Kunden, bei denen Sie als „Kundenbetreuer Standard“ zugeordnet sind.<br><a class="uk-button uk-button-default uk-button-small uk-margin-small-top" href="'.e($addressBookConnectUrl).'">Adressbuch-Zugriff freigeben</a></div>';
}
echo '<span id="customerContactCount" hidden>'.(int)$contactTotal.' Kontakte</span>';
echo '<div id="customerContactPaginationTop">'.\App\Views\PaginationRenderer::render($_GET, (string)($_SERVER['REQUEST_URI'] ?? ''), $pagination).'</div>';
echo '<div class="uk-card uk-card-default uk-card-body w-card" id="customerContactResults">';
echo '<div id="customerContactEmpty" class="uk-alert-primary" uk-alert hidden>Keine Ansprechpartner zur aktuellen Suche gefunden.</div>';
if (($error ?? '') === 'email_required') {
    echo '<div class="uk-alert-danger" uk-alert><strong>E-Mail ist Pflicht.</strong><br>Bitte eine gültige E-Mail-Adresse eintragen.</div>';
}
if (($error ?? '') === 'required_fields') {
    echo '<div class="uk-alert-danger" uk-alert><strong>Pflichtfelder fehlen.</strong><br>Anrede, Nachname und E-Mail müssen gepflegt sein.</div>';
}
if (($error ?? '') === 'birthday') {
    echo '<div class="uk-alert-danger" uk-alert><strong>Geburtstag ungültig.</strong><br>Bitte ein gültiges Datum eintragen.</div>';
}
echo '<div class="uk-overflow-auto"><table class="uk-table uk-table-small uk-table-middle w-contact-worktable" id="customerContactsTable"><colgroup><col class="w-contact-col-contact"><col class="w-contact-col-company"><col class="w-contact-col-channels"><col class="w-contact-col-roles"><col class="w-contact-col-actions"></colgroup><thead><tr><th>Kontakt</th><th>Unternehmen</th><th>Kontaktwege</th><th>Rollen / Verwendung</th><th class="uk-text-right">Aktion</th></tr></thead><tbody id="customerContactsBody">';
foreach ($contacts as $r) {
    $name = $contactDisplayName($r);
    $jobParts = array_filter([trim((string)($r['position'] ?? '')), trim((string)($r['department'] ?? ''))], static fn($v) => $v !== '');
    $jobLine = implode(' · ', $jobParts);
    $functionMailboxBadge = \App\Services\CustomerContactFunctionMailbox::is($r) ? '<span class="w-contact-role">Funktionspostfach</span>' : '';
    $search = mb_strtolower($name.' '.($r['customer_name'] ?? '').' '.($r['main_customer_number'] ?? '').' '.($r['email'] ?? '').' '.($r['phone'] ?? '').' '.($r['mobile'] ?? '').' '.($r['email_2'] ?? '').' '.($r['phone_2'] ?? '').' '.($r['phone_private'] ?? '').' '.($r['position'] ?? '').' '.($r['department'] ?? ''), 'UTF-8');
    $email = trim((string)($r['email'] ?? ''));
    $phone = trim((string)($r['phone'] ?? ''));
    $mobile = trim((string)($r['mobile'] ?? ''));
    $channels = [];
    if ($email !== '') { $channels[] = '<div class="w-contact-channel"><span uk-icon="mail"></span><a href="mailto:'.e($email).'">'.e($email).'</a></div>'; }
    if ($phone !== '') { $channels[] = '<div class="w-contact-channel"><span uk-icon="receiver"></span><span>'.e($phone).'</span></div>'; }
    if ($mobile !== '') { $channels[] = '<div class="w-contact-channel"><span uk-icon="phone"></span><span>'.e($mobile).'</span></div>'; }
    // Zusätzliche Kontaktwege (Nutzerauftrag 19.11.2026).
    $email2 = trim((string)($r['email_2'] ?? ''));
    $phone2 = trim((string)($r['phone_2'] ?? ''));
    $phonePrivate = trim((string)($r['phone_private'] ?? ''));
    if ($email2 !== '') { $channels[] = '<div class="w-contact-channel" title="E-Mail 2"><span uk-icon="mail"></span><a href="mailto:'.e($email2).'">'.e($email2).'</a></div>'; }
    if ($phone2 !== '') { $channels[] = '<div class="w-contact-channel" title="Telefon 2"><span uk-icon="receiver"></span><span>'.e($phone2).'</span></div>'; }
    if ($phonePrivate !== '') { $channels[] = '<div class="w-contact-channel" title="Privattelefon"><span uk-icon="home"></span><span>'.e($phonePrivate).'</span></div>'; }
    if (!$channels) { $channels[] = '<span class="w-small w-muted">Keine Kontaktdaten</span>'; }
    $roles = [];
    if ((int)($r['is_primary'] ?? 0) === 1) { $roles[] = '<span class="w-contact-role">Hauptkontakt</span>'; }
    if ((int)($r['is_offer_contact'] ?? 0) === 1) { $roles[] = '<span class="w-contact-role">Angebot</span>'; }
    if ((int)($r['is_invoice_contact'] ?? 0) === 1) { $roles[] = '<span class="w-contact-role">Rechnung</span>'; }
    foreach (\App\Services\CustomerContactAdditionalFields::FLAG_BADGES as $flagColumn => $flagBadge) { if ((int)($r[$flagColumn] ?? 0) === 1) { $roles[] = '<span class="w-contact-role">'.e($flagBadge).'</span>'; } }
    if ((int)($r['is_operations_contact'] ?? 0) === 1) { $roles[] = '<span class="w-contact-role">Dispo</span>'; }
    if (!$roles) { $roles[] = '<span class="w-contact-role is-muted">keine Rolle</span>'; }
    $status = (string)($r['status'] ?? 'active');
    $statusLabel = ['active'=>'Aktiv','inactive'=>'Inaktiv','archived'=>'Archiviert'][$status] ?? $status;
    $statusClass = $status === 'active' ? 'is-active' : ($status === 'archived' ? 'is-archived' : 'is-inactive');
    $introButton = '';
    $addressBookButton = '';
    $syncBadge = \App\Services\CustomerContactSyncStatusService::forContact($r, $addressBookContext);
    $addressBookStatus = '<span class="uk-label '.e($syncBadge['class']).'" title="Status im persönlichen Outlook-Adressbuch">'.e($syncBadge['label']).'</span>';
    if ($addressBookIsFieldSales && isset($addressBookEligibleCustomers[(int)$r['customer_id']])) {
        if ($addressBookAvailable) {
            $addressBookButton = '<form method="post" action="/system/customer-contact/address-book-sync" class="uk-display-inline">'.csrf_field().'<input type="hidden" name="id" value="'.(int)$r['id'].'"><input type="hidden" name="customer_id" value="'.(int)$r['customer_id'].'"><input type="hidden" name="return_to" value="list"><button class="wc-button wc-button--secondary wc-button--small wc-button--icon" type="submit" title="Mit Microsoft-Adressbuch synchronisieren" aria-label="Mit Microsoft-Adressbuch synchronisieren"><span uk-icon="refresh" aria-hidden="true"></span></button></form>';
        }
    }
    $editUrl = '/system/customer-contact/edit?customer_id='.(int)$r['customer_id'].'&id='.(int)$r['id'];
    echo '<tr data-contact-search="'.e($search).'" data-contact-status="'.e($status).'" data-row-link="'.e($editUrl).'">';
    $companyInfo = '<div class="w-contact-companyline"><a href="/system/customers/show?id='.(int)$r['customer_id'].'">'.e((string)$r['customer_name']).'</a></div><div class="w-contact-companymeta">'.(($r['main_customer_number'] ?? '') !== '' ? e((string)$r['main_customer_number']) : 'Keine Kundennummer').(($r['customer_city'] ?? '') !== '' ? ' · '.e((string)$r['customer_city']) : '').'</div>';
    echo '<td><div class="w-contact-main"><div class="w-contact-name-row"><span class="w-contact-name">'.e($name).'</span>'.$functionMailboxBadge.'<span class="w-contact-status '.$statusClass.'">'.e($statusLabel).'</span></div>'.($jobLine !== '' ? '<div class="w-contact-sub">'.e($jobLine).'</div>' : '<div class="w-contact-sub">Funktion/Abteilung nicht gepflegt</div>').'</div></td>';
    echo '<td><div class="w-contact-companycell">'.$companyInfo.'</div></td>';
    echo '<td><div class="w-contact-channels">'.implode('', $channels).'</div></td>';
    echo '<td><div class="w-contact-rolepanel"><div class="w-contact-role-badges">'.implode('', $roles).$addressBookStatus.'</div><div class="w-contact-notehint">'.($email !== '' ? 'Vorstellung möglich' : 'Keine E-Mail für Vorstellung').'</div></div></td>';
    echo '<td><div class="w-contact-actions w-table-actions">'.$introButton.$addressBookButton.'<a class="wc-button wc-button--secondary wc-button--small wc-button--icon" href="'.e($editUrl).'" title="Bearbeiten" aria-label="Ansprechpartner bearbeiten"><span uk-icon="pencil" aria-hidden="true"></span></a></div></td>';
    echo '</tr>';
}
if (!$contacts) { echo '<tr><td colspan="5" class="w-muted">Noch keine Ansprechpartner vorhanden.</td></tr>'; }
echo '</tbody></table></div></div><div id="customerContactPaginationBottom">'.\App\Views\PaginationRenderer::render($_GET, (string)($_SERVER['REQUEST_URI'] ?? ''), $pagination).'</div>';

echo <<<'HTML'
<script id="w-customer-contacts-page-v1345">
(function(){
  function escapeHtml(value){return String(value==null?'':value).replace(/[&<>'"]/g,function(ch){return {'&':'&amp;','<':'&lt;','>':'&gt;',"'":'&#039;','"':'&quot;'}[ch];});}
  function contactName(item){
    if(Number(item.is_function_mailbox)===1){return String(item.function_label||'').trim()||String(item.email||'').trim()||'Ohne Namen';}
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
var email2=String(item.email_2||'').trim(), phone2=String(item.phone_2||'').trim(), phonePrivate=String(item.phone_private||'').trim();
if(email2){channels.push('<div class="w-contact-channel" title="E-Mail 2"><span uk-icon="mail"></span><a href="'+escapeHtml(encodeURI('mailto:'+email2))+'">'+escapeHtml(email2)+'</a></div>');}
if(phone2){channels.push('<div class="w-contact-channel" title="Telefon 2"><span uk-icon="receiver"></span><span>'+escapeHtml(phone2)+'</span></div>');}
if(phonePrivate){channels.push('<div class="w-contact-channel" title="Privattelefon"><span uk-icon="home"></span><span>'+escapeHtml(phonePrivate)+'</span></div>');}
if(!channels.length){channels.push('<span class="w-small w-muted">Keine Kontaktdaten</span>');}
var syncBadge=item.outlook_sync||{label:'Outlook: Status unbekannt',class:''};
var syncClass=['uk-label-success','uk-label-warning','uk-label-danger'].indexOf(syncBadge.class)>=0?syncBadge.class:'';
var outlookStatus='<span class="uk-label '+syncClass+'" title="Status im persönlichen Outlook-Adressbuch">'+escapeHtml(syncBadge.label)+'</span>';
var roles=[];
if(Number(item.is_primary)===1){roles.push('<span class="w-contact-role">Hauptkontakt</span>');}
if(Number(item.is_offer_contact)===1){roles.push('<span class="w-contact-role">Angebot</span>');}
if(Number(item.is_invoice_contact)===1){roles.push('<span class="w-contact-role">Rechnung</span>');}
if(Number(item.is_dunning_contact)===1){roles.push('<span class="w-contact-role">Mahnung</span>');}
if(Number(item.is_cmr_contact)===1){roles.push('<span class="w-contact-role">CMR</span>');}
if(Number(item.is_payment_advice_contact)===1){roles.push('<span class="w-contact-role">Avis</span>');}
if(Number(item.is_operations_contact)===1){roles.push('<span class="w-contact-role">Dispo</span>');}
if(!roles.length){roles.push('<span class="w-contact-role is-muted">keine Rolle</span>');}
var customerId=Number(item.customer_id)||0, contactId=Number(item.id)||0;
var customerName=String(item.customer_name||'').trim()||'Ohne Unternehmen';
var customerLink=customerId>0?'<a href="/system/customers/show?id='+customerId+'">'+escapeHtml(customerName)+'</a>':escapeHtml(customerName);
var number=String(item.main_customer_number||'').trim(), city=String(item.customer_city||'').trim();
var companyMeta=(number?escapeHtml(number):'Keine Kundennummer')+(city?' · '+escapeHtml(city):'');
var intro='';
var editUrl='/system/customer-contact/edit?customer_id='+customerId+'&id='+contactId;
var edit='<a class="wc-button wc-button--secondary wc-button--small wc-button--icon" href="'+editUrl+'" title="Bearbeiten" aria-label="Ansprechpartner bearbeiten"><span uk-icon="pencil" aria-hidden="true"></span></a>';
return '<tr data-contact-status="'+escapeHtml(status)+'" data-row-link="'+escapeHtml(editUrl)+'">'
  +'<td><div class="w-contact-main"><div class="w-contact-name-row"><span class="w-contact-name">'+escapeHtml(name)+'</span>'+(Number(item.is_function_mailbox)===1?'<span class="w-contact-role">Funktionspostfach</span>':'')+'<span class="w-contact-status '+statusClass+'">'+escapeHtml(statusLabels[status]||status)+'</span></div>'
  +(job?'<div class="w-contact-sub">'+escapeHtml(job)+'</div>':'<div class="w-contact-sub">Funktion/Abteilung nicht gepflegt</div>')
  +'</div></td>'
  +'<td><div class="w-contact-companycell"><div class="w-contact-companyline">'+customerLink+'</div><div class="w-contact-companymeta">'+companyMeta+'</div></div></td>'
  +'<td><div class="w-contact-channels">'+channels.join('')+'</div></td>'
  +'<td><div class="w-contact-rolepanel"><div class="w-contact-role-badges">'+roles.join('')+outlookStatus+'</div><div class="w-contact-notehint">'+(email?'Vorstellung möglich':'Keine E-Mail für Vorstellung')+'</div></div></td>'
  +'<td><div class="w-contact-actions w-table-actions">'+intro+edit+'</div></td></tr>';
  }

  var input=document.getElementById('customerContactLiveSearch');
  var table=document.getElementById('customerContactsTable');
  var body=document.getElementById('customerContactsBody')||(table?table.querySelector('tbody'):null);
  var count=document.getElementById('customerContactCount');
  var empty=document.getElementById('customerContactEmpty');
  var paginationTop=document.getElementById('customerContactPaginationTop');
  var paginationBottom=document.getElementById('customerContactPaginationBottom');
  var filterButtons=Array.prototype.slice.call(document.querySelectorAll('[data-contact-status-filter]'));
HTML;
echo "  var statusFilter='all', searchPage=1, searchPerPage=parseInt(".json_encode((string)(int)($pagination['per_page'] ?? 25)).",10);\n";
echo <<<'HTML'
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
var html='<div class="w-paginationbar wc-pagination"><div class="w-pagination-meta wc-pagination__meta" aria-live="polite">'+from+'–'+to+' von '+total+'</div>';
html+='<div class="w-pagination-size wc-pagination__size"><label>Einträge pro Seite <select class="uk-select uk-form-small wc-pagination__select" data-contact-search-per-page>';
[25,50,100].forEach(function(option){html+='<option value="'+option+'"'+(option===perPage?' selected':'')+'>'+option+'</option>';});
html+='</select></label></div><nav class="w-pagination-links wc-pagination__links" aria-label="Seitennavigation">';
function pageLink(number){
return number===page
  ? '<span class="wc-pagination__link is-active" aria-current="page" aria-label="Seite '+number+'">'+number+'</span>'
  : '<button type="button" class="wc-pagination__link" data-contact-search-page="'+number+'" aria-label="Seite '+number+'">'+number+'</button>';
}
html+='<button type="button" class="wc-pagination__link wc-pagination__link--direction'+(page<=1?' is-disabled':'')+'" data-contact-search-page="'+(page-1)+'"'+(page<=1?' disabled aria-disabled="true"':'')+'><span aria-hidden="true">‹</span><span>Zurück</span></button>';
var start=Math.max(1,page-2),end=Math.min(pages,page+2);
if(start>1){html+=pageLink(1);if(start>2){html+='<span class="w-pagination-ellipsis wc-pagination__ellipsis" aria-hidden="true">…</span>';}}
for(var i=start;i<=end;i++){html+=pageLink(i);}
if(end<pages){if(end<pages-1){html+='<span class="w-pagination-ellipsis wc-pagination__ellipsis" aria-hidden="true">…</span>';}html+=pageLink(pages);}
html+='<button type="button" class="wc-pagination__link wc-pagination__link--direction'+(page>=pages?' is-disabled':'')+'" data-contact-search-page="'+(page+1)+'"'+(page>=pages?' disabled aria-disabled="true"':'')+'><span>Weiter</span><span aria-hidden="true">›</span></button></nav></div>';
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
var url='/system/customer-contacts/search?q='+encodeURIComponent(String(input.value||'').trim())+'&status='+encodeURIComponent(statusFilter)+'&page='+searchPage+'&per_page='+searchPerPage;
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

})();
</script>
HTML;

\page_end();
