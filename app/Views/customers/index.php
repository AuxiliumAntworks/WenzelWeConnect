<?php

$revenueOnly = false;
$addressFilters = $addressFilters ?? ['zip'=>'', 'city'=>'', 'country_code'=>'', 'region_id'=>''];
$salesContactId = $salesContactId ?? '';
$createdSince = $createdSince ?? '';
$addressCheck = $addressCheck ?? '';
$addressCheckOptions = $addressCheckOptions ?? [];
$salesOptions = $salesOptions ?? [];
$filterParams = $addressFilters + ['q'=>$q,'status'=>$status,'tag_ids'=>$tagIds,'sales_contact_id'=>$salesContactId,'created_since'=>$createdSince,'address_check'=>$addressCheck,'revenue_only'=>'0','initial'=>$initial,'sort'=>$sort,'direction'=>$direction];
$revenueFilterAvailable = !empty($revenueFilterAvailable);

\page_start('Kunden', 'Interne Kundenverwaltung als Grundlage für Angebote und Kalkulationen.');
echo '<link rel="stylesheet" href="/assets/admin/mobile-entity-lists.css?v=15">';
echo '<link rel="stylesheet" href="/assets/admin/customer-search.css?v='.substr(hash_file('sha256', dirname(__DIR__, 3).'/public/assets/admin/customer-search.css'), 0, 16).'">';

$customerSortUrl = static function (string $column) use ($addressFilters, $q, $status, $tagIds, $revenueOnly, $initial, $sort, $salesContactId, $createdSince, $addressCheck, $direction, $pagination): string {
    $nextDirection = ($sort === $column && $direction === 'asc') ? 'desc' : 'asc';
    return '/system/customers?'.http_build_query(array_filter($addressFilters + [
        'q' => $q,
        'status' => $status,
        'sales_contact_id' => $salesContactId,
        'created_since' => $createdSince,
        'address_check' => $addressCheck,
        'tag_ids' => $tagIds,
        'revenue_only' => $revenueOnly ? '1' : '0',
        'initial' => $initial,
        'sort' => $column,
        'direction' => $nextDirection,
        'per_page' => (int)($pagination['per_page'] ?? 100),
        'page' => 1,
    ], static fn($value) => $value !== ''));
};

$customerSortHead = static function (string $column, string $label) use ($customerSortUrl, $sort, $direction): string {
    $active = $sort === $column;
    $icon = $active ? ($direction === 'asc' ? 'triangle-up' : 'triangle-down') : 'chevron-down';
    $aria = $active ? ($direction === 'asc' ? 'aufsteigend sortiert' : 'absteigend sortiert') : 'sortieren';
    return '<a class="w-table-sort'.($active ? ' is-active' : '').'" href="'.e($customerSortUrl($column)).'" aria-label="'.e($label.' '.$aria).'">'.e($label).' <span uk-icon="icon: '.$icon.'; ratio: .7"></span></a>';
};

$salesContactLabels = [];
foreach ($salesOptions as $contact) { $salesContactLabels[(int)$contact['id']] = \App\Services\PersonNameService::listLabel($contact); }
$salesFilter = '<div><label for="customerSalesFilter">Kundenbetreuer</label><select class="uk-select" id="customerSalesFilter" name="sales_contact_id" data-company-picker-hint=""><option value="">Alle Kundenbetreuer</option><option value="0"'.selected($salesContactId,'0').'>Ohne Zuordnung</option>';
foreach (\App\Services\PersonNameService::forList($salesOptions) as $contact) { $salesFilter .= '<option value="'.(int)$contact['id'].'"'.selected($salesContactId,(string)$contact['id']).'>'.e((string)$contact['name'].(empty($contact['is_active'])?' (inaktiv)':'')).'</option>'; }
$salesFilter .= '</select></div>';
$dateFilter = '<div><label for="customerCreatedSince">Neukunden seit Stichtag</label><input class="uk-input" id="customerCreatedSince" name="created_since" type="date" aria-describedby="customerCreatedSinceHint" value="'.e($createdSince).'"></div>';
// Filter „Adressabgleich“ (Adresspool Paket 4b, Designfreigabe 23.11.2026): gleiche Feldart wie „Kundenbetreuer“.
$addressCheckFilter = '';
if ($addressCheckOptions !== []) {
    $addressCheckFilter = '<div><label for="customerAddressCheckFilter">Adressabgleich</label><select class="uk-select" id="customerAddressCheckFilter" name="address_check"><option value="">Alle</option>';
    foreach ($addressCheckOptions as $addressCheckValue => $addressCheckLabel) { $addressCheckFilter .= '<option value="'.e($addressCheckValue).'"'.selected($addressCheck, $addressCheckValue).'>'.e($addressCheckLabel).'</option>'; }
    $addressCheckFilter .= '</select></div>';
}
$tagFilter = '';
if (!empty($customerTagsReady)) {
    $selectedCustomerTags = array_values(array_filter($customerTags, static fn(array $tag): bool => in_array((int)$tag['id'], $tagIds, true)));
    $tagSelection = '<span class="wc-tag-picker__placeholder">Alle Tags</span>';
    if ($selectedCustomerTags !== []) {
        $tagSelection = '';
        foreach (array_slice($selectedCustomerTags, 0, 2) as $tag) {
            $tagSelection .= '<span class="wc-tag-chip" style="--wc-tag-color:'.e((string)$tag['color']).'">'.e((string)$tag['name']).'</span>';
        }
        if (count($selectedCustomerTags) > 2) {
            $tagSelection .= '<span class="wc-tag-picker__more">+'.(count($selectedCustomerTags) - 2).'</span>';
        }
    }
    $selectedTagLabel = count($selectedCustomerTags) === 1 ? '1 ausgewählt' : count($selectedCustomerTags).' ausgewählt';
    $tagFilter = '<div class="wc-tag-picker-field"><span class="wc-field__label" id="customerTagFilterLabel">Tags</span><details class="wc-tag-picker" data-wc-tag-picker data-max-chips="2"><summary class="wc-tag-picker__summary" aria-labelledby="customerTagFilterLabel" aria-describedby="customerTagFilterHint"><span class="wc-tag-picker__icon" aria-hidden="true" uk-icon="tag"></span><span class="wc-tag-picker__selection" data-wc-tag-picker-selection>'.$tagSelection.'</span><span class="wc-tag-picker__chevron" aria-hidden="true" uk-icon="chevron-down"></span></summary><div class="wc-tag-picker__panel"><div class="wc-tag-picker__panel-header"><span>Tags auswählen</span><button class="wc-tag-picker__clear" type="button" data-wc-tag-picker-clear'.($selectedCustomerTags === [] ? ' disabled' : '').'>Auswahl löschen</button></div><div class="wc-tag-picker__options" role="group" aria-labelledby="customerTagFilterLabel">';
    foreach ($customerTags as $tag) {
        $tagFilter .= '<label class="wc-tag-picker__option" data-wc-tag-name="'.e((string)$tag['name']).'" data-wc-tag-color="'.e((string)$tag['color']).'"><input class="wc-check__control customerLiveSearchTag" data-wc-tag-picker-input type="checkbox" name="tag_ids[]" value="'.(int)$tag['id'].'"'.(in_array((int)$tag['id'], $tagIds, true) ? ' checked' : '').'><span class="wc-tag-picker__dot" style="--wc-tag-color:'.e((string)$tag['color']).'" aria-hidden="true"></span><span class="wc-tag-picker__option-name">'.e((string)$tag['name']).'</span></label>';
    }
    $tagFilter .= '</div><div class="wc-tag-picker__footer"><span id="customerTagFilterHint">Nur Unternehmen mit allen ausgewählten Tags.</span><strong data-wc-tag-picker-count>'.$selectedTagLabel.'</strong></div></div></details></div>';
}
$addressFilterHtml = '';
foreach (['zip'=>'PLZ', 'city'=>'Ort'] as $field => $label) {
    $addressFilterHtml .= '<div><label for="customerAddress-'.$field.'">'.$label.'</label><input class="uk-input" id="customerAddress-'.$field.'" name="'.$field.'" type="search" data-customer-address-search autocomplete="off" maxlength="255" placeholder="'.$label.' enthält …" value="'.e($addressFilters[$field]).'"></div>';
}
$addressFilterHtml .= '<div><label for="customerCountryFilter">Land</label>'.\App\Views\CountrySelectRenderer::select($countryOptions ?? [], 'country_code', $addressFilters['country_code'], false, true, 'Alle Länder', 'id="customerCountryFilter"').'</div>';
$addressFilterHtml .= '<div><label for="customerRegionFilter">Bundesland</label><select class="uk-select" id="customerRegionFilter" name="region_id"><option value="">Alle Bundesländer / Regionen</option>';
foreach ($regionOptions ?? [] as $region) {
    $addressFilterHtml .= '<option value="'.(int)$region['id'].'" data-country="'.e($region['country_code']).'"'.selected($addressFilters['region_id'], (string)$region['id']).'>'.e($region['name'].' · '.\App\Services\CountryDisplayService::name($region['country_code'], $countryOptions ?? [])).'</option>';
}
$addressFilterHtml .= '</select></div>';
$customerFiltersOpen = $status !== '' || $tagIds !== [] || $salesContactId !== '' || $createdSince !== '' || $addressCheck !== '' || count(array_filter($addressFilters, static fn(string $value): bool => $value !== '')) > 0;
echo '<form class="w-customer-search" method="get" action="/system/customers" id="customerLiveSearchForm"><input type="hidden" name="revenue_only" value="0"><input type="hidden" name="page" value="1"><input type="hidden" name="per_page" value="'.(int)$pagination['per_page'].'"><input type="hidden" name="sort" id="customerLiveSearchSort" value="'.e($sort).'"><input type="hidden" name="direction" id="customerLiveSearchDirection" value="'.e($direction).'"><input type="hidden" name="initial" id="customerAlphabetInitial" value="'.e($initial).'"><div class="w-actionbar w-offers-actionbar"><div class="w-customer-search__primary wc-filter-surface__form--extended"><div><label for="customerLiveSearchInput">Livesuche</label><input class="uk-input" id="customerLiveSearchInput" name="q" type="search" autocomplete="off" placeholder="Name, Nummer, UID, Ort oder Tag" value="'.e($q).'"></div><div class="w-actions"><button class="uk-button uk-button-default" type="submit"><span uk-icon="search"></span> Suchen</button><a class="uk-button uk-button-default" href="/system/customers?_filter_reset=1" id="customerLiveSearchReset" data-filter-reset="true"><span uk-icon="refresh"></span> Suche zurücksetzen</a><a class="uk-button w-primary" href="/system/customers/create"><span uk-icon="plus"></span> Kunde anlegen</a></div></div></div>';
echo '<details class="wc-accordion" id="customerSearchFilters"'.($customerFiltersOpen ? ' open' : '').'><summary class="wc-accordion__summary"><span class="wc-accordion__icon" uk-icon="settings" aria-hidden="true"></span><span class="wc-accordion__title">Suche &amp; Filter</span><span class="wc-accordion__chevron" uk-icon="chevron-down" aria-hidden="true"></span></summary><div class="wc-accordion__body"><div class="w-actionbar w-offers-actionbar"><div class="w-customer-search__filters wc-filter-surface__form--extended"><div><label for="customerLiveSearchStatus">Status</label><select class="uk-select" id="customerLiveSearchStatus" name="status"><option value="">Alle Stati</option><option value="active"'.selected($status,'active').'>aktiv</option><option value="inactive"'.selected($status,'inactive').'>inaktiv</option><option value="blocked"'.selected($status,'blocked').'>gesperrt</option><option value="archived"'.selected($status,'archived').'>archiviert</option></select></div>'.$salesFilter.$dateFilter.$addressCheckFilter.$addressFilterHtml.$tagFilter.'</div><button class="uk-button uk-button-default" type="submit" form="customerLiveSearchForm" formaction="/system/customers/export" formtarget="_blank" data-customer-export title="Alle gefilterten Unternehmen exportieren"><span uk-icon="download"></span> Ergebnis als Excel</button></div><p class="w-small w-muted" id="customerCreatedSinceHint">Neukunden: angelegt ab dem gewählten Stichtag, einschließlich dieses Tages.</p></div></details></form>';

$alphabetBase = $addressFilters + ['sales_contact_id'=>$salesContactId,'created_since'=>$createdSince,'address_check'=>$addressCheck,'status'=>$status,'tag_ids'=>$tagIds,'revenue_only'=>!empty($revenueOnly) ? '1' : '0','sort'=>$sort,'direction'=>$direction,'per_page'=>(int)$pagination['per_page'],'page'=>1];
echo '<nav class="w-customer-alpha" aria-label="Unternehmen nach Anfangsbuchstaben filtern">';
$allAlphabetUrl = '/system/customers?'.http_build_query(array_filter($alphabetBase, static fn($value) => $value !== ''));
echo '<a class="w-customer-alpha-all'.($initial === '' ? ' is-active' : '').'" href="'.e($allAlphabetUrl).'">Alle</a>';
foreach (array_merge($customerAlphabet, ['#']) as $letter) {
    $letterQuery = $alphabetBase;
    $letterQuery['initial'] = $letter;
    $letterUrl = '/system/customers?'.http_build_query(array_filter($letterQuery, static fn($value) => $value !== ''));
    $letterLabel = $letter === '#' ? 'Zahlen und Sonderzeichen' : 'Unternehmen mit '. $letter;
    echo '<a class="'.($initial === $letter ? 'is-active' : '').'" href="'.e($letterUrl).'" title="'.e($letterLabel).'" aria-label="'.e($letterLabel).'"'.($initial === $letter ? ' aria-current="page"' : '').'>'.e($letter).'</a>';
}
echo '</nav><div id="customerLiveSearchFeedback" class="w-small w-muted w-mobile-list-feedback" aria-live="polite"></div>';
echo '<div data-customer-pagination>'.\App\Views\CustomerListPaginationRenderer::render($pagination,$filterParams).'</div>';

echo '<div class="uk-card uk-card-default w-card w-table-card w-entity-mobile-list-card w-customer-list-card"><table class="uk-table uk-table-divider uk-table-hover uk-table-middle w-entity-mobile-list w-customer-list-table"><thead><tr><th class="w-customer-name-cell">'.$customerSortHead('name','Kunde').'</th><th>'.$customerSortHead('system_numbers','SN/TL').'</th><th>'.$customerSortHead('city','Ort').'</th><th>'.$customerSortHead('sales','Kundenbetreuer').'</th><th>'.$customerSortHead('created_at','Angelegt am').'</th><th>'.$customerSortHead('status','Status').'</th><th class="uk-text-right">Aktion</th></tr></thead><tbody id="customerLiveSearchResults">';
foreach ($customers as $c) {
    $customerId = (int)$c['id'];
    $customerMainNumber = trim((string)($c['main_customer_number'] ?? ''));
    $customerUidNumber = trim((string)($c['uid_number'] ?? ''));
    $customerNumberLine = $customerMainNumber !== '' ? $customerMainNumber : '—';
    if ($customerUidNumber !== '') { $customerNumberLine .= ' / '.$customerUidNumber; }
    $customerTagHtml = '';
    foreach (array_filter(explode('|', (string)($c['customer_tag_data'] ?? ''))) as $tagData) {
        [$rowTagId, $rowTagName, $rowTagColor] = array_pad(explode('::', $tagData, 3), 3, '');
        if ($rowTagName === '') { continue; }
        $tagUrl = '/system/customers?'.http_build_query($addressFilters + ['sales_contact_id'=>$salesContactId,'created_since'=>$createdSince,'tag_ids'=>[(int)$rowTagId],'revenue_only'=>$revenueOnly ? '1' : '0','sort'=>'name','direction'=>'asc']);
        $customerTagHtml .= '<a class="uk-label uk-margin-small-right uk-margin-small-top" style="'.e(wenzel_tag_badge_style($rowTagColor)).'" href="'.e($tagUrl).'" title="Nach diesem Tag filtern">'.e($rowTagName).'</a>';
    }

    $salesName = ($salesContactLabels[(int)($c['default_sales_contact_id'] ?? 0)] ?? \App\Services\PersonNameService::admin(['name'=>$c['sales_contact_name'] ?? ''])) ?: '—';
    $createdLabel = !empty($c['created_at']) ? date('d.m.Y',strtotime((string)$c['created_at'])) : '—';
    $customerDetailUrl = '/system/customers/show?id='.$customerId;
    $customerLocation = trim(($c['zip'] ?? '').' '.($c['city'] ?? '')) ?: '—';
    $customerStreet = trim((string)($c['street'] ?? '')) ?: '—';
    $customerSystemNumbers = trim((string)($c['system_numbers'] ?? '')) ?: '—';
    $mobileCustomerSummary = '<div class="w-mobile-customer-summary"><div class="w-mobile-list-summary__head"><div><span class="w-mobile-list-summary__eyebrow">'.e($customerNumberLine).'</span><strong class="w-mobile-list-summary__title">'.e((string)($c['name'] ?? '')).'</strong><div class="w-mobile-list-summary__subtitle">'.e($customerStreet).'</div></div><div>'.status_label($c['status'] ?? 'active').'</div></div><div class="w-mobile-list-summary__facts"><div class="w-mobile-list-summary__fact"><span>Ort</span><strong>'.e($customerLocation).'</strong></div><div class="w-mobile-list-summary__fact"><span>SN/TL</span><strong>'.e($customerSystemNumbers).'</strong></div><div class="w-mobile-list-summary__fact"><span>Kundenbetreuer</span><strong>'.e($salesName).'</strong></div><div class="w-mobile-list-summary__fact"><span>Angelegt am</span><strong>'.e($createdLabel).'</strong></div></div>'.($customerTagHtml !== '' ? '<div class="w-mobile-list-summary__tags">'.$customerTagHtml.'</div>' : '').'</div>';
    echo '<tr data-row-link="'.e($customerDetailUrl).'"><td class="w-customer-name-cell"><div class="w-desktop-list-cell"><a class="uk-link-reset" href="'.e($customerDetailUrl).'"><strong>'.\App\Views\TextDisplay::truncated((string)($c['name'] ?? '')).'</strong><div class="w-small w-muted">'.e($customerNumberLine).'</div></a>'.($customerTagHtml !== '' ? '<div class="w-customer-tags">'.$customerTagHtml.'</div>' : '').'</div>'.$mobileCustomerSummary.'</td><td class="w-mobile-list-secondary-cell">'.e($customerSystemNumbers).'</td><td class="w-mobile-list-secondary-cell">'.e($customerLocation).'<div class="w-small w-muted">'.e($customerStreet).'</div></td><td class="w-mobile-list-secondary-cell">'.e($salesName).'</td><td class="w-mobile-list-secondary-cell">'.e($createdLabel).'</td><td class="w-mobile-list-secondary-cell">'.status_label($c['status'] ?? 'active').'</td><td class="w-mobile-list-action-cell"><div class="w-table-actions"><a class="uk-button uk-button-default uk-button-small" href="'.e($customerDetailUrl).'">Details</a><a class="uk-button uk-button-default uk-button-small w-icon-button" href="/system/customers/edit?id='.$customerId.'" title="Kunde bearbeiten" aria-label="Kunde bearbeiten"><span uk-icon="pencil"></span></a></div></td></tr>';
}
if (!$customers) {
    echo '<tr><td colspan="7"><div class="w-empty">Keine Kunden gefunden.</div></td></tr>';
}
echo '</tbody></table></div><div data-customer-pagination>'.\App\Views\CustomerListPaginationRenderer::render($pagination,$filterParams).'</div>';
echo (new \App\Views\ViewRenderer())->render('shared/detail-pane', ['paneEntity'=>'customers', 'paneTitle'=>'Kundendetails']);
echo '<script src="/assets/admin/customer-list.js?v='.substr((string)hash_file('sha256', dirname(__DIR__, 3).'/public/assets/admin/customer-list.js'), 0, 16).'" defer></script>';
\page_end();
