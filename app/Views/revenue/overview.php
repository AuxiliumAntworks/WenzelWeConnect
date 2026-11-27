<?php
use App\Admin\Layout;
use App\Admin\Ui;
use App\Views\RevenueRenderer as R;
use App\Services\RevenueReportingService;

Layout::pageStart('Umsätze & Deckungsbeiträge', $scopeTitle . ' · getrennt nach Quelle und kumuliert.', $user, 'Controlling');
        // Reiter „Buchungen“ übernimmt Unternehmen/Konzern, Zeitraum und Quelle (Nutzerauftrag 20.11.2026).
        R::moduleNav('overview', $flash ?? [], ['period'=>'custom','from'=>(string)$range['from'],'to'=>(string)$range['to'],'source'=>(string)$source,
            'customer_id'=>(int)($customerId ?: $groupCustomerId),'group_customer_id'=>(int)$groupCustomerId]);
        R::filterForm($range, $source, $customerId, $groupCustomerId, $selectedCustomer, $availableYears);

        echo '<section class="wc-revenue-kpis">';
        R::kpi('Umsatz', R::money((float)$totals['revenue']), (int)$totals['booking_count'].' Buchungen', 'database');
        R::kpi('Kosten', R::money((float)$totals['costs']), 'Importierte Gesamtkosten', 'credit-card');
        R::kpi('Deckungsbeitrag', R::money((float)$totals['contribution_margin']), 'Absoluter DB', 'trending-up');
        R::kpi('Deckungsbeitrag %', R::percent($totals['contribution_margin_percent']), 'DB / Umsatz', 'tag');
        echo '</section>';

        if ((int)$totals['unmatched_count'] > 0 || (int)$totals['warning_count'] > 0) {
            echo '<div class="wc-revenue-quality">';
            if ((int)$totals['unmatched_count'] > 0) echo '<a href="/system/revenue/mappings">'.Ui::badge((int)$totals['unmatched_count'].' nicht zugeordnete Buchungen','warning','link').'</a>';
            if ((int)$totals['warning_count'] > 0) echo '<a href="/system/revenue/bookings?warnings=1">'.Ui::badge((int)$totals['warning_count'].' Datenwarnungen','danger','warning').'</a>';
            echo '</div>';
        }

        R::overviewCharts($byMonth, $byTeam, $range, $scopeTitle, (int)$totals['booking_count']);

        echo '<div class="uk-grid-column-medium uk-grid-row-medium uk-child-width-1-2@l uk-margin-top" uk-grid>';
        echo '<div class="uk-width-1-1">'.R::summaryTable('Quellenvergleich', $sourceComparison, static fn($r)=>(string)$r['group_key']==='total'?'Gesamt / kumuliert':RevenueReportingService::sourceLabel((string)$r['group_key'])).'</div>';
        echo '<div class="uk-width-1-1">'.R::summaryTable('Monatliche Entwicklung', $byMonth, static fn($r)=>date('m/Y', strtotime((string)$r['group_key']))).'</div>';

        if ($groupCustomerId > 0 || (!$customerId && !$groupCustomerId)) {
            echo '<div class="uk-width-1-1">'.R::summaryTable('Unternehmen', $byCustomer, static fn($r)=>(string)($r['group_label'] ?: 'Nicht zugeordnet'), 'customer').'</div>';
        }
        echo '<div class="uk-width-1-1">'.R::summaryTable('Teams', array_slice($byTeam,0,100), static fn($r)=>(string)$r['group_key']).'</div>';
        echo '<div class="uk-width-1-1"><a class="wc-button wc-button--primary" href="'.\e(R::bookingsUrl($filters)).'"><span uk-icon="list"></span><span>Alle Buchungen öffnen</span></a></div>';
        echo '</div>';
        Layout::pageEnd();
        
    