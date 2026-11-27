<?php
declare(strict_types=1);
use App\Admin\Layout;
use App\Auth\Auth;
use App\Services\RevenueReportingService;

// Umsatz-Reiter der Kunden-Detailseite. Paket B-II-b Kundenansichten, Teilpaket 6 (26.11.2026): Bestands- und
// Mandantenweg verwenden dieselbe Darstellung (bisheriger Bestandsumfang). Im Mandantenweg ein Block je Währung
// (Entscheidung U1); bei einer Währung entspricht die Darstellung dem Bestandsweg. Erwartet die Variablen aus
// CustomerDetailSections::revenue(), $id und $offerContext.
$revenueTenantQuery = $offerContext !== null ? ['tenant'=>(int)$offerContext['tenant']] : [];
$revPercent = static fn(mixed $value): string => $value === null || $value === '' ? '—' : number_format((float)$value, 2, ',', '.') . ' %';
$companyRevenueUrl = '/system/revenue?'.http_build_query(['period'=>'custom','from'=>$customerRevenueRange['from'],'to'=>$customerRevenueRange['to'],'customer_id'=>$id]);
$groupRevenueUrl = '/system/revenue?'.http_build_query(['period'=>'custom','from'=>$customerRevenueRange['from'],'to'=>$customerRevenueRange['to'],'group_customer_id'=>$id]);
$bookingsRevenueUrl = '/system/revenue/bookings?'.http_build_query(['period'=>'custom','from'=>$customerRevenueRange['from'],'to'=>$customerRevenueRange['to'],'customer_id'=>$id]);
$revenueExternalManageLink = Auth::can('revenue.manage') ? '<a class="uk-button uk-button-default uk-button-small" href="/system/revenue/customer-mappings?customer_id='.(int)$id.'"><span uk-icon="link"></span> Externe Nummern</a>' : '';
// „Umsätze einlesen“ (Nutzerentscheidung 20.11.2026): Button in der Aktionsleiste, Stand unter dem Titel.
$translogicaReadButton = '';
$translogicaReadForm = '';
$translogicaReadStatus = '';
if (is_array($customerTranslogicaRead ?? null) && Auth::can('revenue.manage')) {
    $translogicaReadPending = !empty($customerTranslogicaRead['pending']);
    $translogicaReadButton = '<button type="submit" form="customer-translogica-read" class="uk-button uk-button-default uk-button-small" title="Aufträge dieses Unternehmens ab 2022 aus Translogica einlesen (alle TL-Nummern, alle Mandanten)" aria-label="Umsätze aus Translogica einlesen"'.($translogicaReadPending ? ' disabled' : '').'><span uk-icon="refresh"></span> Umsätze einlesen</button>';
    $translogicaReadForm = '<form id="customer-translogica-read" method="post" action="/system/revenue/translogica-read" hidden>'.csrf_field().'<input type="hidden" name="customer_id" value="'.(int)$id.'"></form>';
    $translogicaReadParts = [];
    if (!empty($customerTranslogicaRead['last'])) { $translogicaReadParts[] = 'Translogica zuletzt eingelesen: '.date('d.m.Y H:i', strtotime((string)$customerTranslogicaRead['last'])); }
    if ($translogicaReadPending) { $translogicaReadParts[] = 'Einlesen läuft …'; }
    elseif (!empty($customerTranslogicaRead['failed'])) { $translogicaReadParts[] = 'Letztes Einlesen fehlgeschlagen'; }
    if ($translogicaReadParts) { $translogicaReadStatus = '<div class="w-small w-muted">'.e(implode(' · ', $translogicaReadParts)).'</div>'; }
}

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
// Inhaltsversion statt fester Nummer, damit die geänderte Diagrammdatei sicher neu geladen wird.
$revenueChartsFile = dirname(__DIR__, 3).'/public/assets/admin/revenue-charts.js';
$revenueChartsVersion = is_file($revenueChartsFile) ? substr((string)hash_file('sha256', $revenueChartsFile), 0, 12) : '1385';
$revenueJsonFlags = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT;
$revenueBlocks = $customerRevenueBlocks ?: [['currency'=>null,'totals'=>$customerRevenueTotals,'by_source'=>$customerRevenueBySource,'by_address'=>$customerRevenueByAddress,'by_month'=>$customerRevenueByMonth,'by_team'=>$customerRevenueByTeam,'group_totals'=>$customerGroupRevenueTotals]];
$revenueMultiCurrency = count($revenueBlocks) > 1;

echo '<div id="customer-tab-panel-revenue" class="uk-card uk-card-default uk-card-body w-card w-tab-panel" data-customer-tab-panel="revenue" role="tabpanel" aria-labelledby="customer-tab-button-revenue" hidden>';
echo '<div class="wc-revenue-panel-header"><div><h3 class="uk-margin-remove">Umsätze & Deckungsbeiträge</h3><div class="w-small w-muted">'.e($customerRevenuePeriodSentence).' · Shipping.net und Translogica getrennt sowie kumuliert.'.($revenueMultiCurrency ? ' Währungen getrennt ausgewiesen.' : '').'</div>'.$translogicaReadStatus.'</div><div class="wc-revenue-panel-actions"><a class="uk-button uk-button-default uk-button-small" href="'.e($companyRevenueUrl).'"><span uk-icon="database"></span> Unternehmensauswertung</a><a class="uk-button uk-button-default uk-button-small" href="'.e($groupRevenueUrl).'"><span uk-icon="users"></span> Konzernauswertung</a><a class="uk-button w-primary uk-button-small" href="'.e($bookingsRevenueUrl).'"><span uk-icon="list"></span> Buchungen</a>'.$revenueExternalManageLink.$translogicaReadButton.'</div></div>'.$translogicaReadForm;
echo '<div class="wc-revenue-year-filter uk-margin-top" aria-label="Umsatzzeitraum auswählen"><span class="wc-revenue-year-filter__label">Zeitraum</span><div class="wc-revenue-year-filter__buttons">';
$totalActive = $customerRevenueIsTotal;
$totalUrl = '/system/customers/show?'.http_build_query(['id'=>$id]+$revenueTenantQuery+['revenue_year'=>'all']).'#customer-tab-revenue';
echo '<a class="wc-revenue-year-button'.($totalActive?' is-active':'').'" href="'.e($totalUrl).'"'.($totalActive?' aria-current="page"':'').'>Gesamt</a>';
foreach ($customerRevenueYears as $revenueYearOption) {
    $yearActive = !$customerRevenueIsTotal && (int)$revenueYearOption === (int)$customerRevenueYear;
    $yearUrl = '/system/customers/show?'.http_build_query(['id'=>$id]+$revenueTenantQuery+['revenue_year'=>(int)$revenueYearOption]).'#customer-tab-revenue';
    echo '<a class="wc-revenue-year-button'.($yearActive?' is-active':'').'" href="'.e($yearUrl).'"'.($yearActive?' aria-current="page"':'').'>'.(int)$revenueYearOption.'</a>';
}
echo '</div></div>';

foreach ($revenueBlocks as $revenueBlockIndex => $revenueBlock) {
    $revenueCurrency = $revenueBlock['currency'] === null ? null : (string)$revenueBlock['currency'];
    $revenueCurrencyCode = $revenueCurrency ?? 'EUR';
    $revenueCurrencySymbol = $revenueCurrencyCode === 'EUR' ? '€' : $revenueCurrencyCode;
    $revMoney = static fn(float $value): string => number_format($value, 2, ',', '.') . ' ' . $revenueCurrencySymbol;
    $blockSuffix = $revenueBlockIndex === 0 ? '' : '-'.$revenueBlockIndex;
    $blockTotals = (array)$revenueBlock['totals'];
    $blockGroupTotals = (array)$revenueBlock['group_totals'];
    $blockBySource = (array)$revenueBlock['by_source'];
    $blockByAddress = (array)$revenueBlock['by_address'];
    $blockByMonth = (array)$revenueBlock['by_month'];
    $companyRevenue = (float)($blockTotals['revenue'] ?? 0);
    $companyMargin = (float)($blockTotals['contribution_margin'] ?? 0);
    $companyMarginPercent = $companyRevenue != 0.0 ? $companyMargin / $companyRevenue * 100 : null;
    $groupRevenue = (float)($blockGroupTotals['revenue'] ?? 0);
    $groupMargin = (float)($blockGroupTotals['contribution_margin'] ?? 0);
    $groupMarginPercent = $groupRevenue != 0.0 ? $groupMargin / $groupRevenue * 100 : null;

    $customerChartSeries = RevenueReportingService::adaptiveChartSeries(
        $blockByMonth,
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
        'currency'=>$revenueCurrencyCode,
        'granularity'=>$customerChartSeries['granularity'] ?? 'month',
    ];

    $teamRowsPositive = [];
    $teamRowsNonPositive = false;
    foreach ((array)$revenueBlock['by_team'] as $teamRow) {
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
    $teamPieChart = ['items'=>$teamPieItems,'currency'=>$revenueCurrencyCode];
    $lineChartJson = json_encode($revenueLineChart, $revenueJsonFlags) ?: '{}';
    $pieChartJson = json_encode($teamPieChart, $revenueJsonFlags) ?: '{}';
    $lineChartId = 'customerRevenueLineChart'.($revenueBlockIndex === 0 ? '' : $revenueBlockIndex);
    $pieChartId = 'customerRevenueTeamChart'.($revenueBlockIndex === 0 ? '' : $revenueBlockIndex);

    if ($revenueMultiCurrency) {
        echo '<h4 class="uk-margin-medium-top uk-margin-remove-bottom">Währung '.e($revenueCurrencyCode).'</h4>';
    }
    echo '<div class="wc-revenue-kpis uk-margin-top"><article class="wc-revenue-kpi"><span class="wc-revenue-kpi__icon" uk-icon="database"></span><div><span>Umsatz Unternehmen</span><strong>'.$revMoney($companyRevenue).'</strong><small>'.(int)($blockTotals['booking_count'] ?? 0).' Buchungen</small></div></article><article class="wc-revenue-kpi"><span class="wc-revenue-kpi__icon" uk-icon="trending-up"></span><div><span>DB Unternehmen</span><strong>'.$revPercent($companyMarginPercent).'</strong><small>'.$revMoney($companyMargin).'</small></div></article><article class="wc-revenue-kpi"><span class="wc-revenue-kpi__icon" uk-icon="users"></span><div><span>Umsatz Konzern</span><strong>'.$revMoney($groupRevenue).'</strong><small>'.(int)($blockGroupTotals['booking_count'] ?? 0).' Buchungen</small></div></article><article class="wc-revenue-kpi"><span class="wc-revenue-kpi__icon" uk-icon="tag"></span><div><span>DB Konzern</span><strong>'.$revPercent($groupMarginPercent).'</strong><small>'.$revMoney($groupMargin).'</small></div></article></div>';
    echo '<div class="wc-revenue-chart-grid uk-margin-top"><section class="wc-card wc-chart-card" aria-labelledby="customer-revenue-line-title'.$blockSuffix.'"><div class="wc-chart-card__header"><div><h4 id="customer-revenue-line-title'.$blockSuffix.'">Umsatz und Deckungsbeitrag · '.e($customerRevenuePeriodLabel).'</h4><p>'.e($customerChartGranularityLabel).' Entwicklung des ausgewählten Unternehmens.</p></div></div>';
    if ($blockByMonth) {
        echo '<div class="wc-chart-host" data-wc-chart="line" data-chart-config="'.$lineChartId.'"></div><script type="application/json" id="'.$lineChartId.'">'.$lineChartJson.'</script>';
    } else {
        echo '<div class="wc-chart-empty">Für '.e($customerRevenuePeriodSentence).' sind keine Monatswerte vorhanden.</div>';
    }
    echo '</section><section class="wc-card wc-chart-card" aria-labelledby="customer-revenue-team-title'.$blockSuffix.'"><div class="wc-chart-card__header"><div><h4 id="customer-revenue-team-title'.$blockSuffix.'">Umsatz nach Teams · '.e($customerRevenuePeriodLabel).'</h4><p>Anteil der Teams am positiven Nettoumsatz des Unternehmens.</p></div></div>';
    if ($teamPieItems) {
        echo '<div class="wc-chart-host" data-wc-chart="pie" data-chart-config="'.$pieChartId.'"></div><script type="application/json" id="'.$pieChartId.'">'.$pieChartJson.'</script>';
        if ($teamRowsNonPositive) { echo '<div class="wc-chart-note">Teams mit negativem Nettoumsatz werden im Anteilsdiagramm nicht dargestellt.</div>'; }
    } else {
        echo '<div class="wc-chart-empty">Für '.e($customerRevenuePeriodSentence).' sind keine positiven Teamumsätze vorhanden.</div>';
    }
    echo '</section></div>'.($revenueBlockIndex === 0 ? '<script src="/assets/admin/revenue-charts.js?v='.e($revenueChartsVersion).'" defer></script>' : '');
    echo '<div class="uk-grid-small uk-child-width-1-2@l uk-margin-top" uk-grid><div><div class="wc-card"><h4>Quellenvergleich · '.e($customerRevenuePeriodLabel).'</h4><div class="wc-table-wrap"><table class="uk-table uk-table-small uk-table-divider"><thead><tr><th>Quelle</th><th class="uk-text-right">Umsatz</th><th class="uk-text-right">Kosten</th><th class="uk-text-right">DB</th><th class="uk-text-right">DB %</th></tr></thead><tbody>';
    foreach ($blockBySource as $revRow) {
        echo '<tr><td><strong>'.e(RevenueReportingService::sourceLabel((string)$revRow['group_key'])).'</strong></td><td class="uk-text-right">'.$revMoney((float)$revRow['revenue']).'</td><td class="uk-text-right">'.$revMoney((float)$revRow['costs']).'</td><td class="uk-text-right"><strong>'.$revMoney((float)$revRow['contribution_margin']).'</strong></td><td class="uk-text-right">'.$revPercent($revRow['contribution_margin_percent']).'</td></tr>';
    }
    if ($blockBySource) {
        echo '<tr class="wc-revenue-total-row"><td><strong>Gesamt / kumuliert</strong></td><td class="uk-text-right"><strong>'.$revMoney($companyRevenue).'</strong></td><td class="uk-text-right"><strong>'.$revMoney((float)($blockTotals['costs'] ?? 0)).'</strong></td><td class="uk-text-right"><strong>'.$revMoney($companyMargin).'</strong></td><td class="uk-text-right"><strong>'.$revPercent($companyMarginPercent).'</strong></td></tr>';
    } else {
        echo '<tr><td colspan="5" class="w-muted">Für '.e($customerRevenuePeriodSentence).' sind keine Umsätze für dieses Unternehmen vorhanden.</td></tr>';
    }
    echo '</tbody></table></div></div></div>';
    // Externe Kundennummern sind währungsunabhängig und stehen nur im ersten Block.
    if ($revenueBlockIndex === 0) {
        echo '<div><div class="wc-card"><h4>Externe Kundennummern</h4><div class="wc-table-wrap"><table class="uk-table uk-table-small uk-table-divider"><thead><tr><th>Quelle</th><th>Kundennummer</th><th>Adresse</th></tr></thead><tbody>';
        foreach ($customerExternalIds as $extRow) {
            $addressLabel = trim((string)($extRow['address_label'] ?: $extRow['address_name'] ?: ''));
            if ($addressLabel === '') { $addressLabel = 'Hauptadresse'; }
            $addressMeta = trim((string)($extRow['address_street'] ?? '').' '.(string)($extRow['address_zip'] ?? '').' '.(string)($extRow['address_city'] ?? ''));
            $externalCustomerNumber = trim((string)($extRow['source_customer_number'] ?? ''));
            $isShippingnetExternal = (string)($extRow['source'] ?? '') === 'shippingnet';
            echo '<tr><td>'.e(RevenueReportingService::sourceLabel((string)$extRow['source'])).'</td><td>'.($externalCustomerNumber !== ''?'<code>'.e($externalCustomerNumber).'</code>'.($isShippingnetExternal?'<div class="w-small w-muted">Primärschlüssel Umsatz</div>':''):'—').'</td><td><strong>'.e($addressLabel).'</strong>'.($addressMeta !== '' ? '<div class="w-small w-muted">'.e($addressMeta).'</div>' : '').'</td></tr>';
        }
        if (!$customerExternalIds) { echo '<tr><td colspan="3" class="w-muted">Noch keine Shipping.net- oder Translogica-Kundennummer zugeordnet.</td></tr>'; }
        echo '</tbody></table></div></div></div>';
    }
    echo '</div>';
    echo '<div class="wc-card uk-margin-top"><h4>Adressen und externe Nummern · '.e($customerRevenuePeriodLabel).'</h4><div class="wc-table-wrap"><table class="uk-table uk-table-small uk-table-divider"><thead><tr><th>Adresse / Quelle</th><th class="uk-text-right">Buchungen</th><th class="uk-text-right">Umsatz</th><th class="uk-text-right">Kosten</th><th class="uk-text-right">DB</th><th class="uk-text-right">DB %</th></tr></thead><tbody>';
    foreach ($blockByAddress as $revRow) {
        $rowRevenue = (float)$revRow['revenue'];
        $rowMargin = (float)$revRow['contribution_margin'];
        $rowSource = (string)($revRow['source'] ?? '');
        $rowExternalNumber = in_array($rowSource, ['shippingnet','translogica'], true) ? (string)($revRow['source_customer_number'] ?? '') : (string)($revRow['external_address_id'] ?? '');
        $rowExternalLabel = $rowSource === 'shippingnet' ? 'SN-Kundennr.' : ($rowSource === 'translogica' ? 'TL-Kundennr.' : 'Adressnr.');
        echo '<tr><td><strong>'.e((string)($revRow['group_label'] ?: 'Hauptadresse')).'</strong><div class="w-small w-muted">'.e(RevenueReportingService::sourceLabel($rowSource)).($rowExternalNumber !== ''?' · '.e($rowExternalLabel).' <code>'.e($rowExternalNumber).'</code>':'').'</div></td><td class="uk-text-right">'.(int)$revRow['booking_count'].'</td><td class="uk-text-right">'.$revMoney($rowRevenue).'</td><td class="uk-text-right">'.$revMoney((float)$revRow['costs']).'</td><td class="uk-text-right"><strong>'.$revMoney($rowMargin).'</strong></td><td class="uk-text-right">'.$revPercent($rowRevenue != 0.0 ? $rowMargin / $rowRevenue * 100 : null).'</td></tr>';
    }
    if (!$blockByAddress) { echo '<tr><td colspan="6" class="w-muted">Für '.e($customerRevenuePeriodSentence).' sind keine Adressumsätze vorhanden.</td></tr>'; }
    echo '</tbody></table></div></div>';
}
echo '</div>';
