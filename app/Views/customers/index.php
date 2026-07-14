<?php

$zeroRevenueOnly = isset($zeroRevenueOnly) ? (bool)$zeroRevenueOnly : true;
$zeroRevenueFilterAvailable = !empty($zeroRevenueFilterAvailable);

\page_start('Kunden', 'Interne Kundenverwaltung als Grundlage für Angebote und Kalkulationen.');

$customerSortUrl = static function (string $column) use ($q, $status, $zeroRevenueOnly, $initial, $sort, $direction): string {
    $nextDirection = ($sort === $column && $direction === 'asc') ? 'desc' : 'asc';
    return '/admin/customers?'.http_build_query(array_filter([
        'q' => $q,
        'status' => $status,
        'zero_revenue_only' => $zeroRevenueOnly ? '1' : '0',
        'initial' => $initial,
        'sort' => $column,
        'direction' => $nextDirection,
        'per_page' => (int)($_GET['per_page'] ?? 25),
        'page' => 1,
    ], static fn($value) => $value !== ''));
};

$customerSortHead = static function (string $column, string $label) use ($customerSortUrl, $sort, $direction): string {
    $active = $sort === $column;
    $icon = $active ? ($direction === 'asc' ? 'triangle-up' : 'triangle-down') : 'chevron-down';
    $aria = $active ? ($direction === 'asc' ? 'aufsteigend sortiert' : 'absteigend sortiert') : 'sortieren';
    return '<a class="w-table-sort'.($active ? ' is-active' : '').'" href="'.e($customerSortUrl($column)).'" aria-label="'.e($label.' '.$aria).'">'.e($label).' <span uk-icon="icon: '.$icon.'; ratio: .7"></span></a>';
};

$zeroRevenueCheckbox = '';
if (!empty($zeroRevenueFilterAvailable)) {
    $zeroRevenueCheckbox = '<div><label>Umsatz</label><input type="hidden" name="zero_revenue_only" value="0"><label class="uk-display-block uk-margin-small-top"><input class="uk-checkbox" id="customerZeroRevenueOnly" type="checkbox" name="zero_revenue_only" value="1"'.checked(!empty($zeroRevenueOnly)).'> Gesamtumsatz 0</label></div>';
}
echo '<div class="w-actionbar w-offers-actionbar"><form class="w-filter-grid" method="get" id="customerLiveSearchForm"><input type="hidden" name="page" value="1"><input type="hidden" name="per_page" value="'.(int)$pagination['per_page'].'"><input type="hidden" name="sort" id="customerLiveSearchSort" value="'.e($sort).'"><input type="hidden" name="direction" id="customerLiveSearchDirection" value="'.e($direction).'"><input type="hidden" name="initial" id="customerAlphabetInitial" value="'.e($initial).'"><div><label>Suche</label><input class="uk-input" id="customerLiveSearchInput" name="q" type="search" autocomplete="off" placeholder="Name, Hauptnummer, SN, TL, UID, Ort" value="'.e($q).'"></div><div><label>Status</label><select class="uk-select" id="customerLiveSearchStatus" name="status"><option value="">Alle Stati</option><option value="active"'.selected($status,'active').'>aktiv</option><option value="inactive"'.selected($status,'inactive').'>inaktiv</option><option value="blocked"'.selected($status,'blocked').'>gesperrt</option><option value="archived"'.selected($status,'archived').'>archiviert</option></select></div>'.$zeroRevenueCheckbox.'<div><button class="uk-button uk-button-default" type="submit"><span uk-icon="search"></span> Suchen</button></div><div><a class="uk-button uk-button-default" href="/admin/customers?_filter_reset=1" id="customerLiveSearchReset" data-filter-reset="true"><span uk-icon="refresh"></span> Suche zurücksetzen</a></div></form><div class="w-actions"><a class="uk-button w-primary" href="/admin/customers/create"><span uk-icon="plus"></span> Kunde anlegen</a></div></div>';

$alphabetBase = ['status'=>$status,'zero_revenue_only'=>!empty($zeroRevenueOnly) ? '1' : '0','sort'=>$sort,'direction'=>$direction,'per_page'=>(int)$pagination['per_page'],'page'=>1];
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
echo '</nav><div id="customerLiveSearchFeedback" class="w-small w-muted uk-margin-small-bottom" aria-live="polite"></div>';
echo wenzel_admin_pagination_controls($pagination);

$customerRevenueHeaders = $customerRevenueOverviewVisible
    ? '<th class="uk-text-right w-customer-revenue"><span class="w-customer-revenue-head"><span>Umsatz '.e($customerRevenueYearShort).'</span><span>Umsatz</span></span></th>'
    : '';
echo '<div class="uk-card uk-card-default w-card w-table-card"><table class="uk-table uk-table-divider uk-table-hover uk-table-middle"><thead><tr><th>'.$customerSortHead('name','Kunde').'</th><th>'.$customerSortHead('system_numbers','SN/TL').'</th><th>'.$customerSortHead('city','Ort').'</th>'.$customerRevenueHeaders.'<th>'.$customerSortHead('status','Status').'</th><th class="uk-text-right">Aktion</th></tr></thead><tbody id="customerLiveSearchResults">';
foreach ($customers as $c) {
    $customerId = (int)$c['id'];
    $customerMainNumber = trim((string)($c['main_customer_number'] ?? ''));
    $customerUidNumber = trim((string)($c['uid_number'] ?? ''));
    $customerNumberLine = $customerMainNumber !== '' ? $customerMainNumber : '—';
    if ($customerUidNumber !== '') { $customerNumberLine .= ' / '.$customerUidNumber; }

    $revenueCells = '';
    if ($customerRevenueOverviewVisible) {
        $revenueValues = $customerRevenueOverview[$customerId] ?? ['current_year'=>0.0, 'total'=>0.0];
        $currentYearUrl = '/admin/customers/show?'.http_build_query(['id'=>$customerId,'revenue_year'=>$customerRevenueYear]).'#customer-tab-revenue';
        $totalRevenueUrl = '/admin/customers/show?'.http_build_query(['id'=>$customerId,'revenue_year'=>'all']).'#customer-tab-revenue';
        $revenueCells = '<td class="uk-text-right w-customer-revenue"><div class="w-customer-revenue-stack"><a class="w-customer-revenue-value" href="'.e($currentYearUrl).'" title="Umsatz '.$customerRevenueYear.' aus Shipping.net und Translogica öffnen"><strong>'.number_format((float)$revenueValues['current_year'],2,',','.').' €</strong></a><a class="w-customer-revenue-value" href="'.e($totalRevenueUrl).'" title="Gesamtumsatz aus Shipping.net und Translogica öffnen"><strong>'.number_format((float)$revenueValues['total'],2,',','.').' €</strong></a></div></td>';
    }

    $customerDetailUrl = '/admin/customers/show?id='.$customerId;
    echo '<tr><td class="uk-table-link"><a class="uk-link-reset" href="'.e($customerDetailUrl).'"><strong>'.wenzel_truncated_tooltip_html((string)($c['name'] ?? '')).'</strong><div class="w-small w-muted">'.e($customerNumberLine).'</div></a></td><td>'.e($c['system_numbers'] ?? '—').'</td><td>'.e(trim(($c['zip'] ?? '').' '.($c['city'] ?? '')) ?: '—').'<div class="w-small w-muted">'.e(trim((string)($c['street'] ?? '')) ?: '—').'</div></td>'.$revenueCells.'<td>'.status_label($c['status'] ?? 'active').'</td><td><div class="w-table-actions"><a class="uk-button uk-button-default uk-button-small" href="'.e($customerDetailUrl).'">Details</a><a class="uk-button uk-button-default uk-button-small w-icon-button" href="/admin/customers/edit?id='.$customerId.'" title="Kunde bearbeiten" aria-label="Kunde bearbeiten"><span uk-icon="pencil"></span></a></div></td></tr>';
}
if (!$customers) {
    echo '<tr><td colspan="'.($customerRevenueOverviewVisible ? '6' : '5').'"><div class="w-empty">Keine Kunden gefunden.</div></td></tr>';
}
echo '</tbody></table></div>'.wenzel_admin_pagination_controls($pagination);
echo '<script>(function(){var form=document.getElementById("customerLiveSearchForm"),input=document.getElementById("customerLiveSearchInput"),status=document.getElementById("customerLiveSearchStatus"),zero=document.getElementById("customerZeroRevenueOnly"),sort=document.getElementById("customerLiveSearchSort"),direction=document.getElementById("customerLiveSearchDirection"),initial=document.getElementById("customerAlphabetInitial"),results=document.getElementById("customerLiveSearchResults"),feedback=document.getElementById("customerLiveSearchFeedback");if(!form||!input||!status||!results)return;var timer=null,controller=null;function clearAlphabet(){if(initial){initial.value="";}document.querySelectorAll(".w-customer-alpha a").forEach(function(link){link.classList.toggle("is-active",link.classList.contains("w-customer-alpha-all"));link.removeAttribute("aria-current");});var all=document.querySelector(".w-customer-alpha-all");if(all){all.setAttribute("aria-current","page");}}function run(push){if(timer){clearTimeout(timer);}timer=setTimeout(function(){var params=new URLSearchParams(new FormData(form));var url=form.action||window.location.pathname;var target=url+(params.toString()?"?"+params.toString():"");if(controller){controller.abort();}controller=new AbortController();feedback.textContent="Kunden werden gesucht …";results.style.opacity=".5";fetch(target,{headers:{"X-Requested-With":"XMLHttpRequest"},signal:controller.signal}).then(function(r){if(!r.ok)throw new Error("HTTP "+r.status);return r.text();}).then(function(html){var doc=new DOMParser().parseFromString(html,"text/html"),next=doc.getElementById("customerLiveSearchResults");if(!next)throw new Error("Suchergebnis fehlt");results.innerHTML=next.innerHTML;results.style.opacity="1";var count=results.querySelectorAll("tr").length;if(results.querySelector(".w-empty")){count=0;}feedback.textContent=count===1?"1 Kunde gefunden":count+" Kunden auf dieser Seite";if(push!==false){history.replaceState({customerSearch:true},"",target);}}).catch(function(err){if(err.name==="AbortError")return;results.style.opacity="1";feedback.textContent="Livesuche fehlgeschlagen. Bitte Suche mit Enter ausführen.";});},220);}input.addEventListener("input",function(){clearAlphabet();run(true);});status.addEventListener("change",function(){run(true);});if(zero){zero.addEventListener("change",function(){run(true);});}form.addEventListener("submit",function(e){e.preventDefault();if(input.value.trim()!==""){clearAlphabet();}run(true);});window.addEventListener("popstate",function(){var p=new URLSearchParams(location.search);input.value=p.get("q")||"";status.value=p.get("status")||"";if(zero)zero.checked=(p.get("zero_revenue_only")||"1")!=="0";if(initial)initial.value=p.get("initial")||"";if(sort)sort.value=p.get("sort")||"name";if(direction)direction.value=p.get("direction")||"asc";run(false);});})();</script>';
\page_end();
