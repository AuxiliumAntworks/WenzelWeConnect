<?php
use App\Admin\Layout;
use App\Admin\Ui;
use App\Views\RevenueRenderer as R;
use App\Services\RevenueReportingService;

Layout::pageStart('Umsatzprüfung gegen Importdatei', 'Bestehende Umsätze im Zeitraum gegen Datei unter /import/import_adressen prüfen.', $user, 'Controlling');
        R::moduleNav('check', $flash ?? []);

        echo '<form class="wc-revenue-filter" method="get"><div class="wc-revenue-filter__grid">';
        echo R::input('from', 'Von', $from, 'date');
        echo R::input('to', 'Bis', $to, 'date');
        echo '<div class="wc-field"><label class="wc-field__label" for="rev-file">Datei</label><select class="wc-select" id="rev-file" name="file">';
        foreach ($files as $file) {
            $base = basename($file);
            $label = $base . ' · ' . number_format((float)filesize($file) / 1024 / 1024, 1, ',', '.') . ' MB · ' . date('d.m.Y H:i', (int)filemtime($file));
            echo '<option value="'.\e($base).'"'.($file === $selectedFile ? ' selected' : '').'>'.\e($label).'</option>';
        }
        echo '</select></div></div><div class="wc-revenue-filter__actions"><button class="wc-button wc-button--primary"><span uk-icon="search"></span><span>Prüfen</span></button></div></form>';

        echo '<div class="wc-card uk-margin-top"><h3>Prüfgrundlage</h3><dl class="uk-description-list">';
        echo '<dt>Importverzeichnis</dt><dd><code>'.\e($directory).'</code></dd>';
        echo '<dt>Ausgewählte Datei</dt><dd>'.($selectedFile !== '' ? '<code>'.\e(basename($selectedFile)).'</code>' : '—').'</dd>';
        echo '<dt>Datei gelesen</dt><dd>'.number_format((int)($fileResult['read'] ?? 0), 0, ',', '.').' Zeilen · '.number_format((int)($fileResult['skipped'] ?? 0), 0, ',', '.').' außerhalb Zeitraum · '.number_format((int)($fileResult['malformed'] ?? 0), 0, ',', '.').' nicht lesbar</dd>';
        echo '</dl></div>';

        if (!empty($fileResult['error'])) {
            echo Ui::alert((string)$fileResult['error'], 'warning', 'Datei konnte nicht vollständig geprüft werden');
        }

        $dbTotal = \App\Services\RevenueFileComparisonService::sumRevenueCheckBuckets($dbRows);
        $fileTotal = (array)($fileResult['total'] ?? \App\Services\RevenueFileComparisonService::emptyRevenueCheckBucket());
        echo '<section class="wc-revenue-kpis uk-margin-top">';
        R::kpi('DB Umsatz', R::money((float)$dbTotal['revenue']), number_format((int)$dbTotal['count'],0,',','.').' Buchungen', 'database');
        R::kpi('Datei Umsatz', R::money((float)$fileTotal['revenue']), number_format((int)$fileTotal['count'],0,',','.').' Zeilen', 'upload');
        R::kpi('Differenz Umsatz', R::money((float)$dbTotal['revenue'] - (float)$fileTotal['revenue']), 'DB minus Datei', 'search');
        R::kpi('Differenz DB', R::money((float)$dbTotal['margin'] - (float)$fileTotal['margin']), 'DB minus Datei', 'trending-up');
        echo '</section>';

        echo '<div class="wc-table-wrap uk-margin-top"><table class="uk-table uk-table-small uk-table-divider uk-table-middle wc-table"><thead><tr><th>Monat</th><th class="uk-text-right">DB Anzahl</th><th class="uk-text-right">Datei Anzahl</th><th class="uk-text-right">DB Umsatz</th><th class="uk-text-right">Datei Umsatz</th><th class="uk-text-right">Diff Umsatz</th><th class="uk-text-right">DB Kosten</th><th class="uk-text-right">Datei Kosten</th><th class="uk-text-right">DB</th><th class="uk-text-right">Datei DB</th><th class="uk-text-right">Diff DB</th></tr></thead><tbody>';
        foreach ($months as $month) {
            $db = $dbRows[$month] ?? \App\Services\RevenueFileComparisonService::emptyRevenueCheckBucket();
            $file = $fileRows[$month] ?? \App\Services\RevenueFileComparisonService::emptyRevenueCheckBucket();
            $diffRevenue = (float)$db['revenue'] - (float)$file['revenue'];
            $diffMargin = (float)$db['margin'] - (float)$file['margin'];
            $class = (abs($diffRevenue) >= 0.01 || abs($diffMargin) >= 0.01 || (int)$db['count'] !== (int)$file['count']) ? ' uk-text-danger' : '';
            echo '<tr><td><strong>'.\e(date('m/Y', strtotime($month.'-01'))).'</strong></td>';
            echo '<td class="uk-text-right">'.number_format((int)$db['count'],0,',','.').'</td><td class="uk-text-right">'.number_format((int)$file['count'],0,',','.').'</td>';
            echo '<td class="uk-text-right">'.R::money((float)$db['revenue']).'</td><td class="uk-text-right">'.R::money((float)$file['revenue']).'</td><td class="uk-text-right'.$class.'">'.R::money($diffRevenue).'</td>';
            echo '<td class="uk-text-right">'.R::money((float)$db['costs']).'</td><td class="uk-text-right">'.R::money((float)$file['costs']).'</td>';
            echo '<td class="uk-text-right">'.R::money((float)$db['margin']).'</td><td class="uk-text-right">'.R::money((float)$file['margin']).'</td><td class="uk-text-right'.$class.'">'.R::money($diffMargin).'</td></tr>';
        }
        if (!$months) { echo '<tr><td colspan="11">'.Ui::emptyState('Keine prüfbaren Umsatzdaten gefunden', 'Zeitraum oder Datei prüfen.', 'database').'</td></tr>'; }
        echo '</tbody></table></div>';
        Layout::pageEnd();
        
    