<?php declare(strict_types=1);
use App\Services\OfferSalesPotentialService;
if (!($offerSalesPotential['ready'] ?? false)) return;
?>
<?php // Im Angebotsformular als globale Section (Nutzerauftrag 26.11.2026); eigene Seite sales-potential-edit unverändert. ?>
<?php if (isset($offerSectionOpen)): ?><?= $offerSectionOpen('Umsatzplanung','future','','',' aria-label="Umsatzplanung"') ?><?php else: ?><section class="w-form-section" aria-label="Umsatzplanung">
    <h3 class="w-section-title">Umsatzplanung</h3>
<?php endif; ?>
    <p class="w-small w-muted">Interne Einschätzung wie bei Leads. Der erwartete Umsatz wird in EUR erfasst.</p>
    <input type="hidden" name="offer_sales_potential_present" value="1">
    <div class="uk-grid-small" uk-grid>
        <div class="uk-width-1-2@m">
            <label for="offerSalesAmount">Erwarteter Umsatz (EUR)</label>
            <input class="uk-input" id="offerSalesAmount" name="expected_revenue" type="text" data-lead-revenue inputmode="decimal" value="<?= e($offerSalesPotential['amount'] !== '' ? number_format((float)$offerSalesPotential['amount'], 2, ',', '.') : '') ?>" placeholder="z. B. 25.000,00">
        </div>
        <div class="uk-width-1-2@m">
            <label for="offerSalesPeriod">Zeitraum</label>
            <select class="uk-select" id="offerSalesPeriod" name="expected_revenue_period">
                <?php foreach (OfferSalesPotentialService::PERIODS as $value => $label): ?>
                    <option value="<?= e($value) ?>"<?= $offerSalesPotential['period'] === $value ? ' selected' : '' ?>><?= e($label) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="uk-width-1-1">
            <label for="offerSalesProbability">Abschlusswahrscheinlichkeit</label>
            <select class="uk-select" id="offerSalesProbability" name="closing_probability">
                <option value="">Nicht angegeben</option>
                <?php foreach (OfferSalesPotentialService::PROBABILITIES as $value): ?>
                    <option value="<?= $value ?>"<?= (string)($offerSalesPotential['closing_probability'] ?? '') === (string)$value ? ' selected' : '' ?>><?= $value ?> %</option>
                <?php endforeach; ?>
            </select>
        </div>
    </div>
<?= isset($offerSectionOpen) ? $offerSectionClose : '</section>' ?>
<script src="/assets/admin/lead-sales-potential.js?v=1" defer></script>
