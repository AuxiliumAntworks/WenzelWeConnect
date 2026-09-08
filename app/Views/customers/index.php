<?php

$revenueOnly = isset($revenueOnly) ? (bool)$revenueOnly : true;
$revenueFilterAvailable = !empty($revenueFilterAvailable);

\page_start('Kunden', 'Interne Kundenverwaltung als Grundlage für Angebote und Kalkulationen.');
if (!empty($canViewCreationLog)) { echo '<div class="uk-margin-small-bottom"><a class="uk-button uk-button-default" href="/admin/customers/creation-log">Neuanlageprotokoll</a></div>'; }
echo '<link rel="stylesheet" href="/assets/admin/mobile-entity-lists.css?v=7">';

$customerSortUrl = static function (string $column) use ($q, $status, $tagIds, $revenueOnly, $initial, $sort, $direction, $pagination): string {
    $nextDirection = ($sort === $column && $direction === 'asc') ? 'desc' : 'asc';
    return '/admin/customers?'.http_build_query(array_filter([
        'q' => $q,
        'status' => $status,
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

$revenueCheckbox = '';
if (!empty($revenueFilterAvailable)) {
    $revenueCheckbox = '<div><label>Umsatz</label><input type="hidden" name="revenue_only" value="0"><label class="uk-display-block uk-margin-small-top"><input class="uk-checkbox" id="customerRevenueOnly" type="checkbox" name="revenue_only" value="1"'.checked(!empty($revenueOnly)).'> nur mit Umsatz</label></div>';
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
    $tagFilter = '<div class="wc-field wc-tag-picker-field"><span class="wc-field__label" id="customerTagFilterLabel">Tags</span><details class="wc-tag-picker" data-wc-tag-picker data-max-chips="2"><summary class="wc-tag-picker__summary" aria-labelledby="customerTagFilterLabel" aria-describedby="customerTagFilterHint"><span class="wc-tag-picker__icon" aria-hidden="true" uk-icon="tag"></span><span class="wc-tag-picker__selection" data-wc-tag-picker-selection>'.$tagSelection.'</span><span class="wc-tag-picker__chevron" aria-hidden="true" uk-icon="chevron-down"></span></summary><div class="wc-tag-picker__panel"><div class="wc-tag-picker__panel-header"><span>Tags auswählen</span><button class="wc-tag-picker__clear" type="button" data-wc-tag-picker-clear'.($selectedCustomerTags === [] ? ' disabled' : '').'>Auswahl löschen</button></div><div class="wc-tag-picker__options" role="group" aria-labelledby="customerTagFilterLabel">';
    foreach ($customerTags as $tag) {
        $tagFilter .= '<label class="wc-tag-picker__option" data-wc-tag-name="'.e((string)$tag['name']).'" data-wc-tag-color="'.e((string)$tag['color']).'"><input class="wc-check__control customerLiveSearchTag" data-wc-tag-picker-input type="checkbox" name="tag_ids[]" value="'.(int)$tag['id'].'"'.(in_array((int)$tag['id'], $tagIds, true) ? ' checked' : '').'><span class="wc-tag-picker__dot" style="--wc-tag-color:'.e((string)$tag['color']).'" aria-hidden="true"></span><span class="wc-tag-picker__option-name">'.e((string)$tag['name']).'</span></label>';
    }
    $tagFilter .= '</div><div class="wc-tag-picker__footer"><span id="customerTagFilterHint">Nur Unternehmen mit allen ausgewählten Tags.</span><strong data-wc-tag-picker-count>'.$selectedTagLabel.'</strong></div></div></details></div>';
}
$activeCustomerFilterCount = ($q !== '' ? 1 : 0) + ($status !== '' ? 1 : 0) + ($tagIds ? 1 : 0) + (!$revenueOnly && $revenueFilterAvailable ? 1 : 0);
$customerFiltersOpen = $activeCustomerFilterCount > 0;
echo '<div class="w-actionbar w-offers-actionbar w-mobile-list-toolbar w-customer-list-toolbar"><input class="w-mobile-list-filter-control" id="customerMobileFilterToggle" type="checkbox" aria-controls="customerLiveSearchForm"'.($customerFiltersOpen?' checked':'').'><label class="w-mobile-list-filter-toggle" for="customerMobileFilterToggle"><span class="w-mobile-list-filter-toggle__label"><span uk-icon="settings"></span> Suche &amp; Filter'.($activeCustomerFilterCount?'<span class="w-mobile-list-filter-toggle__count">'.$activeCustomerFilterCount.'</span>':'').'</span><span class="w-mobile-list-filter-toggle__chevron" uk-icon="chevron-down"></span></label><form class="w-filter-grid w-mobile-list-filters" method="get" id="customerLiveSearchForm"><input type="hidden" name="page" value="1"><input type="hidden" name="per_page" value="'.(int)$pagination['per_page'].'"><input type="hidden" name="sort" id="customerLiveSearchSort" value="'.e($sort).'"><input type="hidden" name="direction" id="customerLiveSearchDirection" value="'.e($direction).'"><input type="hidden" name="initial" id="customerAlphabetInitial" value="'.e($initial).'"><div><label>Suche</label><input class="uk-input" id="customerLiveSearchInput" name="q" type="search" autocomplete="off" placeholder="Name, Nummer, UID, Ort oder Tag" value="'.e($q).'"></div><div><label>Status</label><select class="uk-select" id="customerLiveSearchStatus" name="status"><option value="">Alle Stati</option><option value="active"'.selected($status,'active').'>aktiv</option><option value="inactive"'.selected($status,'inactive').'>inaktiv</option><option value="blocked"'.selected($status,'blocked').'>gesperrt</option><option value="archived"'.selected($status,'archived').'>archiviert</option></select></div>'.$tagFilter.$revenueCheckbox.'<div><button class="uk-button uk-button-default" type="submit"><span uk-icon="search"></span> Suchen</button></div><div><a class="uk-button uk-button-default" href="/admin/customers?_filter_reset=1" id="customerLiveSearchReset" data-filter-reset="true"><span uk-icon="refresh"></span> Suche zurücksetzen</a></div></form><div class="w-actions"><a class="uk-button w-primary" href="/admin/customers/create"><span uk-icon="plus"></span> Kunde anlegen</a></div></div>';

$alphabetBase = ['status'=>$status,'tag_ids'=>$tagIds,'revenue_only'=>!empty($revenueOnly) ? '1' : '0','sort'=>$sort,'direction'=>$direction,'per_page'=>(int)$pagination['per_page'],'page'=>1];
echo '<nav class="w-customer-alpha" aria-label="Unternehmen nach Anfangsbuchstaben filtern">';
$allAlphabetUrl = '/admin/customers?'.http_build_query(array_filter($alphabetBase, static fn($value) => $value !== ''));
echo '<a class="w-customer-alpha-all'.($initial === '' ? ' is-active' : '').'" href="'.e($allAlphabetUrl).'">Alle</a>';
foreach (array_merge($customerAlphabet, ['#']) as $letter) {
    $letterQuery = $alphabetBase;
    $letterQuery['initial'] = $letter;
    $letterUrl = '/admin/customers?'.http_build_query(array_filter($letterQuery, static fn($value) => $value !== ''));
    $letterLabel = $letter === '#' ? 'Zahlen und Sonderzeichen' : 'Unternehmen mit '. $letter;
    echo '<a class="'.($initial === $letter ? 'is-active' : '').'" href="'.e($letterUrl).'" title="'.e($letterLabel).'" aria-label="'.e($letterLabel).'"'.($initial === $letter ? ' aria-current="page"' : '').'>'.e($letter).'</a>';
}
echo '</nav><div id="customerLiveSearchFeedback" class="w-small w-muted w-mobile-list-feedback" aria-live="polite"></div>';
echo wenzel_admin_pagination_controls($pagination);

$customerRevenueHeaders = $customerRevenueOverviewVisible
    ? '<th class="uk-text-right w-customer-revenue"><span class="w-customer-revenue-head"><span>Umsatz '.e($customerRevenueYearShort).'</span><span>Umsatz</span></span></th>'
    : '';
echo '<div class="uk-card uk-card-default w-card w-table-card w-entity-mobile-list-card w-customer-list-card"><table class="uk-table uk-table-divider uk-table-hover uk-table-middle w-entity-mobile-list w-customer-list-table"><thead><tr><th class="w-customer-name-cell">'.$customerSortHead('name','Kunde').'</th><th>'.$customerSortHead('system_numbers','SN/TL').'</th><th>'.$customerSortHead('city','Ort').'</th>'.$customerRevenueHeaders.'<th>'.$customerSortHead('status','Status').'</th><th class="uk-text-right">Aktion</th></tr></thead><tbody id="customerLiveSearchResults">';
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
        $tagUrl = '/admin/customers?'.http_build_query(['tag_ids'=>[(int)$rowTagId],'revenue_only'=>$revenueOnly ? '1' : '0','sort'=>'name','direction'=>'asc']);
        $customerTagHtml .= '<a class="uk-label uk-margin-small-right uk-margin-small-top" style="'.e(wenzel_tag_badge_style($rowTagColor)).'" href="'.e($tagUrl).'" title="Nach diesem Tag filtern">'.e($rowTagName).'</a>';
    }

    $revenueCells = '';
    $mobileRevenueFacts = '';
    if ($customerRevenueOverviewVisible) {
        $revenueValues = $customerRevenueOverview[$customerId] ?? ['current_year'=>0.0, 'total'=>0.0];
        $currentYearUrl = '/admin/customers/show?'.http_build_query(['id'=>$customerId,'revenue_year'=>$customerRevenueYear]).'#customer-tab-revenue';
        $totalRevenueUrl = '/admin/customers/show?'.http_build_query(['id'=>$customerId,'revenue_year'=>'all']).'#customer-tab-revenue';
        $currentYearRevenue = number_format((float)$revenueValues['current_year'],2,',','.').' €';
        $totalRevenue = number_format((float)$revenueValues['total'],2,',','.').' €';
        $revenueCells = '<td class="uk-text-right w-customer-revenue w-mobile-list-secondary-cell"><div class="w-customer-revenue-stack"><a class="w-customer-revenue-value" href="'.e($currentYearUrl).'" title="Umsatz '.$customerRevenueYear.' aus Shipping.net und Translogica öffnen"><strong>'.$currentYearRevenue.'</strong></a><a class="w-customer-revenue-value" href="'.e($totalRevenueUrl).'" title="Gesamtumsatz aus Shipping.net und Translogica öffnen"><strong>'.$totalRevenue.'</strong></a></div></td>';
        $mobileRevenueFacts = '<div class="w-mobile-list-summary__fact"><span>Umsatz '.$customerRevenueYearShort.'</span><strong>'.$currentYearRevenue.'</strong></div><div class="w-mobile-list-summary__fact"><span>Umsatz gesamt</span><strong>'.$totalRevenue.'</strong></div>';
    }

    $customerDetailUrl = '/admin/customers/show?id='.$customerId;
    $customerLocation = trim(($c['zip'] ?? '').' '.($c['city'] ?? '')) ?: '—';
    $customerStreet = trim((string)($c['street'] ?? '')) ?: '—';
    $customerSystemNumbers = trim((string)($c['system_numbers'] ?? '')) ?: '—';
    $mobileCustomerSummary = '<div class="w-mobile-customer-summary"><div class="w-mobile-list-summary__head"><div><span class="w-mobile-list-summary__eyebrow">'.e($customerNumberLine).'</span><strong class="w-mobile-list-summary__title">'.e((string)($c['name'] ?? '')).'</strong><div class="w-mobile-list-summary__subtitle">'.e($customerStreet).'</div></div><div>'.status_label($c['status'] ?? 'active').'</div></div><div class="w-mobile-list-summary__facts"><div class="w-mobile-list-summary__fact"><span>Ort</span><strong>'.e($customerLocation).'</strong></div><div class="w-mobile-list-summary__fact"><span>SN/TL</span><strong>'.e($customerSystemNumbers).'</strong></div>'.$mobileRevenueFacts.'</div>'.($customerTagHtml !== '' ? '<div class="w-mobile-list-summary__tags">'.$customerTagHtml.'</div>' : '').'</div>';
    echo '<tr><td class="w-customer-name-cell"><div class="w-desktop-list-cell"><a class="uk-link-reset" href="'.e($customerDetailUrl).'"><strong>'.wenzel_truncated_tooltip_html((string)($c['name'] ?? '')).'</strong><div class="w-small w-muted">'.e($customerNumberLine).'</div></a>'.($customerTagHtml !== '' ? '<div class="w-customer-tags">'.$customerTagHtml.'</div>' : '').'</div>'.$mobileCustomerSummary.'</td><td class="w-mobile-list-secondary-cell">'.e($customerSystemNumbers).'</td><td class="w-mobile-list-secondary-cell">'.e($customerLocation).'<div class="w-small w-muted">'.e($customerStreet).'</div></td>'.$revenueCells.'<td class="w-mobile-list-secondary-cell">'.status_label($c['status'] ?? 'active').'</td><td class="w-mobile-list-action-cell"><div class="w-table-actions"><a class="uk-button uk-button-default uk-button-small" href="'.e($customerDetailUrl).'">Details</a><a class="uk-button uk-button-default uk-button-small w-icon-button" href="/admin/customers/edit?id='.$customerId.'" title="Kunde bearbeiten" aria-label="Kunde bearbeiten"><span uk-icon="pencil"></span></a></div></td></tr>';
}
if (!$customers) {
    echo '<tr><td colspan="'.($customerRevenueOverviewVisible ? '6' : '5').'"><div class="w-empty">Keine Kunden gefunden.</div></td></tr>';
}
echo '</tbody></table></div>'.wenzel_admin_pagination_controls($pagination);
echo '<script>(function(){var form=document.getElementById("customerLiveSearchForm"),input=document.getElementById("customerLiveSearchInput"),status=document.getElementById("customerLiveSearchStatus"),tags=Array.from(document.querySelectorAll(".customerLiveSearchTag")),revenue=document.getElementById("customerRevenueOnly"),sort=document.getElementById("customerLiveSearchSort"),direction=document.getElementById("customerLiveSearchDirection"),initial=document.getElementById("customerAlphabetInitial"),results=document.getElementById("customerLiveSearchResults"),feedback=document.getElementById("customerLiveSearchFeedback");if(!form||!input||!status||!results)return;var timer=null,controller=null;function clearAlphabet(){if(initial){initial.value="";}document.querySelectorAll(".w-customer-alpha a").forEach(function(link){link.classList.toggle("is-active",link.classList.contains("w-customer-alpha-all"));link.removeAttribute("aria-current");});var all=document.querySelector(".w-customer-alpha-all");if(all){all.setAttribute("aria-current","page");}}function run(push){if(timer){clearTimeout(timer);}timer=setTimeout(function(){var params=new URLSearchParams(new FormData(form));var url=form.action||window.location.pathname;var target=url+(params.toString()?"?"+params.toString():"");if(controller){controller.abort();}controller=new AbortController();feedback.textContent="Kunden werden gesucht …";results.style.opacity=".5";fetch(target,{headers:{"X-Requested-With":"XMLHttpRequest"},signal:controller.signal}).then(function(r){if(!r.ok)throw new Error("HTTP "+r.status);return r.text();}).then(function(html){var doc=new DOMParser().parseFromString(html,"text/html"),next=doc.getElementById("customerLiveSearchResults");if(!next)throw new Error("Suchergebnis fehlt");results.innerHTML=next.innerHTML;results.style.opacity="1";var count=results.querySelectorAll("tr").length;if(results.querySelector(".w-empty")){count=0;}feedback.textContent=count===1?"1 Kunde gefunden":count+" Kunden auf dieser Seite";if(push!==false){history.replaceState({customerSearch:true},"",target);}}).catch(function(err){if(err.name==="AbortError")return;results.style.opacity="1";feedback.textContent="Livesuche fehlgeschlagen. Bitte Suche mit Enter ausführen.";});},220);}input.addEventListener("input",function(){clearAlphabet();run(true);});status.addEventListener("change",function(){run(true);});tags.forEach(function(tag){tag.addEventListener("change",function(){run(true);});});if(revenue){revenue.addEventListener("change",function(){run(true);});}form.addEventListener("submit",function(e){e.preventDefault();if(input.value.trim()!==""){clearAlphabet();}run(true);});window.addEventListener("popstate",function(){var p=new URLSearchParams(location.search);input.value=p.get("q")||"";status.value=p.get("status")||"";var selected=p.getAll("tag_ids[]");tags.forEach(function(tag){tag.checked=selected.indexOf(tag.value)!==-1;});if(revenue)revenue.checked=(p.get("revenue_only")||"1")!=="0";if(initial)initial.value=p.get("initial")||"";if(sort)sort.value=p.get("sort")||"name";if(direction)direction.value=p.get("direction")||"asc";run(false);});})();</script>';
\page_end();
