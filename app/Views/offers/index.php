<?php
$offerRowViews=new \App\Views\ViewRenderer();

$tenantId = $tenantId ?? 0;
$canViewOfferSalesPotential = $canViewOfferSalesPotential ?? false;
$tenantSuffix = $tenantId ? '&tenant='.(int)$tenantId : '';
\page_start($title, $subtitle);
echo $offerRowViews->render('offers/detail-pane');
if ($tenantId) {
    // Pilot hint removed for released tenants (user decision 2026-11-03); the tenant badge stays.
    echo \App\Admin\Ui::badge($tenant['name'], 'neutral', 'world');
    // Nutzerentscheidung W12 (26.11.2026): Papierkorb wie im bisherigen Weg unter „Verwalten“ (siehe unten).
}
$mobileListStyleVersion = substr((string)hash_file('sha256', dirname(__DIR__, 3).'/public/assets/admin/mobile-entity-lists.css'), 0, 16);
echo '<link rel="stylesheet" href="/assets/admin/mobile-entity-lists.css?v='.e($mobileListStyleVersion).'">';
echo '<link rel="stylesheet" href="/assets/admin/list-search.css?v='.substr(hash_file('sha256', dirname(__DIR__, 3).'/public/assets/admin/list-search.css'), 0, 16).'">';
\alert_saved();
if (isset($_GET['sales_defaults_assigned'])) {
    echo '<div class="uk-alert-success" uk-alert><strong>Kundenbetreuer übernommen.</strong><br>'.(int)$_GET['sales_defaults_assigned'].' von '.(int)($_GET['sales_defaults_missing'] ?? 0).' Angeboten ohne aktiven Kundenbetreuer wurden aus den Unternehmensstammdaten ergänzt.';
    if ((int)($_GET['sales_defaults_without_default'] ?? 0) > 0) { echo ' Für '.(int)$_GET['sales_defaults_without_default'].' Angebote ist kein gültiger Standard-Kundenbetreuer hinterlegt.'; }
    echo '</div>';
}
$returnTo = \App\Services\AdminFilterMemoryService::returnUrl($_SESSION, $_SERVER['REQUEST_URI'] ?? '/system/offers', ['/system/offers'], '/system/offers');
$returnParam = rawurlencode($returnTo);
if ($scope === 'mine' && $offerListScope) { echo '<div class="uk-alert-primary" uk-alert><strong>Filter „Meine Angebote“ aktiv:</strong> '.e((string)($offerListScope['description'] ?? 'eigene Angebote')).'. <a href="/system/offers?scope=all'.$tenantSuffix.'">Alle Angebote anzeigen</a></div>'; }
if ($approvalScopeActive) {
    if (!$approvalSchemaReady) {
        echo '<div class="uk-alert-warning" uk-alert><strong>Freigabespalten fehlen.</strong><br>Die Freigabeliste kann erst nach angewendeter Freigabe-Migration vollständig genutzt werden.</div>';
    } elseif (!$approvalContactIds) {
        echo $tenantId
            ? '<div class="uk-alert-warning" uk-alert><strong>Kein interner Ansprechpartner verknüpft.</strong><br>Der angemeldete Benutzer ist keinem aktiven internen Ansprechpartner dieses Mandanten zugeordnet. Verknüpfung bitte in der Benutzerverwaltung setzen oder E-Mail-Adresse angleichen.</div>'
            : '<div class="uk-alert-warning" uk-alert><strong>Kein Wenzel-Ansprechpartner verknüpft.</strong><br>Der angemeldete Benutzer ist keinem aktiven Wenzel-Ansprechpartner zugeordnet. Verknüpfung bitte in der Benutzerverwaltung setzen oder E-Mail-Adresse angleichen.</div>';
    } else {
        echo '<div class="uk-alert-primary" uk-alert><strong>Filter „Meine Freigaben“ aktiv:</strong> Freigaben für '.e(implode(', ', $approvalContactLabels) ?: ('Kontakt #'.implode(', #', $approvalContactIds))).'. <a href="/system/offers?scope=all'.$tenantSuffix.'">Alle Angebote anzeigen</a></div>';
    }
}
$scopeButtons = '';
$analysisButton = '';
// Paket C-II-d d2 (decision D7): both report buttons also in the tenant list (tenant scope via TenantOfferReportScope).
if (\App\Auth\Auth::can('offers.analytics')) {
    $analysisButton = '<a class="uk-button uk-button-default w-offer-list-analysis" href="/system/offers/analysis"><span uk-icon="table"></span> Auswertung</a>';
    $scopeButtons .= '<a class="uk-button uk-button-default" href="/system/offers/statistik"><span uk-icon="ratio"></span> Angebote nach Typ</a>';
}
if ($scope !== '') { $scopeButtons .= '<a class="uk-button uk-button-default" href="/system/offers?scope=all'.$tenantSuffix.'"><span uk-icon="list"></span> Alle Angebote</a>'; }
if ($scope !== 'mine') { $scopeButtons .= '<a class="uk-button uk-button-default" href="/system/offers?scope=mine'.$tenantSuffix.'"><span uk-icon="user"></span> Meine Angebote</a>'; }
if ($scope !== 'approvals') { $scopeButtons .= '<a class="uk-button uk-button-default" href="/system/offers?scope=approvals'.$tenantSuffix.'"><span uk-icon="check"></span> Meine Freigaben</a>'; }
$scopeHidden = in_array($scope, ['mine', 'approvals'], true) ? '<input type="hidden" name="scope" value="'.e($scope).'">' : '';
$scopeHidden .= $tenantId ? '<input type="hidden" name="tenant" value="'.(int)$tenantId.'">' : '';
$resetUrl = '/system/offers?'.http_build_query(array_filter(['tenant' => $tenantId ?: null, 'scope' => in_array($scope, ['mine', 'approvals'], true) ? $scope : null, '_filter_reset' => 1], static fn(mixed $value): bool => $value !== null));
$personFilters = $personFilters ?? \App\Services\OfferListPersonFilterService::input([]);
$personFilterCount = count(array_filter($personFilters, static fn(string $value): bool => $value !== ''));
$offerFiltersOpen = $personFilterCount > 0 || $status !== '' || $offerCompanyId > 0;
echo '<div class="w-list-search"><div class="w-actionbar w-offers-actionbar"><div class="w-list-search__primary wc-filter-surface__form--extended"><div><label for="offersLiveSearch">Livesuche</label><input class="uk-input" id="offersLiveSearch" form="offersFilterForm" name="q" placeholder="Angebot, Kunde, Projekt, Person …" value="'.e($q).'" autocomplete="off"></div><div class="w-actions"><button class="uk-button uk-button-default" type="submit" form="offersFilterForm">Filtern</button><a class="uk-button uk-button-default" href="'.e($resetUrl).'" data-filter-reset="true"><span uk-icon="refresh"></span> Zurücksetzen</a>';
if ($tenantId) {
    if (!empty($canCreateTenantOffer)) { echo \App\Admin\Ui::button('Angebot anlegen','/system/offers/create?tenant='.(int)$tenantId,'primary','plus'); }
} else {
    echo '<a class="uk-button w-primary" href="/system/offers/create?return_to='.$returnParam.'"><span uk-icon="plus"></span> Angebot anlegen</a>';
}
echo '</div></div></div><details class="wc-accordion" id="offersSearchFilters"'.($offerFiltersOpen ? ' open' : '').'><summary class="wc-accordion__summary"><span class="wc-accordion__icon" uk-icon="settings" aria-hidden="true"></span><span class="wc-accordion__title">Suche &amp; Filter</span><span class="wc-accordion__chevron" uk-icon="chevron-down" aria-hidden="true"></span></summary><div class="wc-accordion__body"><div class="w-actionbar w-offers-actionbar"><form class="wc-filter-surface__form--extended w-list-search__filters" method="get" id="offersFilterForm">'.$scopeHidden.'<input type="hidden" name="page" value="1"><input type="hidden" name="per_page" value="'.(int)$pagination['per_page'].'"><div><label for="offersStatusFilter">Status</label><select class="uk-select" name="status" id="offersStatusFilter"><option value="">Alle Stati</option>';
foreach ($statusOptions as $key => $label) { echo '<option value="'.e((string)$key).'"'.selected($status, (string)$key).'>'.e((string)$label).'</option>'; }
echo '</select></div><div><label for="offersCompanyFilter">Anbietendes Unternehmen</label><select class="uk-select" name="offer_company_id" id="offersCompanyFilter" data-company-picker-hint=""><option value="0">Alle Unternehmen</option>';
foreach($offerCompanies as $company) echo '<option value="'.(int)$company['id'].'"'.selected($offerCompanyId,(int)$company['id']).'>'.e((string)$company['name']).'</option>';
echo '</select></div>';
foreach (['processor', 'sales', 'dispatcher'] as $role) {
    $label = \App\Services\OfferListPersonFilterService::ROLES[$role];
    $choices = $personFilterOptions[$role] ?? [];
    if ($personFilters[$role] !== '' && !isset($choices[$personFilters[$role]])) { $choices[$personFilters[$role]] = 'Auswahl nicht mehr verfügbar'; }
    echo '<div><label for="offersPerson-'.e($role).'">'.e($label).'</label><select class="uk-select" id="offersPerson-'.e($role).'" name="'.e($role).'_id" onchange="this.form.requestSubmit()"><option value="">Alle</option>';
    foreach ($choices as $value => $name) { echo '<option value="'.e($value).'"'.selected($personFilters[$role], $value).'>'.e($name).'</option>'; }
    echo '</select></div>';
}
echo '</form>';
// Paket C-II-d, D8: per tenant with the tenant action right (decided by OfferListPageService).
$salesDefaultAction = ((!$tenantId || !empty($canApplyTenantSalesDefaults)) && \App\Services\SalesAssignmentPolicy::canManage()) ? '<form method="post" action="/system/offers/assign-default-sales" style="display:inline" onsubmit="return confirm(&quot;Bei allen Angeboten ohne aktiven Kundenbetreuer den Standard-Kundenbetreuer aus den Unternehmensstammdaten übernehmen? Bestehende aktive Zuordnungen bleiben unverändert.&quot;);">'.csrf_field().'<button class="uk-button uk-button-default" type="submit"><span uk-icon="users"></span> Kundenbetreuer übernehmen</button></form>' : '';
if (!$tenantId && \App\Services\SalesAssignmentPolicy::canManage()) { $salesDefaultAction .= ' <a class="uk-button uk-button-default" href="/system/sales-assignment-requests">Kundenbetreuer-Änderungsanforderungen</a>'; }
echo '<div class="w-offer-list-footer"><nav class="w-actions w-offer-list-views" aria-label="Angebotsansichten">'.$scopeButtons.'</nav></div>';
if (!$tenantId) { echo '<div class="w-offer-list-secondary-actions">'.$analysisButton.'<details class="w-offer-list-admin-actions"><summary class="uk-button uk-button-default"><span uk-icon="settings"></span> Verwalten <span uk-icon="chevron-down"></span></summary><div class="w-actions">'.(\App\Auth\TrashPermission::can(\App\Auth\TrashPermission::OFFERS) ? '<a class="uk-button uk-button-default" href="/system/offers/trash"><span uk-icon="trash"></span> Papierkorb</a>' : '').'<a class="uk-button uk-button-default" href="/system/settings/offer-numbering">Einstellungen</a>'.$salesDefaultAction.'</div></details></div>'; }
else {
    // Nutzerentscheidung W12 (26.11.2026): „Verwalten“ wie im bisherigen Weg, für alle Mandanten, jeweils nur mit Recht bzw.
    // offenem Ziel: Papierkorb, Einstellungen (mandantenfähige Nummernkreisseite) und Kundenbetreuer-Änderungsanforderungen.
    $tenantAdminActions = (!empty($canViewTenantTrash) ? '<a class="uk-button uk-button-default" href="/system/offers/trash?tenant='.(int)$tenantId.'"><span uk-icon="trash"></span> Papierkorb</a>' : '')
        .(\App\Auth\Auth::can('offers.templates') && \App\Http\TenantAreaBoundary::opens('/system/offers/settings') ? '<a class="uk-button uk-button-default" href="/system/offers/settings?tenant='.(int)$tenantId.'">Einstellungen</a>' : '')
        .$salesDefaultAction
        .(\App\Services\SalesAssignmentPolicy::canManage() && \App\Http\TenantAreaBoundary::opens('/system/sales-assignment-requests') ? ' <a class="uk-button uk-button-default" href="/system/sales-assignment-requests">Kundenbetreuer-Änderungsanforderungen</a>' : '');
    if ($analysisButton !== '' || $tenantAdminActions !== '') { echo '<div class="w-offer-list-secondary-actions">'.$analysisButton.($tenantAdminActions !== '' ? '<details class="w-offer-list-admin-actions"><summary class="uk-button uk-button-default"><span uk-icon="settings"></span> Verwalten <span uk-icon="chevron-down"></span></summary><div class="w-actions">'.$tenantAdminActions.'</div></details>' : '').'</div>'; }
}
echo '</div></div></details></div><div class="w-muted w-small w-mobile-list-feedback" id="offersLiveSearchInfo">'.($q !== '' ? ((int)$total.' Treffer im Gesamtbestand') : '').'</div>';
echo \App\Views\PaginationRenderer::render($_GET, (string)($_SERVER['REQUEST_URI'] ?? ''), $pagination);
echo $offerRowViews->render('offers/list-table', ['offers'=>$offers, 'canViewOfferSalesPotential'=>$canViewOfferSalesPotential, 'tenantId'=>$tenantId, 'statusOptions'=>$statusOptions, 'approvalScopeActive'=>$approvalScopeActive, 'returnParam'=>$returnParam]);
echo \App\Views\PaginationRenderer::render($_GET, (string)($_SERVER['REQUEST_URI'] ?? ''), $pagination);
echo \App\Views\PaginationRenderer::liveSearchScript('offersLiveSearch');
\page_end();
