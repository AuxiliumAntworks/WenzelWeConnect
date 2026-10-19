<?php
declare(strict_types=1);

namespace App\Views;

final class DashboardReferenceRenderer
{
    public static function fuelPrice(mixed $value): string {
        $number = is_numeric($value) ? (float)$value : \App\Services\DashboardFuelPriceService::parseNumber((string)$value);
        return number_format($number, 3, ',', '.') . ' EUR';
    }

    public static function fuelTable(array $fuelData, bool $canRefresh = false, string $refreshHref = '/system?fuel_refresh=1#treibstoffpreise', int $maxRows = 5, bool $showDetailLink = true): void {
        $rows = is_array($fuelData['rows'] ?? null) ? $fuelData['rows'] : [];
        $sourceUrl = (string)($fuelData['source_url'] ?? 'https://www.bmwet.gv.at/Themen/Energie/kosten.html');
        $fetchedAt = trim((string)($fuelData['fetched_at'] ?? ''));
        $isStale = !empty($fuelData['is_stale']);
        $error = trim((string)($fuelData['error'] ?? ''));

        echo '<div class="uk-margin-large-top" id="treibstoffpreise">';
        echo '<div class="w-section-head"><div><h2 class="uk-margin-remove">Treibstoffpreise aktuell</h2><div class="w-muted">BMWET-Daten · <span class="w-dashboard-fuel-history-label">letzte 5 Wochen auf dem Dashboard</span><span class="w-dashboard-fuel-current-label">aktueller Eintrag</span></div></div><div class="w-actions">';
        if ($canRefresh) {
            echo '<a class="uk-button uk-button-default uk-button-small" href="'.e($refreshHref).'"><span uk-icon="refresh"></span> Aktualisieren</a>';
        }
        if ($showDetailLink) {
            echo '<a class="uk-button uk-button-default uk-button-small" href="/system/tools/fuel-table"><span uk-icon="table"></span> Alle Treibstoffpreise</a>';
        }
        echo '<a class="uk-button uk-button-default uk-button-small" href="'.e($sourceUrl).'" target="_blank" rel="noopener"><span uk-icon="link"></span> Quelle</a>';
        echo '</div></div>';
        echo '<div class="uk-card uk-card-default w-card w-table-card">';
        if ($error !== '') {
            echo '<div class="uk-alert-warning uk-margin-remove-bottom" uk-alert><strong>Hinweis:</strong> '.e($error).($rows ? '<br>Es werden die zuletzt gespeicherten Werte angezeigt.' : '').'</div>';
        }
        if (!$rows) {
            echo '<div class="w-empty">Noch keine Treibstoffpreise im Cache vorhanden.</div></div></div>';
            return;
        }
        $meta = [];
        if ($fetchedAt !== '') { $meta[] = 'Zuletzt eingelesen: '.date('d.m.Y H:i', strtotime($fetchedAt) ?: time()).' Uhr'; }
        $meta[] = $isStale ? 'Cache älter als 1 Stunde / Fallback' : 'Cache aktuell';
        echo '<div class="uk-card-header"><div class="w-small w-muted">'.e(implode(' · ', $meta)).'</div></div>';
        echo '<div class="w-table-wrap"><table class="uk-table uk-table-divider uk-table-small uk-table-middle w-dashboard-fuel-table"><thead><tr><th>Stichtag</th><th class="uk-text-right">Diesel</th><th class="uk-text-right">Eurosuper 95</th><th class="uk-text-right">Super Plus</th><th class="uk-text-right">Heizöl EL <br><span class="w-small w-muted">ab 2.000 Liter</span></th><th class="uk-text-right">Heizöl EL <br><span class="w-small w-muted">Tankstelle</span></th></tr></thead><tbody>';
        $count = 0;
        foreach ($rows as $row) {
            if ($maxRows > 0 && $count++ >= $maxRows) { break; }
            echo '<tr><td><strong class="uk-text-nowrap">'.e((string)($row['date'] ?? '')).'</strong></td><td class="uk-text-right"><span class="uk-text-nowrap">'.e(\App\Views\DashboardReferenceRenderer::fuelPrice($row['diesel'] ?? 0)).'</span></td><td class="uk-text-right"><span class="uk-text-nowrap">'.e(\App\Views\DashboardReferenceRenderer::fuelPrice($row['eurosuper'] ?? 0)).'</span></td><td class="uk-text-right"><span class="uk-text-nowrap">'.e(\App\Views\DashboardReferenceRenderer::fuelPrice($row['super_plus'] ?? 0)).'</span></td><td class="uk-text-right"><span class="uk-text-nowrap">'.e(\App\Views\DashboardReferenceRenderer::fuelPrice($row['heating_oil_2000'] ?? 0)).'</span></td><td class="uk-text-right"><span class="uk-text-nowrap">'.e(\App\Views\DashboardReferenceRenderer::fuelPrice($row['heating_oil_station'] ?? 0)).'</span></td></tr>';
        }
        echo '</tbody></table></div>';
        echo '<div class="uk-card-footer w-small w-muted">Quelle: Bundesministerium für Wirtschaft, Energie und Tourismus · Werte werden serverseitig gecacht und frühestens nach 60 Minuten erneut eingelesen.</div>';
        echo '</div></div>';
    }

    public static function exchangeRate(mixed $value, int $decimals = 4): string {
        $number = is_numeric($value) ? (float)$value : \App\Services\DashboardExchangeRateService::decimal($value);
        if ($number <= 0) { return '—'; }
        return number_format($number, $decimals, ',', '.');
    }

    public static function usdCard(array $rateData, bool $canRefresh = false, string $refreshHref = '/system?fx_refresh=1#dollarkurs-eur'): void {
        $rate = is_array($rateData['rate'] ?? null) ? $rateData['rate'] : [];
        $sourceUrl = (string)($rateData['source_url'] ?? 'https://www.ecb.europa.eu/stats/eurofxref/eurofxref-daily.xml');
        $fetchedAt = trim((string)($rateData['fetched_at'] ?? ''));
        $isStale = !empty($rateData['is_stale']);
        $error = trim((string)($rateData['error'] ?? ''));
        $date = trim((string)($rate['date'] ?? ''));
        $eurToUsd = $rate['eur_to_usd'] ?? null;
        $usdToEur = $rate['usd_to_eur'] ?? null;
        $dateLabel = $date !== '' ? date('d.m.Y', strtotime($date) ?: time()) : '—';
        $fetchedLabel = $fetchedAt !== '' ? date('d.m.Y H:i', strtotime($fetchedAt) ?: time()).' Uhr' : '—';

        echo '<div class="uk-card uk-card-default uk-card-body w-card w-dashboard-fx-card" id="dollarkurs-eur">';
        echo '<div class="uk-flex uk-flex-between uk-flex-top uk-flex-wrap" style="gap:10px"><div><div class="w-kpi-label">Dollarkurs</div><h2 class="uk-margin-remove">EUR / USD</h2><div class="w-small w-muted"><strong>Quelle:</strong> Europäische Zentralbank (EZB) · <strong>Info vom:</strong> '.e($dateLabel).'</div></div><div class="w-actions">';
        if ($canRefresh) {
            echo '<a class="uk-button uk-button-default uk-button-small" href="'.e($refreshHref).'"><span uk-icon="refresh"></span> Aktualisieren</a>';
        }
        echo '<a class="uk-button uk-button-default uk-button-small" href="'.e($sourceUrl).'" target="_blank" rel="noopener"><span uk-icon="link"></span> Quelle</a>';
        echo '</div></div>';
        if ($error !== '') {
            echo '<div class="uk-alert-warning uk-margin-small-top uk-margin-remove-bottom" uk-alert><strong>Hinweis:</strong> '.e($error).($rate ? '<br>Es wird der zuletzt gespeicherte Kurs angezeigt.' : '').'</div>';
        }
        if (!$rate) {
            echo '<div class="w-empty uk-margin-small-top">Noch kein Dollarkurs im Cache vorhanden.</div></div>';
            return;
        }
        echo '<div class="uk-grid-small uk-child-width-1-2@m uk-margin-top" uk-grid>';
        echo '<div><div class="w-soft uk-padding-small"><div class="w-small w-muted">1 EUR entspricht</div><div class="w-kpi-value">'.e(\App\Views\DashboardReferenceRenderer::exchangeRate($eurToUsd, 4)).' USD</div></div></div>';
        echo '<div><div class="w-soft uk-padding-small"><div class="w-small w-muted">1 USD entspricht</div><div class="w-kpi-value">'.e(\App\Views\DashboardReferenceRenderer::exchangeRate($usdToEur, 4)).' EUR</div></div></div>';
        echo '</div>';
        $meta = [];
        $meta[] = 'Quelle: Europäische Zentralbank (EZB)';
        $meta[] = 'Info vom: '.$dateLabel;
        $meta[] = 'Zuletzt eingelesen: '.$fetchedLabel;
        $meta[] = $isStale ? 'Fallback aus Cache' : 'Cache aktuell';
        echo '<div class="w-small w-muted uk-margin-small-top"><strong>Nachweis:</strong> '.e(implode(' · ', $meta)).'</div>';
        echo '</div>';
    }

    public static function exchangeTools(array $rateData, bool $canRefresh = false): void {
        $data = is_array($rateData['data'] ?? null) ? $rateData['data'] : [];
        $rates = is_array($data['rates'] ?? null) ? $data['rates'] : [];
        $sourceUrl = (string)($rateData['source_url'] ?? 'https://www.ecb.europa.eu/stats/eurofxref/eurofxref-daily.xml');
        $fetchedAt = trim((string)($rateData['fetched_at'] ?? ''));
        $error = trim((string)($rateData['error'] ?? ''));
        $isStale = !empty($rateData['is_stale']);
        $date = trim((string)($data['date'] ?? ''));
        $dateLabel = $date !== '' ? date('d.m.Y', strtotime($date) ?: time()) : '—';
        $fetchedLabel = $fetchedAt !== '' ? date('d.m.Y H:i', strtotime($fetchedAt) ?: time()).' Uhr' : '—';

        echo '<div class="w-actionbar"><div><h2 class="w-card-title">EZB-Referenzkurse</h2><p class="w-card-subtitle">Basiswährung EUR · Stichtag '.e($dateLabel).' · serverseitig für sechs Stunden zwischengespeichert.</p></div><div class="w-actions">';
        if ($canRefresh) { echo '<a class="uk-button uk-button-default" href="/system/tools/exchange-rates?refresh=1"><span uk-icon="refresh"></span> Aktualisieren</a>'; }
        echo '<a class="uk-button uk-button-default" href="'.e($sourceUrl).'" target="_blank" rel="noopener"><span uk-icon="link"></span> EZB-Quelle</a></div></div>';
        if ($error !== '') { echo '<div class="uk-alert-warning" uk-alert><strong>Hinweis:</strong> '.e($error).($rates ? '<br>Es werden die zuletzt gespeicherten Kurse angezeigt.' : '').'</div>'; }
        if (!$rates) { echo '<div class="w-empty">Noch keine Wechselkurse im Cache vorhanden.</div>'; return; }

        $preferred = ['USD'=>'US-Dollar', 'CHF'=>'Schweizer Franken', 'GBP'=>'Britisches Pfund', 'PLN'=>'Polnischer Złoty'];
        echo '<div class="uk-grid-small uk-child-width-1-2@s uk-child-width-1-4@l" uk-grid>';
        foreach ($preferred as $code=>$label) {
            $rate = (float)($rates[$code] ?? 0);
            echo '<div><div class="uk-card uk-card-default uk-card-body w-card"><div class="w-kpi-label">1 EUR in '.e($label).'</div><div class="w-kpi-value">'.e(\App\Views\DashboardReferenceRenderer::exchangeRate($rate, 4)).' '.e($code).'</div><div class="w-small w-muted">1 '.e($code).' = '.e($rate > 0 ? \App\Views\DashboardReferenceRenderer::exchangeRate(1 / $rate, 4) : '—').' EUR</div></div></div>';
        }
        echo '</div>';

        echo '<div class="uk-grid-large uk-child-width-1-2@l uk-margin-large-top" uk-grid><div><div class="uk-card uk-card-default uk-card-body w-card"><h3 class="w-card-title">Währungsrechner</h3><p class="w-card-subtitle">Umrechnung mit den angezeigten EZB-Referenzkursen.</p><div class="uk-grid-small" uk-grid>';
        echo '<div class="uk-width-1-1"><label>Betrag</label><input class="uk-input" id="wCurrencyAmount" type="number" min="0" step="0.01" value="1"></div>';
        echo '<div class="uk-width-1-2@s"><label>Von</label><select class="uk-select" id="wCurrencyFrom">';
        foreach ($rates as $code=>$rate) { echo '<option value="'.e((string)$code).'"'.selected($code, 'EUR').'>'.e((string)$code).'</option>'; }
        echo '</select></div><div class="uk-width-1-2@s"><label>Nach</label><select class="uk-select" id="wCurrencyTo">';
        foreach ($rates as $code=>$rate) { echo '<option value="'.e((string)$code).'"'.selected($code, 'USD').'>'.e((string)$code).'</option>'; }
        echo '</select></div></div><div class="w-soft uk-padding-small uk-margin-top"><div class="w-small w-muted">Ergebnis</div><div class="w-kpi-value" id="wCurrencyResult">—</div></div><div class="w-small w-muted uk-margin-small-top">Referenzkurs, kein verbindlicher An- oder Verkaufskurs.</div></div></div>';

        echo '<div><div class="uk-card uk-card-default w-card w-table-card"><div class="uk-card-header"><h3 class="w-card-title uk-margin-remove">Alle verfügbaren Kurse</h3><div class="w-small w-muted">1 EUR entspricht dem angezeigten Fremdwährungsbetrag.</div></div><div class="w-table-wrap" style="max-height:480px;overflow:auto"><table class="uk-table uk-table-small uk-table-divider uk-table-middle"><thead><tr><th>Währung</th><th class="uk-text-right">1 EUR</th><th class="uk-text-right">1 Einheit in EUR</th></tr></thead><tbody>';
        foreach ($rates as $code=>$rate) {
            $rate = (float)$rate;
            echo '<tr><td><strong>'.e((string)$code).'</strong></td><td class="uk-text-right">'.e(\App\Views\DashboardReferenceRenderer::exchangeRate($rate, 6)).'</td><td class="uk-text-right">'.e($rate > 0 ? \App\Views\DashboardReferenceRenderer::exchangeRate(1 / $rate, 6) : '—').'</td></tr>';
        }
        echo '</tbody></table></div><div class="uk-card-footer w-small w-muted">Stichtag: '.e($dateLabel).' · Eingelesen: '.e($fetchedLabel).' · '.e($isStale ? 'Fallback aus Cache' : 'Cache aktuell').'</div></div></div></div>';

        $json = json_encode($rates, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
        echo '<script>(function(){const rates='.$json.';const amount=document.getElementById("wCurrencyAmount"),from=document.getElementById("wCurrencyFrom"),to=document.getElementById("wCurrencyTo"),result=document.getElementById("wCurrencyResult");function update(){const value=parseFloat(amount.value||"0"),fromRate=parseFloat(rates[from.value]||"0"),toRate=parseFloat(rates[to.value]||"0");if(!Number.isFinite(value)||fromRate<=0||toRate<=0){result.textContent="—";return;}const converted=(value/fromRate)*toRate;result.textContent=new Intl.NumberFormat("de-AT",{minimumFractionDigits:2,maximumFractionDigits:4}).format(converted)+" "+to.value;}[amount,from,to].forEach(function(el){el.addEventListener("input",update);el.addEventListener("change",update);});update();})();</script>';
    }
}
