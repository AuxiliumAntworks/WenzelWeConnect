<?php

use App\Services\DashboardReferenceDataService;

/** @var array<string,mixed> $rateData */
/** @var bool $canRefresh */

$data = is_array($rateData['data'] ?? null) ? $rateData['data'] : [];
$rates = is_array($data['rates'] ?? null) ? $data['rates'] : [];
$sourceUrl = (string)($rateData['source_url'] ?? 'https://www.ecb.europa.eu/stats/eurofxref/eurofxref-daily.xml');
$fetchedAt = trim((string)($rateData['fetched_at'] ?? ''));
$error = trim((string)($rateData['error'] ?? ''));
$isStale = !empty($rateData['is_stale']);
$date = trim((string)($data['date'] ?? ''));
$dateLabel = $date !== '' ? date('d.m.Y', strtotime($date) ?: time()) : '--';
$fetchedLabel = $fetchedAt !== '' ? date('d.m.Y H:i', strtotime($fetchedAt) ?: time()).' Uhr' : '--';
$preferred = ['USD' => 'US-Dollar', 'CHF' => 'Schweizer Franken', 'GBP' => 'Britisches Pfund', 'PLN' => 'Polnischer Zloty'];
$jsonRates = json_encode($rates, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);

\page_start('Währungs-Wechselkurse', 'Aktuelle EZB-Referenzkurse mit Umrechnung zwischen allen verfügbaren Währungen.');
?>
<section class="w-actionbar">
    <div>
        <h2 class="w-card-title">EZB-Referenzkurse</h2>
        <p class="w-card-subtitle">Basiswährung EUR · Stichtag <?= e($dateLabel) ?> · serverseitig für sechs Stunden zwischengespeichert.</p>
    </div>
    <div class="w-actions">
        <?php if ($canRefresh): ?>
            <a class="uk-button uk-button-default" href="/system/tools/exchange-rates?refresh=1"><span uk-icon="refresh"></span> Aktualisieren</a>
        <?php endif; ?>
        <a class="uk-button uk-button-default" href="<?= e($sourceUrl) ?>" target="_blank" rel="noopener"><span uk-icon="link"></span> EZB-Quelle</a>
    </div>
</section>

<?php if ($error !== ''): ?>
    <div class="uk-alert-warning" uk-alert><strong>Hinweis:</strong> <?= e($error) ?><?= $rates ? '<br>Es werden die zuletzt gespeicherten Kurse angezeigt.' : '' ?></div>
<?php endif; ?>

<?php if (!$rates): ?>
    <div class="w-empty">Noch keine Wechselkurse im Cache vorhanden.</div>
<?php else: ?>
    <div class="uk-grid-small uk-child-width-1-2@s uk-child-width-1-4@l" uk-grid>
        <?php foreach ($preferred as $code => $label): ?>
            <?php $rate = (float)($rates[$code] ?? 0); ?>
            <div>
                <div class="uk-card uk-card-default uk-card-body w-card">
                    <div class="w-kpi-label">1 EUR in <?= e($label) ?></div>
                    <div class="w-kpi-value"><?= e(DashboardReferenceDataService::formatExchangeRate($rate, 4)) ?> <?= e($code) ?></div>
                    <div class="w-small w-muted">1 <?= e($code) ?> = <?= e($rate > 0 ? DashboardReferenceDataService::formatExchangeRate(1 / $rate, 4) : '--') ?> €</div>
                </div>
            </div>
        <?php endforeach; ?>
    </div>

    <div class="uk-grid-large uk-child-width-1-2@l uk-margin-large-top" uk-grid>
        <div>
            <div class="uk-card uk-card-default uk-card-body w-card">
                <h3 class="w-card-title">Währungsrechner</h3>
                <p class="w-card-subtitle">Umrechnung mit den angezeigten EZB-Referenzkursen.</p>
                <div class="uk-grid-small" uk-grid>
                    <div class="uk-width-1-1">
                        <label>Betrag</label>
                        <input class="uk-input" id="wCurrencyAmount" type="number" min="0" step="0.01" value="1">
                    </div>
                    <div class="uk-width-1-2@s">
                        <label>Von</label>
                        <select class="uk-select" id="wCurrencyFrom">
                            <?php foreach ($rates as $code => $rate): ?>
                                <option value="<?= e((string)$code) ?>"<?= selected($code, 'EUR') ?>><?= e((string)$code) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="uk-width-1-2@s">
                        <label>Nach</label>
                        <select class="uk-select" id="wCurrencyTo">
                            <?php foreach ($rates as $code => $rate): ?>
                                <option value="<?= e((string)$code) ?>"<?= selected($code, 'USD') ?>><?= e((string)$code) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
                <div class="w-soft uk-padding-small uk-margin-top">
                    <div class="w-small w-muted">Ergebnis</div>
                    <div class="w-kpi-value" id="wCurrencyResult">--</div>
                </div>
                <div class="w-small w-muted uk-margin-small-top">Referenzkurs, kein verbindlicher An- oder Verkaufskurs.</div>
            </div>
        </div>

        <div>
            <div class="uk-card uk-card-default w-card w-table-card">
                <div class="uk-card-header">
                    <h3 class="w-card-title uk-margin-remove">Alle verfügbaren Kurse</h3>
                    <div class="w-small w-muted">1 EUR entspricht dem angezeigten Fremdwährungsbetrag.</div>
                </div>
                <div class="w-table-wrap" style="max-height:480px;overflow:auto">
                    <table class="uk-table uk-table-small uk-table-divider uk-table-middle">
                        <thead>
                            <tr>
                                <th>Währung</th>
                                <th class="uk-text-right">1 EUR</th>
                                <th class="uk-text-right">1 Einheit in EUR</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($rates as $code => $rate): ?>
                                <?php $rate = (float)$rate; ?>
                                <tr>
                                    <td><strong><?= e((string)$code) ?></strong></td>
                                    <td class="uk-text-right"><?= e(DashboardReferenceDataService::formatExchangeRate($rate, 6)) ?></td>
                                    <td class="uk-text-right"><?= e($rate > 0 ? DashboardReferenceDataService::formatExchangeRate(1 / $rate, 6) : '--') ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <div class="uk-card-footer w-small w-muted">Stichtag: <?= e($dateLabel) ?> · Eingelesen: <?= e($fetchedLabel) ?> · <?= e($isStale ? 'Fallback aus Cache' : 'Cache aktuell') ?></div>
            </div>
        </div>
    </div>

    <script>
    (function () {
        const rates = <?= $jsonRates ?: '{}' ?>;
        const amount = document.getElementById('wCurrencyAmount');
        const from = document.getElementById('wCurrencyFrom');
        const to = document.getElementById('wCurrencyTo');
        const result = document.getElementById('wCurrencyResult');
        function update() {
            const value = parseFloat(amount.value || '0');
            const fromRate = parseFloat(rates[from.value] || '0');
            const toRate = parseFloat(rates[to.value] || '0');
            if (!Number.isFinite(value) || fromRate <= 0 || toRate <= 0) {
                result.textContent = '--';
                return;
            }
            const converted = (value / fromRate) * toRate;
            result.textContent = new Intl.NumberFormat('de-AT', { minimumFractionDigits: 2, maximumFractionDigits: 4 }).format(converted) + ' ' + to.value;
        }
        [amount, from, to].forEach(function (el) {
            el.addEventListener('input', update);
            el.addEventListener('change', update);
        });
        update();
    })();
    </script>
<?php endif; ?>
<?php \page_end(); ?>
