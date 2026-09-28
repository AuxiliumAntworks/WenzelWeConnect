<?php
$offerRowViews=new \App\Views\ViewRenderer();

$tenantId = $tenantId ?? 0;
$canViewOfferSalesPotential = $canViewOfferSalesPotential ?? false;
$tenantSuffix = $tenantId ? '&tenant='.(int)$tenantId : '';
\page_start($title, $subtitle);
echo $offerRowViews->render('offers/detail-pane');
if ($tenantId) {
    echo \App\Admin\Ui::alert('Übersicht, Suche und Grunddaten berücksichtigen den Mandanten und Ihre Angebotsrechte. Weitere Angebotsaktionen werden schrittweise angeschlossen.', 'info', 'Lokaler Mandantenmodus');
    echo \App\Admin\Ui::badge($tenant['name'], 'neutral', 'world');
    if(!empty($canViewTenantTrash))echo \App\Admin\Ui::button('Papierkorb','/system/offers/trash?tenant='.(int)$tenantId,'secondary','trash');
}
$mobileListStyleVersion = substr((string)hash_file('sha256', dirname(__DIR__, 3).'/public/assets/admin/mobile-entity-lists.css'), 0, 16);
echo '<link rel="stylesheet" href="/assets/admin/mobile-entity-lists.css?v='.e($mobileListStyleVersion).'">';
\alert_saved();
if (!$tenantId && isset($_GET['sales_defaults_assigned'])) {
    echo '<div class="uk-alert-success" uk-alert><strong>Außendienst übernommen.</strong><br>'.(int)$_GET['sales_defaults_assigned'].' von '.(int)($_GET['sales_defaults_missing'] ?? 0).' Angeboten ohne aktiven Außendienst wurden aus den Unternehmensstammdaten ergänzt.';
    if ((int)($_GET['sales_defaults_without_default'] ?? 0) > 0) { echo ' Für '.(int)$_GET['sales_defaults_without_default'].' Angebote ist kein gültiger Standard-Außendienst hinterlegt.'; }
    echo '</div>';
}
$returnTo = \App\Services\AdminFilterMemoryService::returnUrl($_SESSION, $_SERVER['REQUEST_URI'] ?? '/system/offers', ['/system/offers'], '/system/offers');
$returnParam = rawurlencode($returnTo);
if ($scope === 'mine' && $offerListScope) { echo '<div class="uk-alert-primary" uk-alert><strong>Filter „Meine Angebote“ aktiv:</strong> '.e((string)($offerListScope['description'] ?? 'eigene Angebote')).'. <a href="/system/offers?scope=all'.$tenantSuffix.'">Alle Angebote anzeigen</a></div>'; }
if ($approvalScopeActive) {
    if (!$approvalSchemaReady) {
        echo '<div class="uk-alert-warning" uk-alert><strong>Freigabespalten fehlen.</strong><br>Die Freigabeliste kann erst nach angewendeter Freigabe-Migration vollständig genutzt werden.</div>';
    } elseif (!$approvalContactIds) {
        echo '<div class="uk-alert-warning" uk-alert><strong>Kein Wenzel-Ansprechpartner verknüpft.</strong><br>Der angemeldete Benutzer ist keinem aktiven Wenzel-Ansprechpartner zugeordnet. Verknüpfung bitte in der Benutzerverwaltung setzen oder E-Mail-Adresse angleichen.</div>';
    } else {
        echo '<div class="uk-alert-primary" uk-alert><strong>Filter „Meine Freigaben“ aktiv:</strong> Freigaben für '.e(implode(', ', $approvalContactLabels) ?: ('Kontakt #'.implode(', #', $approvalContactIds))).'. <a href="/system/offers?scope=all'.$tenantSuffix.'">Alle Angebote anzeigen</a></div>';
    }
}
$scopeButtons = '';
$analysisButton = '';
if (!$tenantId && \App\Auth\Auth::can('offers.analytics')) {
    $analysisButton = '<a class="uk-button uk-button-default w-offer-list-analysis" href="/system/offers/analysis"><span uk-icon="table"></span> Auswertung</a>';
    $scopeButtons .= '<a class="uk-button uk-button-default" href="/system/offers/statistik"><span uk-icon="ratio"></span> Angebote nach Typ</a>';
}
if ($scope !== '') { $scopeButtons .= '<a class="uk-button uk-button-default" href="/system/offers?scope=all'.$tenantSuffix.'"><span uk-icon="list"></span> Alle Angebote</a>'; }
if ($scope !== 'mine') { $scopeButtons .= '<a class="uk-button uk-button-default" href="/system/offers?scope=mine'.$tenantSuffix.'"><span uk-icon="user"></span> Meine Angebote</a>'; }
if (!$tenantId && $scope !== 'approvals') { $scopeButtons .= '<a class="uk-button uk-button-default" href="/system/offers?scope=approvals"><span uk-icon="check"></span> Meine Freigaben</a>'; }
$scopeHidden = in_array($scope, ['mine', 'approvals'], true) ? '<input type="hidden" name="scope" value="'.e($scope).'">' : '';
$scopeHidden .= $tenantId ? '<input type="hidden" name="tenant" value="'.(int)$tenantId.'">' : '';
$resetUrl = '/system/offers?'.http_build_query(array_filter(['tenant' => $tenantId ?: null, 'scope' => in_array($scope, ['mine', 'approvals'], true) ? $scope : null, '_filter_reset' => 1], static fn(mixed $value): bool => $value !== null));
$personFilters = $personFilters ?? \App\Services\OfferListPersonFilterService::input([]);
$personFilterCount = count(array_filter($personFilters, static fn(string $value): bool => $value !== ''));
$activeOfferFilterCount = $personFilterCount + ($q !== '' ? 1 : 0) + ($status !== '' ? 1 : 0) + ($offerCompanyId > 0 ? 1 : 0);
$offerFiltersOpen = $activeOfferFilterCount > 0;
echo '<div class="w-actionbar w-offers-actionbar w-mobile-list-toolbar"><input class="w-mobile-list-filter-control" id="offersMobileFilterToggle" type="checkbox" aria-controls="offersFilterForm"'.($offerFiltersOpen?' checked':'').'><label class="w-mobile-list-filter-toggle" for="offersMobileFilterToggle"><span class="w-mobile-list-filter-toggle__label"><span uk-icon="settings"></span> Suche &amp; Filter'.($activeOfferFilterCount?'<span class="w-mobile-list-filter-toggle__count">'.$activeOfferFilterCount.'</span>':'').'</span><span class="w-mobile-list-filter-toggle__chevron" uk-icon="chevron-down"></span></label><form class="w-filter-grid w-mobile-list-filters" method="get" id="offersFilterForm">'.$scopeHidden.'<input type="hidden" name="page" value="1"><input type="hidden" name="per_page" value="'.(int)$pagination['per_page'].'"><div class="w-offer-main-filters"><div><label for="offersLiveSearch">Livesuche</label><input class="uk-input" id="offersLiveSearch" name="q" placeholder="Angebot, Kunde, Projekt, Person …" value="'.e($q).'" autocomplete="off"></div><div><label for="offersStatusFilter">Status</label><select class="uk-select" name="status" id="offersStatusFilter"><option value="">Alle Stati</option>';
foreach ($statusOptions as $key => $label) { echo '<option value="'.e((string)$key).'"'.selected($status, (string)$key).'>'.e((string)$label).'</option>'; }
echo '</select></div><div><label for="offersCompanyFilter">Anbietendes Unternehmen</label><select class="uk-select" name="offer_company_id" id="offersCompanyFilter" data-company-picker-hint=""><option value="0">Alle Unternehmen</option>';
foreach($offerCompanies as $company) echo '<option value="'.(int)$company['id'].'"'.selected($offerCompanyId,(int)$company['id']).'>'.e((string)$company['name']).'</option>';
echo '</select></div></div>';
echo '<div class="w-offer-person-filters">';
foreach (['processor', 'sales', 'dispatcher'] as $role) {
    $label = \App\Services\OfferListPersonFilterService::ROLES[$role];
    $choices = $personFilterOptions[$role] ?? [];
    if ($personFilters[$role] !== '' && !isset($choices[$personFilters[$role]])) { $choices[$personFilters[$role]] = 'Auswahl nicht mehr verfügbar'; }
    echo '<div><label for="offersPerson-'.e($role).'">'.e($label).'</label><select class="uk-select" id="offersPerson-'.e($role).'" name="'.e($role).'_id" onchange="this.form.requestSubmit()"><option value="">Alle</option>';
    foreach ($choices as $value => $name) { echo '<option value="'.e($value).'"'.selected($personFilters[$role], $value).'>'.e($name).'</option>'; }
    echo '</select></div>';
}
echo '</div>';
$salesDefaultAction = (!$tenantId && \App\Services\SalesAssignmentPolicy::canManage()) ? '<form method="post" action="/system/offers/assign-default-sales" style="display:inline" onsubmit="return confirm(&quot;Bei allen Angeboten ohne aktiven Außendienst den Standard-Außendienst aus den Unternehmensstammdaten übernehmen? Bestehende aktive Zuordnungen bleiben unverändert.&quot;);">'.csrf_field().'<button class="uk-button uk-button-default" type="submit"><span uk-icon="users"></span> Außendienst übernehmen</button></form>' : '';
if (!$tenantId && \App\Services\SalesAssignmentPolicy::canManage()) { $salesDefaultAction .= ' <a class="uk-button uk-button-default" href="/system/sales-assignment-requests">Außendienst-Änderungsanforderungen</a>'; }
echo '<div class="w-offer-filter-actions"><button class="uk-button uk-button-default" type="submit">Filtern</button><a class="uk-button uk-button-default" href="'.e($resetUrl).'" data-filter-reset="true"><span uk-icon="refresh"></span> Zurücksetzen</a></div></form>';
if ($tenantId) {
    echo '<div class="w-offer-list-footer"><nav class="w-actions w-offer-list-views" aria-label="Angebotsansichten">'.$scopeButtons.'</nav>'.(!empty($canCreateTenantOffer)?\App\Admin\Ui::button('Angebot anlegen','/system/offers/create?tenant='.(int)$tenantId,'primary','plus'):'').'</div>';
} else {
echo '<div class="w-offer-list-footer"><nav class="w-actions w-offer-list-views" aria-label="Angebotsansichten">'.$scopeButtons.'</nav><div class="w-actions w-offer-list-primary-actions"><a class="uk-button w-primary" href="/system/offers/create?return_to='.$returnParam.'"><span uk-icon="plus"></span> Angebot anlegen</a></div></div>';
}
if (!$tenantId) { echo '<div class="w-offer-list-secondary-actions">'.$analysisButton.'<details class="w-offer-list-admin-actions"><summary class="uk-button uk-button-default"><span uk-icon="settings"></span> Verwalten <span uk-icon="chevron-down"></span></summary><div class="w-actions"><a class="uk-button uk-button-default" href="/system/offers/trash"><span uk-icon="trash"></span> Papierkorb</a><a class="uk-button uk-button-default" href="/system/settings/offer-numbering">Einstellungen</a>'.$salesDefaultAction.'</div></details></div>'; }
echo '</div><div class="w-muted w-small w-mobile-list-feedback" id="offersLiveSearchInfo">'.($q !== '' ? ((int)$total.' Treffer im Gesamtbestand') : '').'</div>';
echo \App\Views\PaginationRenderer::render($_GET, (string)($_SERVER['REQUEST_URI'] ?? ''), $pagination);
$ownerInitials = static function (string $name): string {
    $parts = preg_split('/\s+/u', trim($name)) ?: [];
    $parts = array_values(array_filter($parts, static fn(string $part): bool => $part !== ''));
    if (!$parts) { return '—'; }
    $first = mb_substr($parts[0], 0, 1, 'UTF-8');
    $last = count($parts) > 1 ? mb_substr($parts[count($parts) - 1], 0, 1, 'UTF-8') : '';
    return mb_strtoupper($first.$last, 'UTF-8');
};
$roleAvatars = static function (array $names, string $roleClass) use ($ownerInitials): string {
    $names = array_values(array_unique(array_filter(array_map(static fn(mixed $name): string => trim((string)$name), $names))));
    if (!$names) { return '<span class="wc-owner-avatar wc-owner-avatar--empty" title="Nicht zugeordnet">—</span>'; }
    $html = '<span class="wc-offer-role-avatars" aria-label="'.e(implode(', ', $names)).'">';
    foreach ($names as $name) {
        $html .= '<span class="wc-owner-avatar '.e($roleClass).'" title="'.e($name).'" uk-tooltip="title: '.e($name).'; pos: top">'.e($ownerInitials($name)).'</span>';
    }
    return $html.'</span>';
};
echo '<div class="uk-card uk-card-default w-card w-table-card w-entity-mobile-list-card"><table class="uk-table uk-table-divider uk-table-hover uk-table-middle w-entity-mobile-list w-offer-list-table"><thead><tr><th>Angebot</th><th class="wc-owner-cell">Inh.</th><th class="wc-owner-cell" title="Außendienst">AD</th><th class="wc-owner-cell" title="Disponent">D</th><th>Kunde / Projekt / Angebot</th><th>Datum<br><span class="w-small w-muted">Gültig bis</span></th>'.($canViewOfferSalesPotential ? '<th>Umsatzpotenzial</th>' : '').'<th class="uk-text-right">Status / Aktion</th></tr></thead><tbody>';
foreach ($offers as $offer) {
    $rowSearch = trim(implode(' ', array_filter([(string)($offer['offer_number'] ?? ''), (string)($offer['main_customer_number'] ?? ''), (string)($offer['customer_name'] ?? ''), (string)($offer['title'] ?? ''), (string)($offer['project_name'] ?? ''), (string)($offer['offer_date'] ?? ''), (string)($offer['valid_until'] ?? ''), (string)($offer['status'] ?? ''), (string)($statusOptions[(string)($offer['status'] ?? '')] ?? '')])));
    $approvalBadge = $approvalAction = '';
    if ($approvalScopeActive) {
        $meta = \App\Services\OfferApprovalService::statusMeta(\App\Services\OfferApprovalService::status($offer));
        $approvalBadge = '<div class="uk-margin-small-top"><span class="uk-label '.e((string)$meta['class']).'">Freigabe: '.e((string)$meta['label']).'</span></div>';
        $approvalAction = '<a class="uk-button uk-button-primary uk-button-small" title="Freigabe prüfen" aria-label="Freigabe prüfen" href="/system/offers/approval?id='.(int)$offer['id'].'"><span uk-icon="check"></span><span class="w-offer-list-desktop-label">Freigabe</span><span class="w-offer-list-mobile-label">Freigabe prüfen</span></a>';
    }
    $offerDate = !empty($offer['offer_date']) ? date('d.m.Y', strtotime((string)$offer['offer_date'])) : '—';
    $validUntil = !empty($offer['valid_until']) ? date('d.m.Y', strtotime((string)$offer['valid_until'])) : '—';
    $mobileOfferDate = !empty($offer['offer_date']) ? date('d.m.Y', strtotime((string)$offer['offer_date'])) : '—';
    $mobileValidUntil = !empty($offer['valid_until']) ? date('d.m.Y', strtotime((string)$offer['valid_until'])) : '—';
    $rowClass = match ($offer['status_key']) { 'accepted' => ' w-offer-list-row--accepted', 'rejected' => ' w-offer-list-row--rejected', default => '' };
    $ownerName = \App\Services\PersonNameService::admin(['name'=>$offer['owner_name'] ?? '']);
    $ownerLabel = $ownerName !== '' ? $ownerName : 'Datensatzinhaber nicht hinterlegt';
    $ownerAvatar = '<span class="wc-owner-avatar'.($ownerName === '' ? ' wc-owner-avatar--empty' : '').'" title="'.e($ownerLabel).'" uk-tooltip="title: '.e($ownerLabel).'; pos: top">'.e($ownerInitials($ownerName)).'</span>';
    $salesNames = (array)($offer['sales_contact_names'] ?? []);
    $dispatcherNames = (array)($offer['dispatcher_contact_names'] ?? []);
    $roleSearch = implode(' ', array_merge($salesNames, $dispatcherNames));
    $detailsAction = '<a class="uk-button uk-button-default uk-button-small w-icon-button w-offer-list-open-action" href="/system/offers/show?id='.(int)$offer['id'].$tenantSuffix.'" title="Angebot öffnen" aria-label="Angebot öffnen"><span uk-icon="eye"></span></a>';
    $pdfAction = '<a class="uk-button uk-button-default uk-button-small w-icon-button w-offer-list-secondary-action" href="/system/offers/pdf?id='.(int)$offer['id'].'" target="_blank" rel="noopener" title="PDF öffnen" aria-label="PDF öffnen"><span uk-icon="file-pdf"></span><span class="w-offer-list-mobile-label">PDF</span></a>';
    $editAction = '<a class="uk-button uk-button-default uk-button-small w-icon-button w-offer-list-secondary-action" href="/system/offers/edit?id='.(int)$offer['id'].'&return_to='.$returnParam.'" title="Angebot bearbeiten" aria-label="Angebot bearbeiten"><span uk-icon="pencil"></span><span class="w-offer-list-mobile-label">Bearbeiten</span></a>';
    if ($tenantId) { $pdfAction = $editAction = $approvalAction = ''; }
    $actions = '<div class="w-table-actions w-offer-list-actions'.($approvalAction !== '' ? ' has-approval-action' : '').'"><div class="w-offer-list-actions__row w-offer-list-actions__row--primary">'.$approvalAction.$detailsAction.$pdfAction.$editAction.'</div></div>';
    $mobilePdfAction = '<a class="w-mobile-offer-quick-action" href="/system/offers/pdf?id='.(int)$offer['id'].'" target="_blank" rel="noopener" title="PDF öffnen" aria-label="PDF öffnen"><span uk-icon="file-pdf"></span></a>';
    $mobileEditAction = '<a class="w-mobile-offer-quick-action" href="/system/offers/edit?id='.(int)$offer['id'].'&return_to='.$returnParam.'" title="Angebot bearbeiten" aria-label="Angebot bearbeiten"><span uk-icon="pencil"></span></a>';
    $mobileApprovalAction = $approvalAction !== '' ? '<a class="w-mobile-offer-approval-action" href="/system/offers/approval?id='.(int)$offer['id'].'"><span uk-icon="check"></span> Freigabe prüfen</a>' : '';
    if ($tenantId) { $mobilePdfAction = $mobileEditAction = $mobileApprovalAction = ''; }
    $offerSalesPotentialHtml = $canViewOfferSalesPotential ? $offerRowViews->render('offers/sales-potential-list', ['offer'=>$offer]) : '';
    $mobilePeople = [
        ['label'=>'Inhaber', 'short'=>'INH', 'names'=>$ownerName !== '' ? $ownerName : 'Nicht zugeordnet', 'avatars'=>$ownerAvatar],
        ['label'=>'Außendienst', 'short'=>'AD', 'names'=>$salesNames ? implode(', ', $salesNames) : 'Nicht zugeordnet', 'avatars'=>$roleAvatars($salesNames, 'wc-owner-avatar--sales')],
        ['label'=>'Disposition', 'short'=>'DISPO', 'names'=>$dispatcherNames ? implode(', ', $dispatcherNames) : 'Nicht zugeordnet', 'avatars'=>$roleAvatars($dispatcherNames, 'wc-owner-avatar--dispatcher')],
    ];
    $mobileCustomerNumber = trim((string)($offer['main_customer_number'] ?? ''));
    $mobileOfferNumber = '<span class="w-mobile-offer-number">'.e((string)$offer['offer_number']).'</span>'.($mobileCustomerNumber !== '' ? '<span class="w-mobile-offer-customer-number">Kd. '.e($mobileCustomerNumber).'</span>' : '');
    $mobileProjectName = trim((string)($offer['project_name'] ?? ''));
    $offerTitleHtml = \App\Views\TextDisplay::truncated((string)($offer['title'] ?? ''), 50, '');
    $offerDescriptionLine = implode(' | ', array_filter([e($mobileProjectName), $offerTitleHtml], static fn(string $value): bool => $value !== ''));
    $mobileOfferSummary = '<div class="w-mobile-offer-summary"><a class="w-mobile-offer-card-link" href="/system/offers/show?id='.(int)$offer['id'].$tenantSuffix.'" aria-label="Angebot '.e((string)$offer['offer_number']).' von '.e((string)($offer['customer_name'] ?? '')).' öffnen"></a><div class="w-mobile-list-summary__head"><span class="w-mobile-list-summary__eyebrow">'.$mobileOfferNumber.'</span><div class="w-mobile-offer-summary__status">'.$offer['status_html'].'</div></div><div class="w-mobile-offer-heading"><div class="w-mobile-offer-summary__main"><strong class="w-mobile-list-summary__title">'.e((string)($offer['customer_name'] ?? '')).'</strong><div class="w-mobile-list-summary__subtitle">'.$offerDescriptionLine.'</div></div><div class="w-mobile-offer-quick-actions">'.$mobilePdfAction.$mobileEditAction.'</div></div><div class="w-mobile-offer-context"><div class="w-mobile-offer-dates"><div class="w-mobile-offer-dates__point"><span>Vom</span><strong>'.e($mobileOfferDate).'</strong></div><span class="w-mobile-offer-dates__line" aria-hidden="true"></span><div class="w-mobile-offer-dates__point"><span>Bis</span><strong>'.e($mobileValidUntil).'</strong></div></div><div class="w-mobile-offer-team" aria-label="Zuständigkeiten"><span class="w-mobile-offer-team__heading">Team</span><div class="w-mobile-offer-team__roster">';
    foreach ($mobilePeople as $person) { $mobileOfferSummary .= '<span class="w-mobile-offer-team__person" title="'.e((string)$person['label'].': '.(string)$person['names']).'"><span class="w-mobile-offer-team__avatars">'.$person['avatars'].'</span><small>'.e((string)$person['short']).'</small></span>'; }
    $mobileOfferSummary .= '</div></div></div>'.$mobileApprovalAction.$approvalBadge.$offerSalesPotentialHtml.'</div>';
    echo '<tr id="offer-'.(int)$offer['id'].'" class="js-offer-row'.$rowClass.'" data-row-link="/system/offers/show?id='.(int)$offer['id'].$tenantSuffix.'" data-search="'.e(mb_strtolower($rowSearch.' '.$ownerName.' '.$roleSearch.' '.(string)($offer['offer_company_name']??''))).'"><td><div class="w-desktop-list-cell"><strong class="w-offer-number-nowrap">'.e($offer['offer_number']).'</strong><div class="w-small w-muted">'.e($offer['main_customer_number'] ?: '—').'</div></div>'.$mobileOfferSummary.'</td><td class="wc-owner-cell w-mobile-list-secondary-cell">'.$ownerAvatar.'</td><td class="wc-owner-cell w-mobile-list-secondary-cell">'.$roleAvatars($salesNames, 'wc-owner-avatar--sales').'</td><td class="wc-owner-cell w-mobile-list-secondary-cell">'.$roleAvatars($dispatcherNames, 'wc-owner-avatar--dispatcher').'</td><td class="w-mobile-list-secondary-cell w-offer-list-description"><div class="w-offer-list-customer">'.\App\Views\TextDisplay::truncated((string)($offer['customer_name'] ?? '')).'</div><div class="w-small w-muted w-offer-list-title">'.$offerDescriptionLine.'</div></td><td class="w-mobile-list-secondary-cell">'.e($offerDate).'<div class="w-small w-muted w-offer-list-valid-until">gültig bis '.e($validUntil).'</div></td>'.($canViewOfferSalesPotential ? '<td class="w-mobile-list-secondary-cell">'.$offerSalesPotentialHtml.'</td>' : '').'<td class="w-mobile-list-action-cell"><div class="w-offer-list-status-actions"><div class="w-offer-list-status">'.$offer['status_html'].$approvalBadge.'</div>'.$actions.'</div></td></tr>';
}
if (!$offers) { echo '<tr><td colspan="'.($canViewOfferSalesPotential ? 8 : 7).'"><div class="w-empty">Keine Angebote für die gewählten Filter gefunden.</div></td></tr>'; }
echo '</tbody></table></div>'.\App\Views\PaginationRenderer::render($_GET, (string)($_SERVER['REQUEST_URI'] ?? ''), $pagination);
echo \App\Views\PaginationRenderer::liveSearchScript('offersLiveSearch');
\page_end();
