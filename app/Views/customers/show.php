<?php
declare(strict_types=1);

use App\Admin\Layout;
use App\Admin\Ui;
use App\Auth\Auth;
use App\Services\CustomerDocumentService;
use App\Services\RevenueReportingService;

$customerUidAbsenceLabel = \App\Services\CustomerVatRequirementService::reasons()[(string)($c['uid_absence_reason'] ?? '')] ?? '';
$customerUidDisplay = trim((string)($c['uid_number'] ?? '')) ?: ($customerUidAbsenceLabel !== '' ? 'Keine UID – '.$customerUidAbsenceLabel : '—');

page_back_action('/system/customers', 'Zur Übersicht');

Layout::pageStart(
    ($c['name'] ?? 'Kunde'),
    'Kundendetail mit Systemnummern, Ansprechpartnern und Adressen.',
    Auth::user(),
    'Unternehmen',
    headerLogo: !empty($c['customer_logo_path']) ? [
        'src' => \App\Services\StoredAssetService::customerLogoUrl((int)$c['id']),
        'alt' => (string)($c['name'] ?? 'Firmenlogo'),
    ] : null,
);
alert_saved(); if(isset($_GET['contact_deleted'])){ Ui::toast('Der Ansprechpartner wurde gelöscht und archiviert. Historische Verknüpfungen bleiben erhalten.','success','Ansprechpartner gelöscht'); } if(isset($_GET['contact_delete_error'])){ Ui::toast('Der Ansprechpartner konnte nicht gelöscht werden.','danger','Löschen fehlgeschlagen'); }
require __DIR__.'/../customer-addresses/delete-flash.php';
$customerPresentationFlash=$_SESSION['customer_presentation_flash'] ?? null;
foreach ($shippingnetAddressStatus ?? [] as $shippingnetStatus) {
    if ($shippingnetStatus['is_customer_flag'] !== null) {
        echo '<p class="w-small">Shipping.net '.e($shippingnetStatus['source_customer_number']).': Kunde laut Shipping.net: '.($shippingnetStatus['is_customer_flag'] ? 'ja' : 'nein').'</p>';
    }
    if ($shippingnetStatus['shippingnet_missing_since'] && !$shippingnetStatus['shippingnet_missing_ack_at']) {
        echo '<div class="uk-alert-warning" data-w-toast-ignore="1">Shipping.net '.e($shippingnetStatus['source_customer_number']).': Diese hinterlegte Kundennummer fehlt in der Shipping.net-Importdatei; erstmals festgestellt am '.e($shippingnetStatus['shippingnet_missing_since']).'. Das Unternehmen ist weiterhin in WeConnect vorhanden. Bitte Exportumfang und Kundennummer prüfen.</div>';
    }
}
unset($_SESSION['customer_presentation_flash']);
if (is_array($customerPresentationFlash)) {
    Ui::toast((string)($customerPresentationFlash['message'] ?? 'Die Firmenvorstellung konnte nicht vorbereitet werden.'),(string)($customerPresentationFlash['type'] ?? 'danger'),'Firmenvorstellung');
}
if (isset($_GET['documents_uploaded'])) {
    $uploadedDocumentCount = max(1, (int)$_GET['documents_uploaded']);
    Ui::toast($uploadedDocumentCount === 1 ? 'Das Dokument wurde hochgeladen.' : $uploadedDocumentCount.' Dokumente wurden hochgeladen.', 'success', 'Upload abgeschlossen');
}
if (!empty($_GET['document_upload_error'])) {
    Ui::toast((string)$_GET['document_upload_error'], 'danger', 'Upload fehlgeschlagen');
}
if ($vatChecks) {
    $latestVatCheck = $vatChecks[0];
    $latestStatus = (string)($latestVatCheck['comparison_status'] ?? '');
    if (in_array($latestStatus, ['warning','critical','invalid'], true)) {
        echo '<div class="uk-alert-warning" uk-alert><strong>UID-/Stammdatenprüfung beachten:</strong> Die letzte Prüfung ergab '.e(\App\Views\VatReportFormatter::compareStatusLabel((string)($latestVatCheck['name_match_status'] ?? ''))).' beim Firmennamen und '.e(\App\Views\VatReportFormatter::compareStatusLabel((string)($latestVatCheck['address_match_status'] ?? ''))).' bei der Adresse.</div>';
    }
}
$customerRequestAccessText = $customerRequestAccess ? (!empty($customerRequestAccess['is_active']) ? 'aktiv' : 'deaktiviert') : 'nicht eingerichtet';
$customerStatusCode = (string)($c['status'] ?? 'active');
$customerStatusText = ['active'=>'aktiv','inactive'=>'inaktiv','blocked'=>'gesperrt','archived'=>'archiviert'][$customerStatusCode] ?? ($customerStatusCode !== '' ? $customerStatusCode : 'aktiv');
$customerRequestAccessChipClass = $customerRequestAccess && !empty($customerRequestAccess['is_active']) ? 'is-open' : 'is-approval';
$customerUidAvailable = trim((string)($c['uid_number'] ?? '')) !== '';
$customerTagChipsHtml = '';
foreach ((array)($customerTags ?? []) as $customerTag) {
    $customerTagChipsHtml .= '<span class="w-offer-action-chip" style="border-color:'.e((string)$customerTag['color']).';color:'.e((string)$customerTag['color']).'" title="'.e((string)($customerTag['description'] ?? '')).'"><span uk-icon="tag"></span>'.e((string)$customerTag['name']).'</span>';
}
$tenantOpen = static fn(string $path): bool => \App\Http\TenantAreaBoundary::opens($path);
$tenantClosed = 'Im aktuellen Mandanten noch nicht freigegeben';
echo '<section class="w-offer-action-surface tone-info uk-margin-bottom" aria-label="Kundenaktionen">';
echo '<div class="w-offer-action-surface__head"><div class="w-offer-action-surface__identity"><span class="w-offer-action-surface__icon"><span uk-icon="home"></span></span><div><span class="w-offer-action-surface__eyebrow">Kundenakt</span><h2>Kundenaktionen</h2><div class="w-offer-action-surface__chips"><span class="w-offer-action-chip is-open"><span uk-icon="tag"></span>Status: '.e($customerStatusText).'</span><span class="w-offer-action-chip '.$customerRequestAccessChipClass.'"><span uk-icon="unlock"></span>Anfragezugang: '.e($customerRequestAccessText).'</span>'.$customerTagChipsHtml.'</div></div></div>';
echo '<div class="w-offer-action-status"><label>Primäre nächste Schritte</label><div>'.($tenantOpen('/system/offers/create') ? ''.($tenantOpen('/system/offers/create') ? '<a class="uk-button w-primary" href="/system/offers/create?customer_id='.$id.'"><span uk-icon="file-edit"></span><span> Angebot anlegen</span></a>' : '<button class="uk-button w-primary" type="button" disabled title="'.$tenantClosed.'"><span uk-icon="file-edit"></span><span> Angebot anlegen</span></button>').'' : '<button class="uk-button w-primary" type="button" disabled title="'.$tenantClosed.'"><span uk-icon="lock"></span><span> Angebot anlegen</span></button>').(Auth::can('tenders.edit') ? ($tenantOpen('/system/tenders/create') ? '<a class="uk-button uk-button-default" href="/system/tenders/create?customer_id='.$id.'"><span uk-icon="plus-circle"></span><span> Ausschreibung anlegen</span></a>' : '<button class="uk-button uk-button-default" type="button" disabled title="'.$tenantClosed.'"><span uk-icon="lock"></span><span> Ausschreibung anlegen</span></button>') : '').($tenantOpen('/system/leads/create') ? '<a class="uk-button uk-button-default" href="/system/leads/create?customer_id='.$id.'"><span uk-icon="plus"></span><span> Lead erfassen</span></a>' : '<button class="uk-button uk-button-default" type="button" disabled title="'.$tenantClosed.'"><span uk-icon="lock"></span><span> Lead erfassen</span></button>').'</div></div></div>';
echo '<div class="w-offer-action-facts" aria-label="Kundendaten">';
echo '<div><span>Hauptnummer</span><strong>'.e((string)(($c['main_customer_number'] ?? '') ?: '—')).'</strong></div>';
echo '<div><span>Kundenart</span><strong tabindex="0" uk-tooltip title="'.e($customerTypeLabel ?? 'Nicht zugeordnet').'">'.e($customerTypeLabel ?? 'Nicht zugeordnet').'</strong></div>';
echo '<div><span>Branche</span><strong>'.e((string)(($c['industry'] ?? '') ?: 'offen')).'</strong></div>';
echo '<div><span>Rechtlicher Name</span><strong>'.e((string)(($c['legal_name'] ?? '') ?: '—')).'</strong></div>';
echo '<div><span>Ort</span><strong>'.e(trim((string)(($c['zip'] ?? '').' '.($c['city'] ?? ''))) ?: '—').'</strong></div>';
echo '<div><span>Anfragezugang</span><strong>'.e($customerRequestAccessText).'</strong></div>';
echo '<div><span>UID</span><strong>'.e($customerUidDisplay).'</strong></div>';
echo '</div>';
echo '<div class="w-offer-action-groups-compact">';
echo '<div class="w-offer-action-cluster"><div class="w-offer-action-cluster__title"><span uk-icon="pencil"></span><span>Stammdaten</span></div><div class="w-offer-action-cluster__buttons"><a class="w-offer-action-button" href="/system/customers/edit?id='.$id.'"><span uk-icon="pencil"></span><span>Kundendaten bearbeiten</span></a></div></div>';
echo '<div class="w-offer-action-cluster"><div class="w-offer-action-cluster__title"><span uk-icon="plus-circle"></span><span>Erfassen</span></div><div class="w-offer-action-cluster__buttons">'.($tenantOpen('/system/offers/create') ? '<a class="w-offer-action-button is-primary" href="/system/offers/create?customer_id='.$id.'"><span uk-icon="file-edit"></span><span>Angebot anlegen</span></a>' : '<span class="w-offer-action-button is-primary is-disabled" title="'.$tenantClosed.'"><span uk-icon="lock"></span><span>Angebot anlegen</span></span>').''.(Auth::can('tenders.edit') ? ''.($tenantOpen('/system/tenders/create') ? '<a class="w-offer-action-button" href="/system/tenders/create?customer_id='.$id.'"><span uk-icon="plus-circle"></span><span>Ausschreibung anlegen</span></a>' : '<span class="w-offer-action-button is-disabled" title="'.$tenantClosed.'"><span uk-icon="lock"></span><span>Ausschreibung anlegen</span></span>').'' : '').''.($tenantOpen('/system/leads/create') ? '<a class="w-offer-action-button" href="/system/leads/create?customer_id='.$id.'"><span uk-icon="plus"></span><span>Lead erfassen</span></a>' : '<span class="w-offer-action-button is-disabled" title="'.$tenantClosed.'"><span uk-icon="lock"></span><span>Lead erfassen</span></span>').'</div></div>';
echo '<div class="w-offer-action-cluster"><div class="w-offer-action-cluster__title"><span uk-icon="search"></span><span>Prüfen &amp; Tools</span></div><div class="w-offer-action-cluster__buttons">'.($customerUidAvailable ? '<button class="w-offer-action-button" type="button" id="customerShowVatCheckBtn"><span uk-icon="search"></span><span>UID prüfen</span></button>' : '<span class="w-offer-action-button is-disabled" title="Keine UID beim Kunden hinterlegt"><span uk-icon="lock"></span><span>UID prüfen</span></span>').''.($tenantOpen('/system/tools/route-distance') ? '<a class="w-offer-action-button" href="/system/tools/route-distance?customer_id='.$id.'"><span uk-icon="world"></span><span>Entfernung</span></a>' : '<span class="w-offer-action-button is-disabled" title="'.$tenantClosed.'"><span uk-icon="lock"></span><span>Entfernung</span></span>').'</div></div>';
echo '<div class="w-offer-action-cluster"><div class="w-offer-action-cluster__title"><span uk-icon="history"></span><span>Verlauf</span></div><div class="w-offer-action-cluster__buttons">'.($tenantOpen('/system/leads') ? '<a class="w-offer-action-button" href="/system/leads?customer_id='.$id.'"><span uk-icon="history"></span><span>Leads</span></a>' : '<span class="w-offer-action-button is-disabled" title="'.$tenantClosed.'"><span uk-icon="lock"></span><span>Leads</span></span>').'<a class="w-offer-action-button" href="#customer-tab-offers"><span uk-icon="file-text"></span><span>Angebote &amp; Ausschreibungen</span><b>'.(int)$customerCommercialCount.'</b></a><a class="w-offer-action-button" href="#customer-tab-documents"><span uk-icon="folder"></span><span>Dokumente</span><b>'.(int)$customerDocumentCount.'</b></a></div></div>';
echo '</div><div class="w-offer-action-surface__footer"><div class="w-offer-action-hint"><span uk-icon="info"></span><span>Alle zentralen Kundenaktionen sind hier gebündelt. Der Firmenname bleibt im Seitenkopf.</span></div></div></section>';
echo '<div id="customerShowVatCheckResult" class="uk-margin-small-bottom"></div>';
$customerAddressCount = 1 + count($addresses); // Hauptadresse aus dem Kundenstamm plus Zusatzadressen.
echo '<nav class="w-tabs-shell w-customer-tabs" id="customerTabs" aria-label="Kundenakt Bereiche"><div class="w-tabs-nav" role="tablist" aria-label="Kundenakt">';
$customerTabs = [
    ['overview','Übersicht','home',null,'customer-tab-panel-overview'],
    ['leads','Leads','comments',$customerLeadCount,'customer-leads-activities'],
    ['offers','Angebote & Ausschreib.','file-text',$customerCommercialCount,'customer-tab-panel-offers'],
    ['documents','Dokumente','folder',$customerDocumentCount,'customer-tab-panel-documents'],
    ...($customerRevenueReady ? [['revenue','Umsätze','database',$customerRevenueCount,'customer-tab-panel-revenue']] : []),
    ['contacts','Ansprechpartner','users',count($contacts),'customer-tab-panel-contacts'],
    ['addresses','Adressen','location',$customerAddressCount,'customer-tab-panel-addresses'],
    ['financial','Finanzdaten','database',null,'customer-tab-panel-financial'],
    ['relationships','Beziehungen','link',$companyRelationshipCount,'w-customer-company-relationships'],
];
foreach ($customerTabs as $tabIndex=>$tab) {
    [$tabKey,$tabLabel,$tabIcon,$tabCount,$tabPanelId] = $tab;
    $isActive = $tabIndex === 0;
    $showTabCount = $tabCount !== null && ((int)$tabCount > 0 || $tabKey === 'addresses');
    $tabCountHtml = $showTabCount ? '<span class="w-tab-count">'.(int)$tabCount.'</span>' : '';
    echo '<button class="w-tab-button" type="button" id="customer-tab-button-'.e($tabKey).'" role="tab" aria-selected="'.($isActive?'true':'false').'" aria-controls="'.e($tabPanelId).'" tabindex="'.($isActive?'0':'-1').'" data-customer-tab="'.e($tabKey).'"><span uk-icon="icon: '.e($tabIcon).'; ratio: .85"></span><span>'.e($tabLabel).'</span>'.$tabCountHtml.'</button>';
}
echo '</div></nav>';
$customerCompanyRegisterNumber = \App\Services\CustomerProfileService::registerNumber($c['company_register_number'] ?? '');
$customerOpenFirmenbuchUrl = $customerCompanyRegisterNumber !== '' ? 'https://openfirmenbuch.at/company/?fnr='.rawurlencode($customerCompanyRegisterNumber) : '';
$customerZvrNumber = \App\Services\CustomerProfileService::zvrNumber($c['zvr_number'] ?? '');
$customerZvrSearchUrl = 'https://citizen.bmi.gv.at/at.gv.bmi.fnsweb-p/zvn/public/Registerauszug';
$customerGeneralInfoText = \App\Services\CustomerProfileService::plainText($c['general_info'] ?? '');
$customerFinancialDataText = \App\Services\CustomerProfileService::plainText($c['financial_data'] ?? '');
$customerBmdDebitorNumber = trim((string)($c['bmd_debitor_number'] ?? ''));
$customerOverviewNameAddition = trim((string)($c['name_addition'] ?? ''));
$customerOverviewAddressLines = array_values(array_filter([
    trim((string)($c['street'] ?? '')),
    trim((string)($c['street_addition'] ?? '')),
], static fn(string $line): bool => $line !== ''));
$customerOverviewAddress = implode('<br>', array_map(static fn(string $line): string => e($line), $customerOverviewAddressLines));
$customerOverviewPlace = trim(trim((string)($c['zip'] ?? '')).' '.trim((string)($c['city'] ?? '')));
$customerOverviewAddressHtml = ($customerOverviewAddress !== '' || $customerOverviewPlace !== '') ? $customerOverviewAddress.($customerOverviewAddress !== '' && $customerOverviewPlace !== '' ? '<br>' : '').e($customerOverviewPlace) : '—';
$customerOverviewRevenue = $customerRevenueReady ? number_format((float)($customerRevenueTotals['revenue'] ?? 0), 0, ',', '.').' EUR' : '—';
$customerOverviewBookings = $customerRevenueReady ? (int)($customerRevenueTotals['booking_count'] ?? 0).' Buchungen' : 'Umsatzmodul nicht geladen';
if($offerContext!==null && $customerRevenueReady){
    $currencyRows=$tenantRevenue['currencies'];
    $customerOverviewRevenue=count($currencyRows)===1?number_format((float)$currencyRows[0]['revenue'],0,',','.').' '.$currencyRows[0]['currency_code']:(count($currencyRows)>1?'Mehrere Währungen':'—');
}
$customerOverviewRevenueHref = $customerRevenueReady ? '#customer-tab-revenue' : '#customer-tab-overview';
$customerOverviewTiles = [
    ['Leads', (string)$customerLeadCount, 'Einträge', 'comments', '#customer-tab-leads'],
    ['Angebote & Ausschreibungen', (string)$customerCommercialCount, $customerOfferCount.' Angebote · '.$customerTenderCount.' Ausschreibungen', 'file-text', '#customer-tab-offers'],
    ['Dokumente', (string)$customerDocumentCount, 'Anschreiben, Uploads und Karten', 'folder', '#customer-tab-documents'],
    ['Umsatz', $customerOverviewRevenue, $customerOverviewBookings, 'database', $customerOverviewRevenueHref],
    ['Ansprechpartner', (string)count($contacts), 'Kontakte', 'users', '#customer-tab-contacts'],
    ['Adressen', (string)$customerAddressCount, 'Adressen', 'location', '#customer-tab-addresses'],
    ['Routen', (string)$customerRouteCount, 'Routen', 'world', '#customer-routes'],
];
$customerOverviewSystemNumbers = [];
foreach ($numbers as $n) {
    $systemCode = trim((string)($n['system_code'] ?? ''));
    $customerNumber = trim((string)($n['customer_number'] ?? ''));
    if ($systemCode !== '' && $customerNumber !== '') {
        $customerOverviewSystemNumbers[] = ['label'=>$systemCode, 'value'=>$customerNumber, 'hint'=>'Kundenstamm'];
    }
}
$mainShippingnetCustomerNumber = trim((string)($shippingnetMainOverview['source_customer_number'] ?? ''));

if ($mainShippingnetCustomerNumber !== '') {
    $customerOverviewSystemNumbers[] = ['label'=>'SN Kundennummer', 'value'=>$mainShippingnetCustomerNumber, 'hint'=>'Hauptadresse'];
}
if ($customerBmdDebitorNumber !== '') {
    $customerOverviewSystemNumbers[] = ['label'=>'BMD-Debitorennummer', 'value'=>$customerBmdDebitorNumber, 'hint'=>'Finanzdaten'];
}
foreach ($addresses as $addressRow) {
    $addressLabel = trim((string)($addressRow['label'] ?? ''));
    if ($addressLabel === '') { $addressLabel = trim((string)($addressRow['name'] ?? '')); }
    if ($addressLabel === '') { $addressLabel = trim((string)(($addressRow['zip'] ?? '').' '.($addressRow['city'] ?? ''))); }
    if ($addressLabel === '') { $addressLabel = 'Adresse #'.(int)($addressRow['id'] ?? 0); }
    $shippingnetCustomerNumber = trim((string)($addressRow['shippingnet_customer_number'] ?? ''));

    if ($shippingnetCustomerNumber !== '') {
        $customerOverviewSystemNumbers[] = ['label'=>'SN Kundennummer', 'value'=>$shippingnetCustomerNumber, 'hint'=>$addressLabel];
    }
}
echo '<div id="customer-tab-panel-overview" class="w-tab-panel is-active w-customer-overview" data-customer-tab-panel="overview" role="tabpanel" aria-labelledby="customer-tab-button-overview">';
echo '<div class="w-customer-overview-kpis">';
foreach ($customerOverviewTiles as $tile) {
    [$tileLabel, $tileValue, $tileHint, $tileIcon, $tileHref] = $tile;
    echo '<a class="w-customer-overview-kpi" href="'.e($tileHref).'"><span class="w-customer-overview-kpi-icon" uk-icon="icon: '.e($tileIcon).'"></span><span><small>'.e($tileLabel).'</small><strong>'.e($tileValue).'</strong><em>'.e($tileHint).'</em></span></a>';
}
echo '</div>';
echo '<div class="w-customer-overview-grid">';
echo '<section class="uk-card uk-card-default uk-card-body w-card"><h3>Stammdaten</h3><div class="w-customer-fact-grid"><div class="w-customer-fact-address"><span>Adresse</span><strong>'.($customerOverviewNameAddition !== '' ? e($customerOverviewNameAddition).'<br>' : '').$customerOverviewAddressHtml.'</strong></div><div class="w-customer-fact-contact"><span>Kontaktdaten</span><strong>'.e(($c['email'] ?? '') ?: '—').'<br>'.e(($c['phone'] ?? '') ?: '—').'</strong></div><div class="w-customer-fact-uid"><span>UID</span><strong>'.e($customerUidDisplay).'</strong></div><div class="w-customer-fact-register"><span>Register</span><strong>'.($customerCompanyRegisterNumber !== '' ? 'FB: '.e($customerCompanyRegisterNumber).'<br><a class="w-small" href="'.e($customerOpenFirmenbuchUrl).'" target="_blank" rel="noopener">OpenFirmenbuch öffnen</a><br>' : '').($customerZvrNumber !== '' ? 'ZVR: '.e($customerZvrNumber).'<br>' : '').($customerCompanyRegisterNumber === '' && $customerZvrNumber === '' ? '—<br>' : '').'<a class="w-small" href="'.e($customerZvrSearchUrl).'" target="_blank" rel="noopener">Vereinsregister öffnen</a></strong></div></div></section>';
echo '<section class="uk-card uk-card-default uk-card-body w-card"><h3>Unternehmensprofil</h3><div class="w-customer-overview-text"><h4>Allgemeine Infos</h4><p>'.nl2br(e($customerGeneralInfoText !== '' ? $customerGeneralInfoText : '—')).'</p><h4>Finanzdaten</h4><p>'.nl2br(e($customerFinancialDataText !== '' ? $customerFinancialDataText : '—')).'</p><div class="w-small w-muted">Quelle: '.e((string)(($c['financial_data_source'] ?? '') ?: '—')).(!empty($c['financial_data_updated_at']) ? ' · Aktualisiert: '.e(date('d.m.Y H:i', strtotime((string)$c['financial_data_updated_at']))) : '').'</div></div></section>';
echo '<section class="uk-card uk-card-default uk-card-body w-card"><h3>Systemnummern</h3><div class="w-dashboard-list w-customer-system-list">'; foreach($customerOverviewSystemNumbers as $systemNumber) echo '<div class="w-dashboard-list-item"><div class="w-dashboard-list-main"><strong>'.e((string)$systemNumber['label']).'</strong><div class="w-small w-muted">'.e((string)$systemNumber['hint']).'</div></div><div class="w-dashboard-list-status"><code>'.e((string)$systemNumber['value']).'</code></div></div>'; if(!$customerOverviewSystemNumbers) echo '<div class="w-empty">Keine Nummern hinterlegt.</div>'; echo '</div></section>';
echo '<section class="uk-card uk-card-default uk-card-body w-card"><h3>Interne Notiz</h3><div class="w-customer-overview-note">'.nl2br(e(editorjs_plain_text(($c['internal_note'] ?? '') ?: '—'))).'</div></section>';
$customerLoadSecuringText = trim((string)($loadSecuringProfile['text'] ?? ''));
$customerLoadSecuringImages = (array)($loadSecuringProfile['images'] ?? []);
echo '<section class="uk-card uk-card-default uk-card-body w-card"><div class="uk-flex uk-flex-between uk-flex-middle uk-flex-wrap" style="gap:8px"><h3 class="uk-margin-remove">Ladungssicherung</h3>'.(Auth::can('customers.edit')?'<a class="uk-button uk-button-default uk-button-small" href="/system/customers/edit?id='.$id.'#customer-load-securing"><span uk-icon="pencil"></span> Bearbeiten</a>':'').'</div><div class="w-customer-overview-note uk-margin-small-top">'.nl2br(e($customerLoadSecuringText !== '' ? $customerLoadSecuringText : 'Keine besonderen Anforderungen hinterlegt.')).'</div>';
if ($customerLoadSecuringImages) {
    echo '<div class="uk-grid-small uk-child-width-1-2@s uk-margin-small-top" uk-grid>';
    foreach ($customerLoadSecuringImages as $customerLoadSecuringImage) {
        $customerLoadSecuringImageId = (int)($customerLoadSecuringImage['id'] ?? 0);
        echo '<div><a href="/system/load-securing/image?id='.$customerLoadSecuringImageId.'" target="_blank" rel="noopener"><img src="/system/load-securing/image?id='.$customerLoadSecuringImageId.'" alt="'.e((string)($customerLoadSecuringImage['original_name'] ?? 'Ladungssicherung')).'" style="width:100%;height:130px;object-fit:cover;border-radius:10px"></a></div>';
    }
    echo '</div>';
}
echo '</section>';
$customerCasNotes = \App\Services\CustomerProfileService::casNotes($c['cas_notes'] ?? '');
echo '<section class="uk-card uk-card-default uk-card-body w-card"><h3>Notizen CAS</h3><div class="w-customer-overview-note">'.nl2br(e($customerCasNotes !== '' ? $customerCasNotes : '—')).'</div></section>';
echo '</div></div>';

$companyAncestors = $companyHierarchy['ancestors'] ?? [];
$companySiblings = $companyHierarchy['siblings'] ?? [];
$companyDescendants = $companyHierarchy['descendants'] ?? [];
$companyGroup = $companyHierarchy['group'] ?? [];
$companyCurrent = $companyHierarchy['current'] ?? $c;
$companyRoot = $companyHierarchy['root'] ?? [];
$companyRelationshipCount = max(0, count($companyGroup) - 1);
$knownCompanyIds = [$id => true];
foreach (array_merge($companyAncestors, $companySiblings, $companyDescendants) as $knownCompany) {
    $knownCompanyId = (int)($knownCompany['id'] ?? 0);
    if ($knownCompanyId > 0) { $knownCompanyIds[$knownCompanyId] = true; }
}
$companyOtherRelated = array_values(array_filter($companyGroup, static fn(array $row): bool => !isset($knownCompanyIds[(int)($row['id'] ?? 0)])));
$companyRelationRow = static function (array $row, string $relationship, string $icon, bool $isCurrent = false): string {
    $meta = \App\Views\CustomerHierarchyRenderer::meta($row);
    return '<a class="w-company-relation-row'.($isCurrent ? ' is-current' : '').'" href="/system/customers/show?id='.(int)($row['id'] ?? 0).'"><span class="w-company-relation-icon" uk-icon="icon: '.e($icon).'"></span><span class="w-company-relation-content"><strong>'.e((string)($row['name'] ?? 'Unternehmen')).'</strong><span class="w-company-relation-type">'.e($relationship).'</span>'.($isCurrent ? '<span class="uk-label w-company-current-label">Aktuelles Unternehmen</span>' : '').($meta !== '' ? '<span class="w-small w-muted">'.e($meta).'</span>' : '').'</span><span uk-icon="icon: chevron-right; ratio: .8"></span></a>';
};
echo '<style id="w-company-relationships-css-v1332">
#w-customer-company-relationships .w-company-relation-grid{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:14px}.w-company-relation-column{border:1px solid #e8eaee;border-radius:10px;padding:14px;background:#fafbfc}.w-company-relation-column h4{margin:0 0 10px;font-size:14px;text-transform:uppercase;letter-spacing:.035em;color:#111429}.w-company-relation-row{display:grid;grid-template-columns:30px minmax(0,1fr) 18px;gap:8px;align-items:center;padding:10px 6px;border-top:1px solid #eceef1;color:#111429;text-decoration:none}.w-company-relation-row:first-of-type{border-top:0}.w-company-relation-row:hover{color:#5f8f10;text-decoration:none}.w-company-relation-row.is-current{background:#f0f7e8;border:1px solid #d6e8c2;border-radius:8px;margin:6px 0}.w-company-relation-icon{width:30px;height:30px;border-radius:50%;display:flex;align-items:center;justify-content:center;background:#eef5e5;color:#5f8f10}.w-company-relation-row.is-current .w-company-relation-icon{background:#111429;color:#fff}.w-company-relation-content{display:flex;flex-direction:column;align-items:flex-start;gap:3px;min-width:0}.w-company-relation-type{font-size:12px;font-weight:700;color:#5f8f10}.w-company-current-label{background:#111429;color:#fff}.w-company-empty{padding:18px;border:1px dashed #d9dde3;border-radius:10px;background:#fafbfc;text-align:center;color:#6b7280}@media(max-width:960px){#w-customer-company-relationships .w-company-relation-grid{grid-template-columns:1fr}}
</style>';
echo '<div id="w-customer-company-relationships" class="uk-card uk-card-default uk-card-body w-card w-tab-panel" data-customer-tab-panel="relationships" role="tabpanel" aria-labelledby="customer-tab-button-relationships" hidden><div class="uk-flex uk-flex-between uk-flex-middle uk-flex-wrap" style="gap:10px"><div><h3 class="uk-margin-remove">Unternehmensbeziehungen</h3><div class="w-small w-muted">Mutter- und Tochterzuordnungen werden gespeichert; alle weiteren Beziehungen werden automatisch abgeleitet.</div></div><div class="uk-flex uk-flex-middle uk-flex-wrap" style="gap:8px"><span class="uk-label w-badge-inactive">'.$companyRelationshipCount.' verbundene Gesellschaft'.($companyRelationshipCount===1?'':'en').'</span>'.(Auth::can('customers.edit')?'<a class="uk-button uk-button-default uk-button-small" href="/system/customers/edit?id='.$id.'#customer-company-hierarchy"><span uk-icon="pencil"></span> Beziehungen bearbeiten</a>':'').'</div></div>';
echo '<div class="w-company-relation-grid uk-margin-top">';
echo '<div class="w-company-relation-column"><h4><span uk-icon="icon: arrow-up; ratio: .8"></span> Übergeordnete Gesellschaften</h4>';
if ($companyAncestors) {
    $ancestorCount = count($companyAncestors);
    foreach ($companyAncestors as $index=>$row) {
        $depth = (int)($row['relation_depth'] ?? ($index+1));
        $label = $depth === 1 ? 'Muttergesellschaft' : ($index === $ancestorCount-1 ? 'Konzernobergesellschaft' : 'Übergeordnete Gesellschaft · '.$depth.'. Ebene');
        echo $companyRelationRow($row, $label, 'arrow-up');
    }
} else {
    echo '<div class="w-small w-muted">Keine Muttergesellschaft – dieses Unternehmen ist die Konzernspitze oder eigenständig.</div>';
}
echo '</div>';
echo '<div class="w-company-relation-column"><h4><span uk-icon="icon: users; ratio: .8"></span> Gleiche Ebene</h4>';
$currentRelationLabel = ((int)($companyCurrent['parent_customer_id'] ?? 0) > 0) ? 'Aktuelle Ebene' : (!empty($companyDescendants) ? 'Konzernspitze' : 'Eigenständiges Unternehmen');
echo $companyRelationRow($companyCurrent ?: $c, $currentRelationLabel, 'home', true);
foreach ($companySiblings as $row) { echo $companyRelationRow($row, 'Schwestergesellschaft', 'users'); }
echo '</div>';
echo '<div class="w-company-relation-column"><h4><span uk-icon="icon: arrow-down; ratio: .8"></span> Untergeordnete Gesellschaften</h4>';
if ($companyDescendants) {
    foreach ($companyDescendants as $row) {
        $depth = (int)($row['relation_depth'] ?? 1);
        $label = $depth === 1 ? 'Tochtergesellschaft' : ($depth === 2 ? 'Enkelgesellschaft' : 'Untergesellschaft · '.$depth.'. Ebene');
        echo $companyRelationRow($row, $label, 'arrow-down');
    }
} else {
    echo '<div class="w-small w-muted">Keine Tochtergesellschaften vorhanden.</div>';
}
echo '</div></div>';
if ($companyOtherRelated) {
    echo '<div class="w-company-relation-column uk-margin-top"><h4><span uk-icon="icon: link; ratio: .8"></span> Weitere Konzerngesellschaften</h4><div class="uk-grid-small uk-child-width-1-2@m" uk-grid>';
    foreach ($companyOtherRelated as $row) { echo '<div>'.$companyRelationRow($row, 'Weitere Konzerngesellschaft', 'link').'</div>'; }
    echo '</div></div>';
}
echo '</div>';
$customerOfferContactsManageLink = Auth::can('offers.blocks')
    ? '<a class="uk-button uk-button-default uk-button-small" href="/system/settings/contacts"><span uk-icon="users"></span> Ansprechpartner verwalten</a>'
    : '';
echo '<div id="customer-offer-contact-defaults" class="uk-card uk-card-default uk-card-body w-card w-tab-panel uk-margin-top" data-customer-tab-panel="overview" role="tabpanel" aria-labelledby="customer-tab-button-overview"><div class="uk-flex uk-flex-between uk-flex-middle uk-flex-wrap" style="gap:10px"><div><h3 class="uk-margin-remove">Zuständigkeit Angebote</h3><div class="w-small w-muted">Vordefinierter Innendienst und Kundenbetreuer für neue Angebote dieses Kunden.</div></div>'.$customerOfferContactsManageLink.'</div><div class="uk-margin-small-top">'.(new \App\Views\ViewRenderer())->render('offers/contact/customer-default-cards', ['labels'=>$customerDefaultContactLabels]).'</div>';
if ($customerOfferContactsError!=='') { echo '<div class="uk-alert-danger" uk-alert>'.e($customerOfferContactsError).'</div>'; }
if (Auth::can('customers.edit') && $offerContext!==null) echo \App\Admin\Ui::button('Betreuung bearbeiten','/system/customers/edit?'.http_build_query(['id'=>$id,'tenant'=>$offerContext['tenant']]),'secondary','pencil');
if (Auth::can('customers.edit') && $offerContext===null) {
    echo '<form method="post" action="/system/customers/default-offer-contacts" class="uk-margin-top"><input type="hidden" name="_csrf" value="'.e(csrf_token()).'"><input type="hidden" name="customer_id" value="'.(int)$id.'"><div class="uk-grid-small" uk-grid>';
    echo '<div class="uk-width-1-2@m"><label>Innendienst Standard</label><select class="uk-select" name="default_processor_contact_id"><option value="0">Kein Standard-Innendienst</option>';
    foreach (\App\Services\PersonNameService::forList($customerDefaultProcessorOptions) as $wc) { echo '<option value="'.(int)$wc['id'].'"'.selected((int)($c['default_processor_contact_id'] ?? 0), (int)$wc['id']).'>'.e(\App\Services\OfferContactRoleService::optionLabel($wc)).'</option>'; }
    echo '</select></div>';
    echo '<div class="uk-width-1-2@m"><label>Kundenbetreuer Standard</label>'.'<select class="uk-select" name="default_sales_contact_id"'.(!$canManageSales?' disabled':'').'><option value="0">Kein Standard-Kundenbetreuer</option>';
    foreach (\App\Services\PersonNameService::forList($customerDefaultSalesOptions) as $wc) { echo '<option value="'.(int)$wc['id'].'"'.selected((int)($c['default_sales_contact_id'] ?? 0), (int)$wc['id']).'>'.e(\App\Services\OfferContactRoleService::optionLabel($wc)).'</option>'; }
    echo '</select>'.(!$canManageSales && $id>0 ? '<div class="uk-margin-small-top"><a class="uk-button uk-button-text uk-button-small" href="/system/sales-assignment-requests/create?entity_type=customer&amp;entity_id='.(int)$id.'">Änderung anfordern</a></div>' : '').'</div><div class="uk-width-1-1"><button class="uk-button w-primary"><span uk-icon="check"></span> Zuständigkeit speichern</button></div></div></form>';
}
echo '</div>';
$customerPaymentNetDays = (($c['payment_terms_days'] ?? '') !== '' && ($c['payment_terms_days'] ?? null) !== null) ? (int)$c['payment_terms_days'] : null;
$customerPaymentTermsDisplay = \App\Services\CustomerPaymentTermsService::display($customerPaymentNetDays, $paymentDiscountTiers);
$customerInvoiceCycleRaw = trim((string)($c['invoice_cycle'] ?? ''));
$customerInvoiceCycleDisplay = $customerInvoiceCycleRaw !== '' ? (preg_match('/^\d+$/', $customerInvoiceCycleRaw) ? (int)$customerInvoiceCycleRaw.' Tage' : $customerInvoiceCycleRaw) : '—';
echo '<div id="customer-tab-panel-financial" class="uk-card uk-card-default uk-card-body w-card w-tab-panel" data-customer-tab-panel="financial" role="tabpanel" aria-labelledby="customer-tab-button-financial" hidden><div class="uk-flex uk-flex-between uk-flex-middle uk-flex-wrap" style="gap:10px"><div><h3 class="uk-margin-remove">Finanzdaten</h3><div class="w-small w-muted">UID-Prüfung, Firmenbuch, Zahlungsziel und Fakturenlauf.</div></div><div class="uk-flex uk-flex-wrap" style="gap:6px"><button class="uk-button uk-button-default uk-button-small" type="button" id="customerShowVatCheckBtn2"'.(trim((string)($c['uid_number'] ?? '')) === '' ? ' disabled' : '').'><span uk-icon="search"></span> UID prüfen</button><a class="uk-button uk-button-default uk-button-small" href="'.e(!empty($paymentContext)?\App\Tenancy\CustomerPaymentRequest::redirect('/system/customers/edit?id='.$id,$paymentContext['tenant']).'#customer-edit-register':'/system/customers/edit?id='.$id).'"><span uk-icon="pencil"></span> Daten bearbeiten</a></div></div>';
require __DIR__.'/payment-tenant-tabs.php';
echo '<div class="uk-grid-small uk-margin-top" uk-grid>';
echo '<div class="uk-width-1-2@m"><div class="w-soft uk-padding-small"><h4 class="uk-margin-small-bottom">Registerdaten</h4><dl class="uk-description-list uk-margin-remove"><dt>UID-Nummer</dt><dd>'.e($customerUidDisplay).'</dd><dt>Firmenbuchnummer</dt><dd>'.($customerCompanyRegisterNumber !== '' ? e($customerCompanyRegisterNumber).'<br><a class="w-small" href="'.e($customerOpenFirmenbuchUrl).'" target="_blank" rel="noopener"><span uk-icon="link"></span> OpenFirmenbuch öffnen</a>' : '—').'</dd><dt>ZVR-Zahl / Vereinsregister</dt><dd>'.($customerZvrNumber !== '' ? e($customerZvrNumber).'<br>' : '—<br>').'<a class="w-small" href="'.e($customerZvrSearchUrl).'" target="_blank" rel="noopener"><span uk-icon="link"></span> Vereinsregister öffnen</a></dd></dl></div></div>';
echo '<div class="uk-width-1-2@m"><div class="w-soft uk-padding-small"><h4 class="uk-margin-small-bottom">Abrechnung'.(!empty($paymentContext)?' · '.e($paymentContext['name']):'').'</h4><dl class="uk-description-list uk-margin-remove"><dt>BMD-Debitorennummer</dt><dd>'.($customerBmdDebitorNumber !== '' ? '<code>'.e($customerBmdDebitorNumber).'</code>' : '—').'</dd><dt>Zahlungsbedingung</dt><dd>'.e($customerPaymentTermsDisplay).'</dd><dt>Fakturenlauf</dt><dd>'.e($customerInvoiceCycleDisplay).'</dd></dl></div></div>';
echo '<div class="uk-width-1-1"><label>Finanzdaten</label><textarea class="uk-textarea" rows="5" readonly>'.e($customerFinancialDataText !== '' ? $customerFinancialDataText : '—').'</textarea><div class="w-small w-muted uk-margin-small-top">Quelle: '.e((string)(($c['financial_data_source'] ?? '') ?: '—')).(!empty($c['financial_data_updated_at']) ? ' · Aktualisiert: '.e(date('d.m.Y H:i', strtotime((string)$c['financial_data_updated_at']))) : '').'</div></div>';
echo '</div>';
echo '<div id="vat-check-log" class="uk-margin-top"><h4 class="uk-margin-small-bottom">UID-Prüfprotokoll</h4><div class="w-small w-muted uk-margin-small-bottom">Chronologische Liste aller VIES-Prüfungen zu diesem Kunden.</div><div class="uk-overflow-auto"><table class="uk-table uk-table-small uk-table-divider uk-table-middle"><thead><tr><th>Datum/Uhrzeit</th><th>UID</th><th>UID</th><th>Firmenname</th><th>Adresse</th><th>VIES-Daten</th><th>Meldung</th></tr></thead><tbody>';
foreach($vatChecks as $vc){
    echo '<tr><td>'.e(date('d.m.Y H:i', strtotime((string)$vc['checked_at']))).'</td><td><code>'.e($vc['uid_checked'] ?: $vc['uid_input']).'</code><div class="w-small w-muted">Eingabe: '.e($vc['uid_input']).'</div></td><td>'.\App\Views\VatReportFormatter::checkBadge((bool)$vc['check_ok'], (bool)$vc['is_valid']).'</td><td>'.\App\Views\VatReportFormatter::compareStatusBadge((string)($vc['name_match_status'] ?? '')).'<div class="w-small w-muted">'.(isset($vc['name_match_score']) ? (int)$vc['name_match_score'].'%' : '—').'</div></td><td>'.\App\Views\VatReportFormatter::compareStatusBadge((string)($vc['address_match_status'] ?? '')).'<div class="w-small w-muted">'.(isset($vc['address_match_score']) ? (int)$vc['address_match_score'].'%' : '—').'</div></td><td><strong>'.e($vc['vies_name'] ?: '—').'</strong><div class="w-small w-muted">'.nl2br(e($vc['vies_address'] ?: '—')).'</div><div class="w-small">'.e($vc['comparison_summary'] ?: '').'</div></td><td>'.\App\Views\VatReportFormatter::comparisonOverallBadge((string)($vc['comparison_status'] ?? '')).'<div class="w-small w-muted">'.e($vc['message'] ?: '—').'</div></td></tr>';
}
if(!$vatChecks){ echo '<tr><td colspan="7" class="w-muted">Noch keine UID-Prüfung gespeichert.</td></tr>'; }
echo '</tbody></table></div></div></div>';
echo '<script id="wenzel-vies-show-check-v548">
(function(){
  var csrf = "'.e(csrf_token()).'";
  var customerId = "'.(int)$id.'";
  var uidNumber = '.json_encode((string)($c['uid_number'] ?? ''), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES).';
  var countryCode = '.json_encode((string)($c['country_code'] ?? ''), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES).';
  var customerData = {
name: '.json_encode((string)($c['name'] ?? ''), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES).',
legal_name: '.json_encode((string)($c['legal_name'] ?? ''), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES).',
street: '.json_encode((string)($c['street'] ?? ''), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES).',
zip: '.json_encode((string)($c['zip'] ?? ''), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES).',
city: '.json_encode((string)($c['city'] ?? ''), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES).'
  };

  function esc(value){
return String(value || "").replace(/[&<>"]/g, function(c){
  return {"&":"&amp;","<":"&lt;",">":"&gt;","\\"":"&quot;"}[c] || c;
});
  }

  function setButtons(disabled){
["customerShowVatCheckBtn","customerShowVatCheckBtn2"].forEach(function(id){
  var btn = document.getElementById(id);
  if(btn && uidNumber){ btn.disabled = !!disabled; }
});
  }

  function resultBox(){ return document.getElementById("customerShowVatCheckResult"); }

  function runCheck(){
if(window.wenzelCustomerShowVatCheckRunning){ return false; }
if(!uidNumber){
  var r = resultBox();
  if(r){ r.innerHTML = "<div class=\\"uk-alert-warning\\" uk-alert>Keine UID beim Kunden hinterlegt.</div>"; }
  return false;
}
window.wenzelCustomerShowVatCheckRunning = true;
setButtons(true);

var r = resultBox();
if(r){ r.innerHTML = "<div class=\\"uk-alert-primary\\" uk-alert>UID wird über VIES geprüft …</div>"; }

var body = new URLSearchParams();
body.set("_csrf", csrf);
body.set("customer_id", customerId);
body.set("uid_number", uidNumber);
body.set("country_code", countryCode);
Object.keys(customerData).forEach(function(k){ body.set(k, customerData[k] || ""); });

fetch("/system/customers/check-vat", {
  method: "POST",
  credentials: "same-origin",
  headers: {"Content-Type":"application/x-www-form-urlencoded; charset=UTF-8", "Accept":"application/json"},
  body: body.toString()
})
.then(function(response){
  return response.text().then(function(text){
    try { return JSON.parse(text); }
    catch(e) { throw new Error("Endpoint liefert keine JSON-Antwort. HTTP " + response.status + ": " + text.substring(0, 220)); }
  });
})
.then(function(data){
  window.wenzelCustomerShowVatCheckRunning = false;
  setButtons(false);
  var cls = (data.ok && data.valid) ? "uk-alert-success" : (data.ok ? "uk-alert-danger" : "uk-alert-warning");
  var html = "<div class=\\"" + cls + "\\" uk-alert><strong>" + esc(data.message || "Keine Meldung") + "</strong>";
  if(data.uid){ html += "<br>Geprüfte UID: <code>" + esc(data.uid) + "</code>"; }
  if(data.name){ html += "<br>Name: " + esc(data.name); }
  if(data.address){ html += "<br>Adresse: " + esc(String(data.address).replace(/\\n/g, ", ")); }
  if(data.comparison){
    html += "<hr><strong>Datenvergleich</strong>";
    html += "<br>Firmenname: " + esc(data.comparison.name_match_status || "offen") + " (" + esc(data.comparison.name_match_score) + "%)";
    html += "<br>Adresse: " + esc(data.comparison.address_match_status || "offen") + " (" + esc(data.comparison.address_match_score) + "%)";
  }
  html += "<br><span class=\\"w-small\\">Die Prüfung wurde gespeichert. Seite wird aktualisiert …</span></div>";
  if(r){ r.innerHTML = html; }
  window.setTimeout(function(){ window.location.href = "/system/customers/show?id=" + encodeURIComponent(customerId) + "&saved=1#vat-check-log"; }, 900);
})
.catch(function(error){
  window.wenzelCustomerShowVatCheckRunning = false;
  setButtons(false);
  if(r){ r.innerHTML = "<div class=\\"uk-alert-danger\\" uk-alert>UID-Prüfung konnte nicht ausgeführt werden.<br><span class=\\"w-small\\">" + esc(error && error.message ? error.message : "Unbekannter Fehler") + "</span></div>"; }
});

return false;
  }

  function init(){
["customerShowVatCheckBtn","customerShowVatCheckBtn2"].forEach(function(id){
  var btn = document.getElementById(id);
  if(!btn || btn.getAttribute("data-vies-bound") === "1"){ return; }
  btn.setAttribute("data-vies-bound", "1");
  btn.addEventListener("click", function(ev){ ev.preventDefault(); runCheck(); });
});
  }

  if(document.readyState === "loading"){ document.addEventListener("DOMContentLoaded", init); } else { init(); }
})();
</script>';
echo '<div id="customer-tab-panel-contacts" class="uk-card uk-card-default uk-card-body w-card w-tab-panel" data-customer-tab-panel="contacts" role="tabpanel" aria-labelledby="customer-tab-button-contacts" hidden><div class="uk-flex uk-flex-between uk-flex-middle uk-flex-wrap" style="gap:10px"><div><h3 class="uk-margin-remove">Ansprechpartner</h3><div class="w-small w-muted">Alle dem Unternehmen zugeordneten Ansprechpartner und Kontaktkanäle.</div></div><a class="uk-button uk-button-small w-primary" href="/system/customer-contact/edit?customer_id='.$id.'"><span uk-icon="plus"></span> Ansprechpartner anlegen</a></div><div class="uk-overflow-auto uk-margin-top"><table class="uk-table uk-table-small uk-table-divider uk-table-middle"><thead><tr><th>Name</th><th>Funktion</th><th>Kontakt</th><th class="uk-text-right">Aktion</th></tr></thead><tbody>';
foreach(\App\Services\PersonNameService::forList($contacts) as $r) {
    $primaryContactBadge=(new \App\Views\ViewRenderer())->render('customer-contacts/primary-badge', ['contact'=>$r]);
    $contactStatus = strtolower(trim((string)($r['status'] ?? 'active')));
    $contactIsInactive = $contactStatus === 'inactive';
    $contactName = \App\Services\PersonNameService::listLabel($r);
    $contactEmail = trim((string)($r['email'] ?? ''));
    $contactPhone = trim((string)($r['phone'] ?: ($r['mobile'] ?? '')));
    $contactChannels = [];
    if ($contactPhone !== '') { $contactChannels[] = '<a href="tel:'.e(preg_replace('/[^0-9+]/','',$contactPhone)).'"><span uk-icon="receiver; ratio: .75"></span> '.e($contactPhone).'</a>'; }
    if ($contactEmail !== '') { $contactChannels[] = '<a href="mailto:'.e($contactEmail).'"><span uk-icon="mail; ratio: .75"></span> '.e($contactEmail).'</a>'; }
    $contactBranch = trim((string)($r['branch_label'] ?: $r['branch_name'] ?: ''));
    if ($contactBranch !== '' && trim((string)($r['branch_city'] ?? '')) !== '') { $contactBranch .= ' · '.trim((string)$r['branch_city']); }
    echo '<tr id="customer-contact-'.(int)$r['id'].'" class="wc-customer-contact-overview-row'.($contactIsInactive ? ' is-inactive' : '').'"><td><div class="w-contact-name-row"><strong>'.e($contactName !== '' ? $contactName : 'Ansprechpartner').'</strong>'.$primaryContactBadge.($contactIsInactive ? '<span class="w-contact-status is-inactive">Inaktiv</span>' : '').'</div>'.(!empty($r['department'])?'<div class="w-small w-muted">'.e((string)$r['department']).'</div>':'').($contactBranch!==''?'<div class="w-small w-muted"><span uk-icon="location; ratio: .7"></span> '.e($contactBranch).'</div>':'').'</td><td>'.e((string)($r['position'] ?: '—')).'</td><td>'.($contactChannels ? implode('<br>',$contactChannels) : '<span class="w-muted">—</span>').'</td><td class="uk-text-right"><div class="w-table-actions"><a class="wc-button wc-button--secondary wc-button--small wc-button--icon" href="/system/customer-contact/edit?customer_id='.$id.'&id='.(int)$r['id'].'" aria-label="Ansprechpartner bearbeiten" title="Ansprechpartner bearbeiten"><span uk-icon="pencil" aria-hidden="true"></span></a><form method="post" action="/system/customer-contact/delete" class="uk-display-inline" onsubmit="return confirm(&quot;Ansprechpartner wirklich löschen? Der Kontakt wird archiviert; historische Verknüpfungen bleiben erhalten.&quot;);">'.csrf_field().'<input type="hidden" name="id" value="'.(int)$r['id'].'"><input type="hidden" name="customer_id" value="'.$id.'"><input type="hidden" name="return_to" value="customer"><button class="wc-button wc-button--danger wc-button--small wc-button--icon" type="submit" aria-label="Ansprechpartner löschen" title="Ansprechpartner löschen"><span uk-icon="trash" aria-hidden="true"></span></button></form></div></td></tr>';
}
if(!$contacts) echo '<tr><td colspan="4"><div class="w-empty">Noch keine Ansprechpartner vorhanden.</div></td></tr>';
echo '</tbody></table></div></div>';

$customerAddressTypeLabels = \App\Services\CustomerAddressService::typeLabels();
$mainAddressQualityReason = trim((string)($c['address_quality_reason'] ?? ''));
$mainAddressQualityHtml = trim((string)($c['address_quality_status'] ?? '')) !== '' ? '<div class="uk-alert-warning uk-padding-small uk-margin-small-top"><strong>Adresse pruefen:</strong> '.nl2br(e($mainAddressQualityReason !== '' ? $mainAddressQualityReason : 'Diese Hauptadresse ist als pruefpflichtig markiert.')).'</div>' : '';
echo '<div id="customer-tab-panel-addresses" class="uk-card uk-card-default uk-card-body w-card w-tab-panel" data-customer-tab-panel="addresses" role="tabpanel" aria-labelledby="customer-tab-button-addresses" hidden><div class="uk-flex uk-flex-between uk-flex-middle uk-flex-wrap" style="gap:10px"><div><h3 class="uk-margin-remove">Adressen</h3>'.($tenantOpen('/system/tools/address-map') ? '<a class="wc-button wc-button--secondary wc-button--small" href="/system/tools/address-map?customer_id='.$id.'">Adresskarten</a>' : '<button class="wc-button wc-button--secondary wc-button--small" type="button" disabled title="'.$tenantClosed.'">Adresskarten</button>').'<div class="w-small w-muted">Hauptadresse, Niederlassungen, Projekt-, Liefer-, Abhol- und sonstige Zusatzadressen inklusive Shipping.net-Kundennummern.</div></div><a class="uk-button uk-button-small w-primary" href="/system/customer-address/edit?customer_id='.$id.'"><span uk-icon="plus"></span> Adresse anlegen</a></div><div class="uk-overflow-auto uk-margin-top"><table class="uk-table uk-table-small uk-table-divider uk-table-middle"><thead><tr><th>Bezeichnung</th><th>Typ</th><th>Adresse</th><th>SN-Kundennummer</th><th class="uk-text-right">Aktion</th></tr></thead><tbody>';
$mainCustomerNameHtml = e((string)($c['name'] ?? '')).(!empty($c['name_addition']) ? '<br>'.e((string)$c['name_addition']) : '');
$mainCustomerStreetHtml = implode('<br>', array_map(static fn(string $line): string => e($line), array_values(array_filter([
    trim((string)($c['street'] ?? '')),
    trim((string)($c['street_addition'] ?? '')),
], static fn(string $line): bool => $line !== ''))));
$mainCustomerPlace = trim((string)($c['zip'] ?? '').' '.(string)($c['city'] ?? ''));
$mainCustomerAddressHtml = $mainCustomerStreetHtml.($mainCustomerStreetHtml !== '' && $mainCustomerPlace !== '' ? '<br>' : '').e($mainCustomerPlace);
echo '<tr><td><strong>Hauptadresse</strong><div class="w-small w-muted">'.$mainCustomerNameHtml.'</div></td><td><span class="uk-label w-badge-inactive">Hauptadresse</span></td><td>'.($mainCustomerAddressHtml !== '' ? $mainCustomerAddressHtml : '—').'<div class="w-small w-muted">'.e(\App\Services\CountryDisplayService::name((string)($c['country_code'] ?? ''))).($customerRegionName!==''?' · '.e($customerRegionName):'').'</div>'.$mainAddressQualityHtml.'</td><td>'.(trim((string)($shippingnetMainAddress['source_customer_number'] ?? '')) !== '' ? '<code>'.e((string)$shippingnetMainAddress['source_customer_number']).'</code>' : '—').'</td><td class="uk-text-right"><a class="uk-button uk-button-default uk-button-small" href="/system/customers/edit?id='.$id.'"><span uk-icon="pencil"></span> Bearbeiten</a></td></tr>';
foreach($addresses as $r) {
    $addressTypeCode=(string)($r['address_type'] ?? 'other');
    $addressTypeLabel=$customerAddressTypeLabels[$addressTypeCode] ?? $addressTypeCode;
    $addressLabel=trim((string)($r['label'] ?? '')) !== '' ? (string)$r['label'] : $addressTypeLabel;
    $addressLine=trim((string)($r['street'] ?? '').', '.(string)($r['zip'] ?? '').' '.(string)($r['city'] ?? ''));
    $addressQualityReason = trim((string)($r['address_quality_reason'] ?? ''));
    $addressQualityHtml = trim((string)($r['address_quality_status'] ?? '')) !== '' ? '<div class="uk-alert-warning uk-padding-small uk-margin-small-top"><strong>Adresse pruefen:</strong> '.nl2br(e($addressQualityReason !== '' ? $addressQualityReason : 'Diese Adresse ist als pruefpflichtig markiert.')).'</div>' : '';
    echo '<tr><td><strong>'.e($addressLabel).'</strong>'.(!empty($r['name'])?'<div class="w-small w-muted">'.e((string)$r['name']).'</div>':'').'</td><td><span class="uk-label w-badge-inactive">'.e($addressTypeLabel).'</span>'.(!empty($r['is_default'])?'<div class="w-small w-muted uk-margin-small-top">Standardadresse</div>':'').'</td><td>'.e($addressLine !== ',' ? $addressLine : '—').(!empty($r['country_code'])?'<div class="w-small w-muted">'.e(\App\Services\CountryDisplayService::name((string)$r['country_code'])).(($r['region_name'] ?? '')!==''?' · '.e(($r['region_name'] ?? '')):'').'</div>':'').$addressQualityHtml.'</td><td>'.(trim((string)($r['shippingnet_customer_number'] ?? '')) !== '' ? '<code>'.e((string)$r['shippingnet_customer_number']).'</code>' : '—').'</td><td class="uk-text-right"><div class="w-table-actions"><a class="uk-button uk-button-default uk-button-small" href="/system/customer-address/edit?customer_id='.$id.'&id='.(int)$r['id'].'"><span uk-icon="pencil"></span> Bearbeiten</a>';
    $deleteCustomerId=$id;$deleteAddressId=(int)$r['id'];$deleteReturnTo='customer';require __DIR__.'/../customer-addresses/delete-button.php';
    echo '</div></td></tr>';
}
if(!$addresses) echo '<tr><td colspan="5"><div class="w-empty">Noch keine Zusatzadressen vorhanden.</div></td></tr>';
echo '</tbody></table></div></div>';

echo $customerRoutesHtml;

$customerOfferStatusOptions = $customerOfferStatusLabels;
echo '<div id="customer-tab-panel-offers" class="uk-card uk-card-default uk-card-body w-card w-tab-panel" data-offer-total="'.(int)$customerOfferCount.'" data-total="'.(int)$customerCommercialCount.'" data-customer-tab-panel="offers" role="tabpanel" aria-labelledby="customer-tab-button-offers" hidden><div class="uk-flex uk-flex-between uk-flex-middle uk-flex-wrap" style="gap:10px"><div><h3 class="uk-margin-remove">Angebote &amp; Ausschreibungen</h3><div class="w-small w-muted">Kommerzielle Vorgänge dieses Unternehmens mit direktem Zugriff auf Angebote und Ausschreibungen.</div></div>'.($offerContext===null && Auth::can('offers.analytics') ? ''.($tenantOpen('/system/customers/offer-analysis') ? '<a class="wc-button wc-button--secondary" href="/system/customers/offer-analysis?customer_id='.$id.'"><span uk-icon="grid"></span> Auswertung</a>' : '<button class="wc-button wc-button--secondary" type="button" disabled title="'.$tenantClosed.'"><span uk-icon="grid"></span> Auswertung</button>').'' : '').'</div>';
if ($offerContext!==null) {
    require __DIR__.'/tenant-offers.php';
} elseif ($customerOffers) {
    echo '<div class="w-actionbar w-offers-actionbar uk-margin-top"><div class="w-filter-grid"><div><label for="customerOfferLiveSearch">Livesuche</label><input class="uk-input" id="customerOfferLiveSearch" type="search" autocomplete="off" placeholder="Angebotsnummer, Titel, Projekt, Status"></div><div><label for="customerOfferStatusFilter">Status</label><select class="uk-select" id="customerOfferStatusFilter"><option value="">Alle Stati</option>';
    foreach ($customerOfferStatusOptions as $offerStatusCode=>$offerStatusLabel) { echo '<option value="'.e($offerStatusCode).'">'.e($offerStatusLabel).'</option>'; }
    echo '</select></div><div><label for="customerOfferCompanyFilter">Anbietendes Unternehmen</label><select class="uk-select" id="customerOfferCompanyFilter"><option value="">Alle Unternehmen</option>';
    foreach($customerOfferCompanies as $companyId=>$companyName)echo '<option value="'.(int)$companyId.'">'.e($companyName).'</option>';
    echo '</select></div><div><label>&nbsp;</label><button class="uk-button uk-button-default" type="button" id="customerOfferFilterReset"><span uk-icon="refresh"></span> Zurücksetzen</button></div></div><div class="w-actions">'.($tenantOpen('/system/offers') ? '<a class="uk-button uk-button-default" href="/system/offers?q='.rawurlencode((string)($c['name'] ?? '')).'"><span uk-icon="list"></span> In Angebotsliste öffnen</a>' : '<button class="uk-button uk-button-default" type="button" disabled title="'.$tenantClosed.'"><span uk-icon="list"></span> In Angebotsliste öffnen</button>').''.($tenantOpen('/system/offers/create') ? '<a class="uk-button w-primary" href="/system/offers/create?customer_id='.$id.'"><span uk-icon="plus"></span> Angebot anlegen</a>' : '<button class="uk-button w-primary" type="button" disabled title="'.$tenantClosed.'"><span uk-icon="plus"></span> Angebot anlegen</button>').'</div></div><div class="w-muted w-small uk-margin-small-bottom" id="customerOfferFilterCount">'.count($customerOffers).' von '.$customerOfferCount.' Angeboten geladen</div>';
    $customerOfferOwnerInitials = static function (string $name): string {
        $parts = preg_split('/\s+/u', trim($name)) ?: [];
        $parts = array_values(array_filter($parts, static fn(string $part): bool => $part !== ''));
        if (!$parts) { return '—'; }
        $first = mb_substr($parts[0], 0, 1, 'UTF-8');
        $last = count($parts) > 1 ? mb_substr($parts[count($parts)-1], 0, 1, 'UTF-8') : '';
        return mb_strtoupper($first.$last, 'UTF-8');
    };
    echo '<div class="uk-card uk-card-default w-card w-table-card"><table class="uk-table uk-table-divider uk-table-hover uk-table-middle"><thead><tr><th>Angebot</th><th>Anbietende Firma</th><th>Inhaber</th><th>Projekt</th><th>Angebotsdatum<br><span class="w-small w-muted">Gültig bis</span></th><th>Status</th><th class="uk-text-right">Aktion</th></tr></thead><tbody>';
    foreach ($customerOffers as $offerRow) {
        $offerStatusCode = $offerRow['status_key'];
        $offerStatusLabel = $customerOfferStatusLabels[$offerStatusCode] ?? $offerStatusCode;
        $offerDate = !empty($offerRow['offer_date']) ? date('d.m.Y', strtotime((string)$offerRow['offer_date'])) : '—';
        $offerValidUntil = !empty($offerRow['valid_until']) ? date('d.m.Y', strtotime((string)$offerRow['valid_until'])) : '—';
        $offerTitle = trim((string)($offerRow['title'] ?? ''));
        $offerProject = trim((string)($offerRow['project_name'] ?? ''));
        $offerOwnerName = trim((string)($offerRow['owner_name'] ?? ''));
        $offerOwnerLabel = $offerOwnerName !== '' ? $offerOwnerName : 'Datensatzinhaber nicht hinterlegt';
        $offerOwnerAvatar = '<span class="wc-owner-avatar'.($offerOwnerName === '' ? ' wc-owner-avatar--empty' : '').'" title="'.e($offerOwnerLabel).'" uk-tooltip="title: '.e($offerOwnerLabel).'; pos: top">'.e($customerOfferOwnerInitials($offerOwnerName)).'</span>';
        $offerSearch = mb_strtolower(trim((string)($offerRow['offer_number'] ?? '').' '.$offerTitle.' '.$offerProject.' '.$offerDate.' '.$offerValidUntil.' '.$offerStatusLabel.' '.$offerStatusCode.' '.$offerOwnerName),'UTF-8');
        $versionNumber = max(1, (int)($offerRow['version_number'] ?? 1));
        $versionRootId = (int)($offerRow['version_root_id'] ?? 0);
        $versionMeta = '';
        if ($versionNumber > 1) {
            $versionMeta = '<div class="w-small"><span class="uk-label w-badge-active">Version '.(int)$versionNumber.'</span>'.($versionRootId > 0 ? ' <a class="w-muted" href="/system/offers/show?id='.$versionRootId.'">Basisangebot</a>' : '').'</div>';
        } elseif ($versionRootId === (int)$offerRow['id'] && $versionRootId > 0) {
            $versionMeta = '<div class="w-small"><span class="uk-label">Version 1</span></div>';
        }
        echo '<tr id="customer-offer-'.(int)$offerRow['id'].'" class="w-customer-offer-row js-offer-row" data-status="'.e($offerStatusCode).'" data-company="'.(int)($offerRow['offer_company_id']??0).'" data-search="'.e($offerSearch.' '.mb_strtolower((string)($offerRow['offer_company_name']??''),'UTF-8')).'"><td><strong>'.e((string)($offerRow['offer_number'] ?: 'Angebot ohne Angebotsnummer')).'</strong>'.$versionMeta.'<div class="w-small w-muted">'.\App\Views\TextDisplay::truncated($offerTitle !== '' ? $offerTitle : '—').'</div></td><td>'.e((string)($offerRow['offer_company_name']??'—')).'</td><td class="wc-owner-cell">'.$offerOwnerAvatar.'</td><td>'.e($offerProject !== '' ? $offerProject : '—').'</td><td>'.e($offerDate).'<div class="w-small w-muted">gültig bis '.e($offerValidUntil).'</div></td><td>'.$offerRow['status_html'].'</td><td><div class="w-table-actions"><a class="uk-button uk-button-default uk-button-small w-icon-button" href="/system/offers/pdf?id='.(int)$offerRow['id'].'" target="wc-offer-pdf-'.(int)$offerRow['id'].'" title="PDF öffnen" aria-label="PDF öffnen"><span uk-icon="file-pdf"></span></a><a class="uk-button uk-button-default uk-button-small" href="/system/offers/show?id='.(int)$offerRow['id'].'">Details</a><a class="uk-button uk-button-default uk-button-small w-icon-button" href="/system/offers/edit?id='.(int)$offerRow['id'].'" title="Angebot bearbeiten" aria-label="Angebot bearbeiten"><span uk-icon="pencil"></span></a><form method="post" action="/system/offers/hide" class="uk-display-inline" onsubmit="return confirm(&quot;Angebot in den Papierkorb verschieben? Es wird nur ausgeblendet und kann wiederhergestellt werden.&quot;);">'.csrf_field().'<input type="hidden" name="offer_id" value="'.(int)$offerRow['id'].'"><button class="uk-button uk-button-default uk-button-small w-icon-button" type="submit" title="In Papierkorb verschieben" aria-label="In Papierkorb verschieben"><span uk-icon="trash"></span></button></form></div></td></tr>';
    }
    echo '</tbody></table></div><div class="w-empty uk-margin-small-top" id="customerOfferNoMatches" hidden>Keine passenden Angebote gefunden.</div>';
} else {
    echo '<div class="w-empty uk-margin-top"><div><strong>Für dieses Unternehmen ist noch kein Angebot vorhanden.</strong><div class="w-small w-muted uk-margin-small-top">Lege das erste Angebot direkt mit diesem Unternehmen als Kunde an.</div></div>'.($tenantOpen('/system/offers/create') ? '<a class="uk-button w-primary" href="/system/offers/create?customer_id='.$id.'"><span uk-icon="plus"></span> Angebot anlegen</a>' : '<button class="uk-button w-primary" type="button" disabled title="'.$tenantClosed.'"><span uk-icon="plus"></span> Angebot anlegen</button>').'</div>';
}
if (!empty($customerTendersVisible) && $offerContext!==null) {
    require __DIR__.'/tenant-tenders.php';
} elseif (!empty($customerTendersVisible)) {
    $customerTenderStatusLabels = \App\Services\TenderCatalogService::statuses(false);
    echo '<hr class="uk-margin-large-top uk-margin-medium-bottom"><div class="w-actionbar"><div><h3 class="uk-margin-remove">Ausschreibungen</h3><div class="w-small w-muted uk-margin-small-top">Ausschreibungen dieses Unternehmens, nach Einreichfrist und letzter Änderung gereiht.</div></div><div class="w-actions"><a class="uk-button uk-button-default" href="/system/tenders?customer_id='.$id.'"><span uk-icon="list"></span> In Ausschreibungsliste öffnen</a>'.(Auth::can('tenders.edit') ? '<a class="uk-button w-primary" href="/system/tenders/create?customer_id='.$id.'"><span uk-icon="plus"></span> Ausschreibung anlegen</a>' : '').'</div></div>';
    if ($customerTenders) {
        $customerTenderFinalStatuses = \App\Services\TenderCatalogService::finalStatuses();
        echo '<div class="w-muted w-small uk-margin-small-bottom">'.count($customerTenders).' von '.$customerTenderCount.' Ausschreibungen geladen</div><div class="uk-card uk-card-default w-card w-table-card"><table class="uk-table uk-table-divider uk-table-hover uk-table-middle"><thead><tr><th>Ausschreibung</th><th>Verantwortlich</th><th>Priorität</th><th>Einreichfrist</th><th>Status</th><th class="uk-text-right">Aktion</th></tr></thead><tbody>';
        foreach ($customerTenders as $tenderRow) {
            $tenderStatusCode = (string)($tenderRow['status_code'] ?? 'draft');
            $tenderStatusLabel = (string)($customerTenderStatusLabels[$tenderStatusCode] ?? $tenderStatusCode);
            $tenderDeadline = !empty($tenderRow['submission_deadline']) ? date('d.m.Y H:i', strtotime((string)$tenderRow['submission_deadline'])) : '—';
            $deadlineClass = '';
            if (!empty($tenderRow['submission_deadline']) && !in_array($tenderStatusCode, $customerTenderFinalStatuses, true)) {
                $deadlineTs = strtotime((string)$tenderRow['submission_deadline']);
                $deadlineClass = $deadlineTs < time() ? ' uk-text-danger' : ($deadlineTs < strtotime('+7 days') ? ' uk-text-warning' : '');
            }
            echo '<tr><td><strong>'.\App\Views\TextDisplay::truncated((string)($tenderRow['title'] ?? 'Ausschreibung #'.(int)$tenderRow['id'])).'</strong><div class="w-small w-muted">Ausschreibung #'.(int)$tenderRow['id'].'</div></td><td>'.e((string)(($tenderRow['processor_name'] ?? '') ?: ($tenderRow['owner_name'] ?? '') ?: '—')).'</td><td>'.e(\App\Services\TenderCatalogService::priorityLabel((string)($tenderRow['priority_code'] ?? 'normal'))).'</td><td class="'.trim($deadlineClass).'">'.e($tenderDeadline).'</td><td><span class="uk-label w-badge-inactive">'.e($tenderStatusLabel).'</span></td><td><div class="w-table-actions"><a class="uk-button uk-button-default uk-button-small" href="/system/tenders/show?id='.(int)$tenderRow['id'].'">Details</a>'.(Auth::can('tenders.edit') ? '<a class="uk-button uk-button-default uk-button-small w-icon-button" href="/system/tenders/edit?id='.(int)$tenderRow['id'].'" title="Ausschreibung bearbeiten" aria-label="Ausschreibung bearbeiten"><span uk-icon="pencil"></span></a>' : '').'</div></td></tr>';
        }
        echo '</tbody></table></div>';
    } else {
        echo '<div class="w-empty uk-margin-top"><div><strong>Für dieses Unternehmen ist noch keine Ausschreibung vorhanden.</strong><div class="w-small w-muted uk-margin-small-top">Ausschreibungen werden hier gemeinsam mit den Angeboten dargestellt.</div></div>'.(Auth::can('tenders.edit') ? '<a class="uk-button w-primary" href="/system/tenders/create?customer_id='.$id.'"><span uk-icon="plus"></span> Ausschreibung anlegen</a>' : '').'</div>';
    }
}
echo '</div>';

if($offerContext!==null && empty($customerDocumentTenantMode)){require __DIR__.'/tenant-documents.php';}else{
echo '<div id="customer-tab-panel-documents" class="uk-card uk-card-default uk-card-body w-card w-tab-panel" data-total="'.(int)$customerDocumentCount.'" data-customer-tab-panel="documents" role="tabpanel" aria-labelledby="customer-tab-button-documents" hidden>';
echo '<div class="uk-flex uk-flex-between uk-flex-middle uk-flex-wrap" style="gap:10px"><div><h3 class="uk-margin-remove">Dokumente</h3><div class="w-small w-muted">Anschreiben, hochgeladene Dokumente und gespeicherte Adresskarten dieses Unternehmens.</div></div><div class="uk-flex uk-flex-wrap" style="gap:6px"><a class="uk-button uk-button-default uk-button-small" href="/system/documents?customer_id='.(int)$id.'"><span uk-icon="folder"></span> Alle Dokumente</a>'.(($canCreateCustomerDocument ?? Auth::can('customers.edit')) ? '<a class="uk-button w-primary uk-button-small" href="/system/documents/edit?customer_id='.(int)$id.'"><span uk-icon="plus"></span> Neues Anschreiben</a>' : '').'</div></div>';
require __DIR__.'/address-maps.php';
if (!$customerDocumentsReady) {
    echo '<div class="uk-alert-warning uk-margin-top" uk-alert>'.(!empty($customerDocumentUnavailableMessage)
        ? e($customerDocumentUnavailableMessage)
        : 'Das Dokumentenmodul ist noch nicht vollständig eingerichtet. Bitte die Migration <code>242_customer_documents.sql</code> ausführen.').'</div>';
} else {
    if ($canUploadCustomerDocument ?? Auth::can('customers.edit')) {
        $documentAccept = '.pdf,.doc,.docx,.xls,.xlsx,.jpg,.jpeg,.png,.webp,.zip,.txt,.csv,.eml,.msg,message/rfc822,application/vnd.ms-outlook';
        echo '<style>.w-customer-document-upload{padding:14px;border:1px solid var(--wc-color-border);border-radius:var(--wc-radius-md);background:var(--wc-color-surface-muted)}.w-customer-document-upload .wc-file-picker{min-height:96px;justify-content:center;border-style:dashed}.w-customer-document-upload__actions{display:flex;align-items:center;justify-content:flex-end;gap:10px;margin-top:10px}@media(max-width:520px){.w-customer-document-upload__actions{align-items:stretch;flex-direction:column}.w-customer-document-upload__actions .uk-button{width:100%}}</style>';
        echo '<form class="w-customer-document-upload uk-margin-top" method="post" action="/system/documents/upload" enctype="multipart/form-data">'.csrf_field().\App\Tenancy\TenantCustomerDocumentForm::fields($customerDocumentUploadForm??null).'<input type="hidden" name="customer_id" value="'.(int)$id.'"><input type="hidden" name="return_to_customer" value="1"><label class="wc-field__label" for="customerDocumentFiles">Dokumente hochladen</label>'.Ui::filePicker('documents[]', 'customerDocumentFiles', true, $documentAccept, ['required'=>true]).'<div class="w-customer-document-upload__actions"><span class="w-small w-muted">PDF, Office, Bild, ZIP, Text oder Outlook-E-Mail (EML/MSG) · maximal 25 MB je Datei</span><button class="uk-button w-primary" type="submit"><span uk-icon="upload"></span> Hochladen</button></div></form>';
    }
    if ($customerDocuments) {
    echo '<div class="uk-overflow-auto uk-margin-top"><table class="uk-table uk-table-small uk-table-divider uk-table-middle wc-table--responsive wc-table--auto"><thead><tr><th scope="col">Dokument</th><th scope="col">Ansprechpartner</th><th scope="col">Art</th><th scope="col">Status</th><th scope="col">Downloads</th><th scope="col">Aktualisiert</th><th scope="col" class="uk-text-right">Aktion</th></tr></thead><tbody>';
    foreach ($customerDocuments as $documentRow) {
        $documentId = (int)($documentRow['id'] ?? 0);
        $documentType = (string)($documentRow['document_type'] ?? 'upload');
        $documentStatus = (string)($documentRow['status'] ?? 'draft');
        $documentContact = trim((string)($documentRow['contact_title'] ?? '').' '.(string)($documentRow['contact_first_name'] ?? '').' '.(string)($documentRow['contact_last_name'] ?? ''));
        $documentUpdatedAt = (string)($documentRow['updated_at'] ?: $documentRow['created_at'] ?? '');
        $documentOpenUrl = $documentType === 'letter'
            ? '/system/documents/pdf?id='.$documentId.'&disposition=inline'
            : '/system/documents/download?id='.$documentId.'&disposition=inline';
        $documentBadgeStatus = $documentStatus === 'released' ? 'success' : ($documentStatus === 'rejected' ? 'danger' : 'neutral');
        echo '<tr id="customer-document-'.$documentId.'"><td data-label="Dokument"><a href="/system/documents/show?id='.$documentId.'"><strong>'.e((string)($documentRow['document_number'] ?: $documentRow['title'] ?: 'Dokument #'.$documentId)).'</strong></a><div class="w-small w-muted">'.e((string)($documentRow['title'] ?: $documentRow['original_name'] ?: '—')).'</div></td><td data-label="Ansprechpartner">'.e($documentContact !== '' ? $documentContact : '—').'</td><td data-label="Art">'.($documentType === 'letter' ? 'Anschreiben' : 'Upload').'</td><td data-label="Status">'.Ui::badge(CustomerDocumentService::statusLabel($documentStatus), $documentBadgeStatus).'</td><td data-label="Downloads">'.(int)($documentRow['download_count'] ?? 0).'</td><td data-label="Aktualisiert">'.e($documentUpdatedAt !== '' ? date('d.m.Y H:i', strtotime($documentUpdatedAt)) : '—').'</td><td data-label="Aktion" class="uk-text-right"><div class="w-table-actions">'.(($documentRow['_can_download']??true)?'<a class="uk-button uk-button-default uk-button-small w-icon-button" href="'.e($documentOpenUrl).'" target="_blank" rel="noopener" title="Dokument öffnen" aria-label="Dokument öffnen"><span uk-icon="'.($documentType === 'letter' ? 'file-pdf' : 'download').'"></span></a>':'').'<a class="uk-button uk-button-default uk-button-small" href="/system/documents/show?id='.$documentId.'">Details</a></div></td></tr>';
    }
    echo '</tbody></table></div>';
    } else {
        echo '<div class="w-empty uk-margin-top"><div><strong>Für dieses Unternehmen sind noch keine Anschreiben oder Uploads vorhanden.</strong><div class="w-small w-muted uk-margin-small-top">Erstelle ein Kundenanschreiben oder lade ein Dokument in die Kundenakte.</div></div>'.(($canCreateCustomerDocument ?? Auth::can('customers.edit')) ? '<a class="uk-button w-primary" href="/system/documents/edit?customer_id='.(int)$id.'"><span uk-icon="plus"></span> Anschreiben erstellen</a>' : '').'</div>';
    }
}
echo '</div>';

}
echo $customerTenderOriginalsPanel ?? '';
if($customerRevenueReady && $offerContext!==null){require __DIR__.'/tenant-revenue.php';}elseif ($customerRevenueReady) {
    $revMoney = static fn(float $value): string => number_format($value, 2, ',', '.') . ' €';
    $revPercent = static fn(mixed $value): string => $value === null || $value === '' ? '—' : number_format((float)$value, 2, ',', '.') . ' %';
    $companyRevenue = (float)($customerRevenueTotals['revenue'] ?? 0);
    $companyMargin = (float)($customerRevenueTotals['contribution_margin'] ?? 0);
    $companyMarginPercent = $companyRevenue != 0.0 ? $companyMargin / $companyRevenue * 100 : null;
    $groupRevenue = (float)($customerGroupRevenueTotals['revenue'] ?? 0);
    $groupMargin = (float)($customerGroupRevenueTotals['contribution_margin'] ?? 0);
    $groupMarginPercent = $groupRevenue != 0.0 ? $groupMargin / $groupRevenue * 100 : null;
    $companyRevenueUrl = '/system/revenue?'.http_build_query(['period'=>'custom','from'=>$customerRevenueRange['from'],'to'=>$customerRevenueRange['to'],'customer_id'=>$id]);
    $groupRevenueUrl = '/system/revenue?'.http_build_query(['period'=>'custom','from'=>$customerRevenueRange['from'],'to'=>$customerRevenueRange['to'],'group_customer_id'=>$id]);
    $bookingsRevenueUrl = '/system/revenue/bookings?'.http_build_query(['period'=>'custom','from'=>$customerRevenueRange['from'],'to'=>$customerRevenueRange['to'],'customer_id'=>$id]);
    $revenueExternalManageLink = Auth::can('revenue.manage') ? '<a class="uk-button uk-button-default uk-button-small" href="/system/revenue/customer-mappings?customer_id='.(int)$id.'"><span uk-icon="link"></span> Externe Nummern</a>' : '';

    $chartSettings = Layout::settings();
    $chartColor = static function (mixed $value, string $fallback): string {
        $candidate = strtoupper(trim((string)$value));
        return preg_match('/^#[0-9A-F]{6}$/', $candidate) ? $candidate : $fallback;
    };
    $chartRevenueColor = $chartColor($chartSettings['chart_revenue_color'] ?? '', '#82BC21');
    $chartMarginColor = $chartColor($chartSettings['chart_margin_color'] ?? '', '#111429');
    $chartTeamDefaults = ['#82BC21','#111429','#2F6FA3','#E7A73D','#8B5FBF','#2A9D8F','#D96C6C','#65758B'];
    $chartTeamPalette = [];
    foreach ($chartTeamDefaults as $chartTeamIndex => $chartTeamFallback) {
        $chartTeamPalette[] = $chartColor($chartSettings['chart_team_color_'.($chartTeamIndex + 1)] ?? '', $chartTeamFallback);
    }

    $customerChartSeries = RevenueReportingService::adaptiveChartSeries(
        $customerRevenueByMonth,
        (string)$customerRevenueRange['from'],
        (string)$customerRevenueRange['to']
    );
    $customerChartGranularityLabel = (string)($customerChartSeries['granularity_label'] ?? 'Monatliche');
    $revenueLineChart = [
        'labels'=>$customerChartSeries['labels'] ?? [],
        'series'=>[
            ['label'=>'Umsatz','color'=>$chartRevenueColor,'values'=>$customerChartSeries['revenue'] ?? []],
            ['label'=>'Deckungsbeitrag','color'=>$chartMarginColor,'values'=>$customerChartSeries['margin'] ?? []],
        ],
        'currency'=>'EUR',
        'granularity'=>$customerChartSeries['granularity'] ?? 'month',
    ];

    $teamRowsPositive = [];
    $teamRowsNonPositive = false;
    foreach ($customerRevenueByTeam as $teamRow) {
        $teamValue = round((float)($teamRow['revenue'] ?? 0), 2);
        if ($teamValue <= 0) {
            if ($teamValue < 0) { $teamRowsNonPositive = true; }
            continue;
        }
        $teamLabel = trim((string)($teamRow['group_key'] ?? ''));
        if ($teamLabel === '' || $teamLabel === '—') { $teamLabel = 'Ohne Team'; }
        $teamRowsPositive[] = ['label'=>$teamLabel,'value'=>$teamValue];
    }
    if (count($teamRowsPositive) > 8) {
        $teamOtherRows = array_splice($teamRowsPositive, 7);
        $teamOtherValue = array_sum(array_column($teamOtherRows, 'value'));
        $teamRowsPositive[] = ['label'=>'Sonstige','value'=>round((float)$teamOtherValue, 2)];
    }
    $teamPieItems = [];
    foreach ($teamRowsPositive as $teamIndex => $teamRow) {
        $teamPieItems[] = [
            'label'=>(string)$teamRow['label'],
            'value'=>(float)$teamRow['value'],
            'color'=>$chartTeamPalette[$teamIndex % count($chartTeamPalette)],
        ];
    }
    $teamPieChart = ['items'=>$teamPieItems,'currency'=>'EUR'];
    $lineChartJson = json_encode($revenueLineChart, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?: '{}';
    $pieChartJson = json_encode($teamPieChart, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?: '{}';

    echo '<div id="customer-tab-panel-revenue" class="uk-card uk-card-default uk-card-body w-card w-tab-panel" data-customer-tab-panel="revenue" role="tabpanel" aria-labelledby="customer-tab-button-revenue" hidden>';
    echo '<div class="wc-revenue-panel-header"><div><h3 class="uk-margin-remove">Umsätze & Deckungsbeiträge</h3><div class="w-small w-muted">'.e($customerRevenuePeriodSentence).' · Shipping.net und Translogica getrennt sowie kumuliert.</div></div><div class="wc-revenue-panel-actions"><a class="uk-button uk-button-default uk-button-small" href="'.e($companyRevenueUrl).'"><span uk-icon="database"></span> Unternehmensauswertung</a><a class="uk-button uk-button-default uk-button-small" href="'.e($groupRevenueUrl).'"><span uk-icon="users"></span> Konzernauswertung</a><a class="uk-button w-primary uk-button-small" href="'.e($bookingsRevenueUrl).'"><span uk-icon="list"></span> Buchungen</a>'.$revenueExternalManageLink.'</div></div>';
    echo '<div class="wc-revenue-year-filter uk-margin-top" aria-label="Umsatzzeitraum auswählen"><span class="wc-revenue-year-filter__label">Zeitraum</span><div class="wc-revenue-year-filter__buttons">';
    $totalActive = $customerRevenueIsTotal;
    $totalUrl = '/system/customers/show?'.http_build_query(['id'=>$id,'revenue_year'=>'all']).'#customer-tab-revenue';
    echo '<a class="wc-revenue-year-button'.($totalActive?' is-active':'').'" href="'.e($totalUrl).'"'.($totalActive?' aria-current="page"':'').'>Gesamt</a>';
    foreach ($customerRevenueYears as $revenueYearOption) {
        $yearActive = !$customerRevenueIsTotal && (int)$revenueYearOption === (int)$customerRevenueYear;
        $yearUrl = '/system/customers/show?'.http_build_query(['id'=>$id,'revenue_year'=>(int)$revenueYearOption]).'#customer-tab-revenue';
        echo '<a class="wc-revenue-year-button'.($yearActive?' is-active':'').'" href="'.e($yearUrl).'"'.($yearActive?' aria-current="page"':'').'>'.(int)$revenueYearOption.'</a>';
    }
    echo '</div></div>';
    echo '<div class="wc-revenue-kpis uk-margin-top"><article class="wc-revenue-kpi"><span class="wc-revenue-kpi__icon" uk-icon="database"></span><div><span>Umsatz Unternehmen</span><strong>'.$revMoney($companyRevenue).'</strong><small>'.(int)($customerRevenueTotals['booking_count'] ?? 0).' Buchungen</small></div></article><article class="wc-revenue-kpi"><span class="wc-revenue-kpi__icon" uk-icon="trending-up"></span><div><span>DB Unternehmen</span><strong>'.$revPercent($companyMarginPercent).'</strong><small>'.$revMoney($companyMargin).'</small></div></article><article class="wc-revenue-kpi"><span class="wc-revenue-kpi__icon" uk-icon="users"></span><div><span>Umsatz Konzern</span><strong>'.$revMoney($groupRevenue).'</strong><small>'.(int)($customerGroupRevenueTotals['booking_count'] ?? 0).' Buchungen</small></div></article><article class="wc-revenue-kpi"><span class="wc-revenue-kpi__icon" uk-icon="tag"></span><div><span>DB Konzern</span><strong>'.$revPercent($groupMarginPercent).'</strong><small>'.$revMoney($groupMargin).'</small></div></article></div>';
    echo '<div class="wc-revenue-chart-grid uk-margin-top"><section class="wc-card wc-chart-card" aria-labelledby="customer-revenue-line-title"><div class="wc-chart-card__header"><div><h4 id="customer-revenue-line-title">Umsatz und Deckungsbeitrag · '.e($customerRevenuePeriodLabel).'</h4><p>'.e($customerChartGranularityLabel).' Entwicklung des ausgewählten Unternehmens.</p></div></div>';
    if ($customerRevenueByMonth) {
        echo '<div class="wc-chart-host" data-wc-chart="line" data-chart-config="customerRevenueLineChart"></div><script type="application/json" id="customerRevenueLineChart">'.$lineChartJson.'</script>';
    } else {
        echo '<div class="wc-chart-empty">Für '.e($customerRevenuePeriodSentence).' sind keine Monatswerte vorhanden.</div>';
    }
    echo '</section><section class="wc-card wc-chart-card" aria-labelledby="customer-revenue-team-title"><div class="wc-chart-card__header"><div><h4 id="customer-revenue-team-title">Umsatz nach Teams · '.e($customerRevenuePeriodLabel).'</h4><p>Anteil der Teams am positiven Nettoumsatz des Unternehmens.</p></div></div>';
    if ($teamPieItems) {
        echo '<div class="wc-chart-host" data-wc-chart="pie" data-chart-config="customerRevenueTeamChart"></div><script type="application/json" id="customerRevenueTeamChart">'.$pieChartJson.'</script>';
        if ($teamRowsNonPositive) { echo '<div class="wc-chart-note">Teams mit negativem Nettoumsatz werden im Anteilsdiagramm nicht dargestellt.</div>'; }
    } else {
        echo '<div class="wc-chart-empty">Für '.e($customerRevenuePeriodSentence).' sind keine positiven Teamumsätze vorhanden.</div>';
    }
    echo '</section></div><script src="/assets/admin/revenue-charts.js?v=1385" defer></script>';
    echo '<div class="uk-grid-small uk-child-width-1-2@l uk-margin-top" uk-grid><div><div class="wc-card"><h4>Quellenvergleich · '.e($customerRevenuePeriodLabel).'</h4><div class="wc-table-wrap"><table class="uk-table uk-table-small uk-table-divider"><thead><tr><th>Quelle</th><th class="uk-text-right">Umsatz</th><th class="uk-text-right">Kosten</th><th class="uk-text-right">DB</th><th class="uk-text-right">DB %</th></tr></thead><tbody>';
    foreach ($customerRevenueBySource as $revRow) {
        echo '<tr><td><strong>'.e(RevenueReportingService::sourceLabel((string)$revRow['group_key'])).'</strong></td><td class="uk-text-right">'.$revMoney((float)$revRow['revenue']).'</td><td class="uk-text-right">'.$revMoney((float)$revRow['costs']).'</td><td class="uk-text-right"><strong>'.$revMoney((float)$revRow['contribution_margin']).'</strong></td><td class="uk-text-right">'.$revPercent($revRow['contribution_margin_percent']).'</td></tr>';
    }
    if ($customerRevenueBySource) {
        echo '<tr class="wc-revenue-total-row"><td><strong>Gesamt / kumuliert</strong></td><td class="uk-text-right"><strong>'.$revMoney($companyRevenue).'</strong></td><td class="uk-text-right"><strong>'.$revMoney((float)($customerRevenueTotals['costs'] ?? 0)).'</strong></td><td class="uk-text-right"><strong>'.$revMoney($companyMargin).'</strong></td><td class="uk-text-right"><strong>'.$revPercent($companyMarginPercent).'</strong></td></tr>';
    } else {
        echo '<tr><td colspan="5" class="w-muted">Für '.e($customerRevenuePeriodSentence).' sind keine Umsätze für dieses Unternehmen vorhanden.</td></tr>';
    }
    echo '</tbody></table></div></div></div><div><div class="wc-card"><h4>Externe Kundennummern</h4><div class="wc-table-wrap"><table class="uk-table uk-table-small uk-table-divider"><thead><tr><th>Quelle</th><th>Kundennummer</th><th>Adresse</th></tr></thead><tbody>';
    foreach ($customerExternalIds as $extRow) {
        $addressLabel = trim((string)($extRow['address_label'] ?: $extRow['address_name'] ?: ''));
        if ($addressLabel === '') { $addressLabel = 'Hauptadresse'; }
        $addressMeta = trim((string)($extRow['address_street'] ?? '').' '.(string)($extRow['address_zip'] ?? '').' '.(string)($extRow['address_city'] ?? ''));
        $externalCustomerNumber = trim((string)($extRow['source_customer_number'] ?? ''));
        $isShippingnetExternal = (string)($extRow['source'] ?? '') === 'shippingnet';
        echo '<tr><td>'.e(RevenueReportingService::sourceLabel((string)$extRow['source'])).'</td><td>'.($externalCustomerNumber !== ''?'<code>'.e($externalCustomerNumber).'</code>'.($isShippingnetExternal?'<div class="w-small w-muted">Primärschlüssel Umsatz</div>':''):'—').'</td><td><strong>'.e($addressLabel).'</strong>'.($addressMeta !== '' ? '<div class="w-small w-muted">'.e($addressMeta).'</div>' : '').'</td></tr>';
    }
    if (!$customerExternalIds) { echo '<tr><td colspan="3" class="w-muted">Noch keine Shipping.net- oder Translogica-Kundennummer zugeordnet.</td></tr>'; }
    echo '</tbody></table></div></div></div></div>';
    echo '<div class="wc-card uk-margin-top"><h4>Adressen und externe Nummern · '.e($customerRevenuePeriodLabel).'</h4><div class="wc-table-wrap"><table class="uk-table uk-table-small uk-table-divider"><thead><tr><th>Adresse / Quelle</th><th class="uk-text-right">Buchungen</th><th class="uk-text-right">Umsatz</th><th class="uk-text-right">Kosten</th><th class="uk-text-right">DB</th><th class="uk-text-right">DB %</th></tr></thead><tbody>';
    foreach ($customerRevenueByAddress as $revRow) {
        $rowRevenue = (float)$revRow['revenue'];
        $rowMargin = (float)$revRow['contribution_margin'];
        $rowSource = (string)($revRow['source'] ?? '');
        $rowExternalNumber = in_array($rowSource, ['shippingnet','translogica'], true) ? (string)($revRow['source_customer_number'] ?? '') : (string)($revRow['external_address_id'] ?? '');
        $rowExternalLabel = $rowSource === 'shippingnet' ? 'SN-Kundennr.' : ($rowSource === 'translogica' ? 'TL-Kundennr.' : 'Adressnr.');
        echo '<tr><td><strong>'.e((string)($revRow['group_label'] ?: 'Hauptadresse')).'</strong><div class="w-small w-muted">'.e(RevenueReportingService::sourceLabel($rowSource)).($rowExternalNumber !== ''?' · '.e($rowExternalLabel).' <code>'.e($rowExternalNumber).'</code>':'').'</div></td><td class="uk-text-right">'.(int)$revRow['booking_count'].'</td><td class="uk-text-right">'.$revMoney($rowRevenue).'</td><td class="uk-text-right">'.$revMoney((float)$revRow['costs']).'</td><td class="uk-text-right"><strong>'.$revMoney($rowMargin).'</strong></td><td class="uk-text-right">'.$revPercent($rowRevenue != 0.0 ? $rowMargin / $rowRevenue * 100 : null).'</td></tr>';
    }
    if (!$customerRevenueByAddress) { echo '<tr><td colspan="6" class="w-muted">Für '.e($customerRevenuePeriodSentence).' sind keine Adressumsätze vorhanden.</td></tr>'; }
    echo '</tbody></table></div></div></div>';
}

if($offerContext!==null){ require __DIR__.'/tenant-leads.php'; } else {
$customerLeadTypeOptions = [];
$customerLeadStatusOptions = [];
$customerLeadOwnerOptions = [];
$customerLeadHasUnassignedOwner = false;
foreach ($customerLeads as $leadRowForFilter) {
    $typeCode = (string)($leadRowForFilter['lead_type_code'] ?? '');
    $statusCode = (string)($leadRowForFilter['status_code'] ?? '');
    $ownerId = max(0, (int)($leadRowForFilter['responsible_user_id'] ?? 0));
    $ownerName = trim((string)($leadRowForFilter['user_name'] ?? ''));
    $ownerLabel = wenzel_user_last_first_label([
        'name'=>$ownerName,
        'first_name'=>(string)($leadRowForFilter['user_first_name'] ?? ''),
        'last_name'=>(string)($leadRowForFilter['user_last_name'] ?? ''),
    ]);
    if ($typeCode !== '') {
        $customerLeadTypeOptions[$typeCode] = \App\Services\LeadCatalogService::typeLabel($typeCode);
    }
    if ($statusCode !== '') {
        $customerLeadStatusOptions[$statusCode] = \App\Services\LeadCatalogService::label($leadStatusLabels, $statusCode);
    }
    if ($ownerId > 0) {
        $customerLeadOwnerOptions[$ownerId] = $ownerLabel !== '' ? $ownerLabel : 'Benutzer #'.$ownerId;
    } else {
        $customerLeadHasUnassignedOwner = true;
    }
}
asort($customerLeadTypeOptions, SORT_NATURAL | SORT_FLAG_CASE);
asort($customerLeadStatusOptions, SORT_NATURAL | SORT_FLAG_CASE);
uasort($customerLeadOwnerOptions, [\App\Services\PersonNameService::class, 'compareLabels']);
$customerPresentationContacts=[];
foreach ((array)$contacts as $presentationContact) {
    $presentationEmail=trim((string)($presentationContact['email'] ?? ''));
    if ($presentationEmail==='' || filter_var($presentationEmail,FILTER_VALIDATE_EMAIL)===false) { continue; }
    $presentationName=\App\Services\PersonNameService::listLabel($presentationContact);
    $customerPresentationContacts[]=[
        'id'=>(int)$presentationContact['id'],
        'label'=>($presentationName!=='' ? $presentationName : $presentationEmail).' · '.$presentationEmail,
        'is_primary'=>!empty($presentationContact['is_primary']),
    ];
}
usort($customerPresentationContacts,static fn(array $left,array $right): int => \App\Services\PersonNameService::compareLabels((string)$left['label'],(string)$right['label']));
$customerPresentationGeneralEmail=trim((string)($c['email'] ?? ''));
if (filter_var($customerPresentationGeneralEmail,FILTER_VALIDATE_EMAIL)===false) { $customerPresentationGeneralEmail=''; }
$canPrepareCustomerPresentation=Auth::can('customers.edit') && Auth::can('newsletters.manage') && in_array('presentation',\App\Tenancy\NewsletterTenantScope::menuTypes(),true);
$customerPresentationAction='';
if ($canPrepareCustomerPresentation && ($customerPresentationContacts || $customerPresentationGeneralEmail!=='') && !empty($customerPresentationTemplates)) {
    // Die Livesuche muss den gültigen Empfänger 0 von einer leeren Auswahl unterscheiden.
    $customerPresentationOptions='<option value="">Empfänger auswählen</option>';
    foreach ($customerPresentationContacts as $presentationContactIndex => $presentationContact) {
        $customerPresentationOptions.='<option value="'.(int)$presentationContact['id'].'"'.($presentationContactIndex===0 ? ' selected' : '').'>Empfänger · '.e((string)$presentationContact['label']).'</option>';
    }
    if ($customerPresentationGeneralEmail!=='') {
        $customerPresentationOptions.='<option value="0"'.(!$customerPresentationContacts ? ' selected' : '').'>Allgemeine Unternehmensadresse · '.e($customerPresentationGeneralEmail).'</option>';
    }
    $customerPresentationTemplateOptions='';
    foreach ((array)$customerPresentationTemplates as $presentationTemplate) {
        $customerPresentationTemplateOptions.='<option value="'.(int)$presentationTemplate['id'].'">Vorlage · '.e((string)$presentationTemplate['name']).'</option>';
    }
    $customerPresentationAction='<form method="post" action="/system/newsletters/company-presentation/customer" class="w-customer-presentation-form">'.csrf_field().($customerPresentationFields ?? '').'<input type="hidden" name="customer_id" value="'.(int)$id.'"><label class="uk-hidden" for="customerPresentationTemplate">Vorlage für die Firmenvorstellung</label><select class="uk-select uk-form-small" id="customerPresentationTemplate" name="template_id" required aria-label="Vorlage für die Firmenvorstellung">'.$customerPresentationTemplateOptions.'</select><label class="uk-hidden" for="customerPresentationContact">Empfänger der Firmenvorstellung</label><select class="uk-select uk-form-small" id="customerPresentationContact" name="customer_contact_id" required aria-label="Empfänger der Firmenvorstellung">'.$customerPresentationOptions.'</select><button class="uk-button uk-button-default uk-button-small" type="submit"><span uk-icon="mail"></span> Vorstellung senden</button></form>';
} elseif ($canPrepareCustomerPresentation) {
    $customerPresentationAction=empty($customerPresentationTemplates)
        ? '<a class="uk-button uk-button-default uk-button-small" href="'.e($customerPresentationTemplateUrl ?? '/system/newsletters/templates/create?category=presentation').'" title="Zuerst eine Vorlage der Kategorie Vorstellung anlegen"><span uk-icon="plus"></span> Vorstellungsvorlage anlegen</a>'
        : '<a class="uk-button uk-button-default uk-button-small" href="/system/customers/edit?id='.(int)$id.'" title="Zuerst eine allgemeine E-Mail-Adresse oder einen Ansprechpartner mit gültiger E-Mail-Adresse erfassen"><span uk-icon="mail"></span> Vorstellung senden</a>';
}

echo '<style id="w-customer-lead-filter-css-v1232">
.w-customer-presentation-form{display:flex;align-items:center;gap:6px;flex-wrap:wrap}.w-customer-presentation-form .uk-select{width:auto;min-width:220px;max-width:320px}.w-customer-lead-filter{display:grid;grid-template-columns:minmax(220px,1.5fr) repeat(3,minmax(145px,.7fr)) auto;gap:8px;align-items:end;background:#f8fafc;border:1px solid rgba(17,20,41,.08);border-radius:14px;padding:12px}.w-customer-lead-filter label{font-size:.76rem;font-weight:700;text-transform:uppercase;letter-spacing:.03em;color:#667085;margin-bottom:4px;display:block}.w-customer-lead-filter-meta{display:flex;align-items:center;gap:8px;flex-wrap:wrap;margin-top:8px}.w-customer-lead-filter-count{display:inline-flex;align-items:center;gap:6px;border-radius:999px;background:#fff;border:1px solid rgba(17,20,41,.08);padding:4px 10px;font-size:.82rem;color:#344054}.w-customer-lead-row[hidden]{display:none!important}.w-customer-lead-matchmark{background:rgba(130,188,33,.16);border-radius:4px;padding:0 2px}@media(max-width:1100px){.w-customer-lead-filter{grid-template-columns:repeat(2,minmax(0,1fr))}.w-customer-lead-filter>div:first-child{grid-column:1/-1}}@media(max-width:700px){.w-customer-presentation-form,.w-customer-presentation-form .uk-select,.w-customer-presentation-form .uk-button{width:100%;max-width:none}.w-customer-lead-filter{grid-template-columns:1fr}.w-customer-lead-filter>div:first-child{grid-column:auto}.w-customer-lead-filter .uk-button{width:100%}}
</style>';
echo '<div id="customer-leads-activities" class="uk-card uk-card-default uk-card-body w-card w-tab-panel" data-total="'.(int)$customerLeadCount.'" data-customer-tab-panel="leads" role="tabpanel" aria-labelledby="customer-tab-button-leads" hidden><div class="uk-flex uk-flex-between uk-flex-middle uk-flex-wrap" style="gap:10px"><div><h3 class="uk-margin-remove">Leads & Aktivitäten</h3><div class="w-small w-muted">Telefonate, Termine, Kommentare und automatisch protokollierte Angebotsmails. Zeitangaben: Europe/Vienna.</div></div><div class="uk-flex uk-flex-wrap uk-flex-middle" style="gap:6px">'.$customerPresentationAction.'<a class="uk-button uk-button-default uk-button-small" href="/system/leads?customer_id='.(int)$id.'"><span uk-icon="history"></span> Alle öffnen</a><a class="uk-button w-primary uk-button-small" href="/system/leads/create?customer_id='.(int)$id.'"><span uk-icon="plus"></span> Lead erfassen</a></div></div>';
if ($customerLeads) {
    echo '<div class="w-customer-lead-filter uk-margin-top" aria-label="Leads und Aktivitäten filtern"><div><label for="customerLeadLiveSearch">Schnellfilter</label><input class="uk-input" id="customerLeadLiveSearch" type="search" autocomplete="off" placeholder="Geladene Aktivitäten filtern …"></div><div><label for="customerLeadTypeFilter">Art</label><select class="uk-select" id="customerLeadTypeFilter"><option value="">Alle Arten</option>';
    foreach ($customerLeadTypeOptions as $typeCode => $typeLabel) {
        echo '<option value="'.e($typeCode).'">'.e($typeLabel).'</option>';
    }
    echo '</select></div><div><label for="customerLeadStatusFilter">Status</label><select class="uk-select" id="customerLeadStatusFilter"><option value="">Alle Status</option>';
    foreach ($customerLeadStatusOptions as $statusCode => $statusLabel) {
        echo '<option value="'.e($statusCode).'">'.e($statusLabel).'</option>';
    }
    echo '</select></div><div><label for="customerLeadOwnerFilter">Verantwortlich</label><select class="uk-select" id="customerLeadOwnerFilter"><option value="">Alle Verantwortlichen</option>'.($customerLeadHasUnassignedOwner ? '<option value="0">Nicht zugewiesen</option>' : '');
    foreach ($customerLeadOwnerOptions as $ownerId => $ownerLabel) {
        echo '<option value="'.(int)$ownerId.'">'.e($ownerLabel).'</option>';
    }
    echo '</select></div><div><label>&nbsp;</label><button class="uk-button uk-button-default" type="button" id="customerLeadFilterReset"><span uk-icon="close"></span> Zurücksetzen</button></div></div><div class="w-customer-lead-filter-meta"><span class="w-customer-lead-filter-count" id="customerLeadFilterCount">'.count($customerLeads).' von '.$customerLeadCount.' Einträgen geladen</span><span class="w-small w-muted">Filtert nur die geladene Vorschau. Vollständige Suche über die Lead-Liste.</span></div>';
    echo '<div class="uk-overflow-auto uk-margin-top"><table class="uk-table uk-table-small uk-table-divider uk-table-middle" id="customerLeadActivityTable"><thead><tr><th>Datum</th><th>Art</th><th>Betreff</th><th>Angebot</th><th>Verantwortlich</th><th>Status</th></tr></thead><tbody>';
    foreach($customerLeads as $leadRow){
        $leadDate = \App\Services\LeadDateService::activity($leadRow);
        $leadDateTs = $leadDate ? $leadDate->getTimestamp() : time();
        $typeCode = (string)($leadRow['lead_type_code'] ?? '');
        $statusCode = (string)($leadRow['status_code'] ?? '');
        $ownerId = max(0, (int)($leadRow['responsible_user_id'] ?? 0));
        $typeLabel = \App\Services\LeadCatalogService::typeLabel($typeCode);
        $statusLabel = \App\Services\LeadCatalogService::label($leadStatusLabels, $statusCode);
        $offerNumber = (string)($leadRow['offer_number'] ?: '—');
        $userName = (string)($leadRow['user_name'] ?: '—');
        $subject = (string)($leadRow['subject'] ?? '');
        $searchText = trim($subject.' '.$offerNumber.' '.$userName.' '.$typeLabel.' '.$statusLabel.' '.$typeCode.' '.$statusCode.' '.date('d.m.Y H:i',$leadDateTs));
        echo '<tr class="w-customer-lead-row" data-type="'.e($typeCode).'" data-status="'.e($statusCode).'" data-owner="'.$ownerId.'" data-search="'.e(mb_strtolower($searchText,'UTF-8')).'"><td>'.e(date('d.m.Y',$leadDateTs)).'<div class="w-small w-muted">'.e(date('H:i',$leadDateTs)).'</div></td><td>'.e($typeLabel).'</td><td><a href="/system/leads/show?id='.(int)$leadRow['id'].'"><strong>'.e($subject).'</strong></a></td><td>'.e($offerNumber).'</td><td>'.e($userName).'</td><td><span class="uk-label '.(in_array($statusCode,['completed'],true)?'w-badge-active':'w-badge-inactive').'">'.e($statusLabel).'</span></td></tr>';
    }
    echo '</tbody></table></div><div class="w-empty uk-margin-small-top" id="customerLeadNoMatches" hidden>Keine passenden Leads oder Aktivitäten gefunden.</div>';
    echo '<script id="w-customer-lead-filter-js-v1232">
(function(){
  var root=document.getElementById("customer-leads-activities");
  if(!root){return;}
  var q=document.getElementById("customerLeadLiveSearch");
  var type=document.getElementById("customerLeadTypeFilter");
  var status=document.getElementById("customerLeadStatusFilter");
  var owner=document.getElementById("customerLeadOwnerFilter");
  var reset=document.getElementById("customerLeadFilterReset");
  var count=document.getElementById("customerLeadFilterCount");
  var empty=document.getElementById("customerLeadNoMatches");
  var rows=[].slice.call(root.querySelectorAll(".w-customer-lead-row"));
  var total=parseInt(root.getAttribute("data-total")||String(rows.length),10)||rows.length;
  function norm(v){return String(v||"").toLowerCase().trim();}
  function apply(){
var term=norm(q&&q.value); var typeVal=type?type.value:""; var statusVal=status?status.value:""; var ownerVal=owner?owner.value:""; var visible=0;
rows.forEach(function(row){
  var ok=true;
  if(term && String(row.getAttribute("data-search")||"").indexOf(term)===-1){ok=false;}
  if(typeVal && row.getAttribute("data-type")!==typeVal){ok=false;}
  if(statusVal && row.getAttribute("data-status")!==statusVal){ok=false;}
  if(ownerVal !== "" && row.getAttribute("data-owner")!==ownerVal){ok=false;}
  row.hidden=!ok;
  if(ok){visible++;}
});
if(count){count.textContent=visible+" von "+rows.length+" geladen ("+total+" gesamt)";}
if(empty){empty.hidden=visible!==0;}
  }
  [q,type,status,owner].forEach(function(el){if(el){el.addEventListener("input",apply);el.addEventListener("change",apply);}});
  if(reset){reset.addEventListener("click",function(){if(q){q.value="";}if(type){type.value="";}if(status){status.value="";}if(owner){owner.value="";}apply();if(q){q.focus();}});}
  apply();
})();
</script>';
} else {
    echo '<div class="w-empty uk-margin-top">Noch keine Leads vorhanden.</div>';
}
echo '</div>';
}
echo '<div class="w-tab-panel uk-margin-top" data-customer-tab-panel="leads" role="tabpanel" aria-labelledby="customer-tab-button-leads" hidden>'.Ui::button('Transportpreisliste',$customerTransportPricesUrl,'secondary','list').'</div>';
echo '<script id="w-customer-offer-filter-js-v1337">
(function(){
  var root=document.getElementById("customer-tab-panel-offers");
  if(!root){return;}
  var q=document.getElementById("customerOfferLiveSearch");
  var status=document.getElementById("customerOfferStatusFilter");
  var company=document.getElementById("customerOfferCompanyFilter");
  var reset=document.getElementById("customerOfferFilterReset");
  var count=document.getElementById("customerOfferFilterCount");
  var empty=document.getElementById("customerOfferNoMatches");
  var rows=[].slice.call(root.querySelectorAll(".w-customer-offer-row"));
  var total=parseInt(root.getAttribute("data-offer-total")||String(rows.length),10)||rows.length;
  function norm(v){return String(v||"").toLowerCase().trim();}
  function apply(){
var term=norm(q&&q.value),statusValue=status?status.value:"",companyValue=company?company.value:"",visible=0;
rows.forEach(function(row){
  var ok=true;
  if(term && String(row.getAttribute("data-search")||"").indexOf(term)===-1){ok=false;}
  if(statusValue && row.getAttribute("data-status")!==statusValue){ok=false;}
  if(companyValue && row.getAttribute("data-company")!==companyValue){ok=false;}
  row.hidden=!ok;
  if(ok){visible++;}
});
if(count){count.textContent=visible+" von "+rows.length+" geladen ("+total+" gesamt)";}
if(empty){empty.hidden=visible!==0;}
  }
  [q,status,company].forEach(function(el){if(el){el.addEventListener("input",apply);el.addEventListener("change",apply);}});
  if(reset){reset.addEventListener("click",function(){if(q){q.value="";}if(status){status.value="";}if(company){company.value="";}apply();if(q){q.focus();}});}
  apply();
})();
</script>';
echo '<script id="w-customer-tabs-js-v1337">
(function(){
  function init(){
var root=document.getElementById("customerTabs");
if(!root){return;}
var buttons=[].slice.call(root.querySelectorAll("[data-customer-tab]"));
var panels=[].slice.call(document.querySelectorAll("[data-customer-tab-panel]"));
if(!buttons.length||!panels.length){return;}
var aliases={
  "vat-check-log":"financial",
  "customer-tab-panel-financial":"financial",
  "customer-routes":"addresses",
  "customer-leads-activities":"leads",
  "customer-tab-panel-offers":"offers",
  "customer-tab-panel-documents":"documents",
  "customer-tab-panel-revenue":"revenue",
  "customer-tab-panel-contacts":"contacts",
  "customer-tab-panel-addresses":"addresses",
  "w-customer-company-relationships":"relationships",
  "customer-offer-contact-defaults":"overview"
};
function keyFromHash(){
  var hash=decodeURIComponent(String(window.location.hash||"").replace(/^#/,""));
  if(!hash){return "overview";}
  if(hash==="customer-tab-routes"){return "addresses";}
  if(hash.indexOf("customer-tab-")===0){return hash.substring(13);}
  if(hash.indexOf("customer-contact-")===0){return "contacts";}
  return aliases[hash]||"overview";
}
function validKey(key){return buttons.some(function(btn){return btn.getAttribute("data-customer-tab")===key;});}
function activate(key,updateHash,focusButton){
  if(!validKey(key)){key="overview";}
  buttons.forEach(function(btn){
    var active=btn.getAttribute("data-customer-tab")===key;
    btn.setAttribute("aria-selected",active?"true":"false");
    btn.setAttribute("tabindex",active?"0":"-1");
    if(active&&focusButton){btn.focus();}
  });
  panels.forEach(function(panel){
    var active=panel.getAttribute("data-customer-tab-panel")===key;
    panel.hidden=!active;
    panel.classList.toggle("is-active",active);
  });
  if(updateHash){history.replaceState(null,"","#customer-tab-"+key);}
  try{sessionStorage.setItem("wCustomerActiveTab",key);}catch(e){}
}
buttons.forEach(function(btn,index){
  btn.addEventListener("click",function(){activate(btn.getAttribute("data-customer-tab")||"overview",true,false);});
  btn.addEventListener("keydown",function(event){
    if(!["ArrowLeft","ArrowRight","Home","End"].includes(event.key)){return;}
    event.preventDefault();
    var next=index;
    if(event.key==="ArrowRight"){next=(index+1)%buttons.length;}
    if(event.key==="ArrowLeft"){next=(index-1+buttons.length)%buttons.length;}
    if(event.key==="Home"){next=0;}
    if(event.key==="End"){next=buttons.length-1;}
    activate(buttons[next].getAttribute("data-customer-tab")||"overview",true,true);
  });
});
var initial=keyFromHash();
if(initial==="overview"&&!window.location.hash){try{var stored=sessionStorage.getItem("wCustomerActiveTab");if(stored==="routes"){stored="addresses";}if(stored&&validKey(stored)){initial=stored;}}catch(e){}}
activate(initial,false,false);
function focusContactFromHash(){
  var hash=decodeURIComponent(String(window.location.hash||"").replace(/^#/,""));
  if(hash.indexOf("customer-contact-")!==0){return;}
  var target=document.getElementById(hash);
  if(!target){return;}
  target.classList.add("is-targeted");
  window.setTimeout(function(){
    target.scrollIntoView({behavior:"smooth",block:"center"});
  },80);
  window.setTimeout(function(){target.classList.remove("is-targeted");},4200);
}
focusContactFromHash();
window.addEventListener("hashchange",function(){activate(keyFromHash(),false,false);focusContactFromHash();});
  }
  if(document.readyState==="loading"){document.addEventListener("DOMContentLoaded",init);}else{init();}
})();
</script>';
page_end();
