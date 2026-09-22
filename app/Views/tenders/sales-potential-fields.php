<?php declare(strict_types=1);
use App\Services\TenderSalesPotentialService;
if (!($tenderSalesPotential['ready'] ?? false)) return;
?>
<section class="w-form-section" aria-label="Umsatzplanung">
    <h3 class="w-section-title">Umsatzplanung</h3>
    <p class="w-small w-muted">Interne Einschätzung wie bei Angeboten. Der erwartete Umsatz wird in EUR erfasst.</p>
    <input type="hidden" name="tender_sales_potential_present" value="1">
    <div class="uk-grid-small" uk-grid>
        <div class="uk-width-1-2@m">
            <label for="tenderSalesAmount">Erwarteter Umsatz (EUR)</label>
            <input class="uk-input" id="tenderSalesAmount" name="expected_revenue" type="text" data-lead-revenue inputmode="decimal" value="<?= e(!empty($tenderSalesPotential['raw']) ? $tenderSalesPotential['amount'] : ($tenderSalesPotential['amount'] !== '' ? number_format((float)$tenderSalesPotential['amount'], 2, ',', '.') : '')) ?>" placeholder="z. B. 25.000,00">
        </div>
        <div class="uk-width-1-2@m">
            <label for="tenderSalesPeriod">Zeitraum</label>
            <select class="uk-select" id="tenderSalesPeriod" name="expected_revenue_period">
                <?php foreach (TenderSalesPotentialService::PERIODS as $value => $label): ?>
                    <option value="<?= e($value) ?>"<?= $tenderSalesPotential['period'] === $value ? ' selected' : '' ?>><?= e($label) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="uk-width-1-1">
            <label for="tenderSalesProbability">Abschlusswahrscheinlichkeit</label>
            <select class="uk-select" id="tenderSalesProbability" name="closing_probability">
                <option value="">Nicht angegeben</option>
                <?php foreach (TenderSalesPotentialService::PROBABILITIES as $value): ?>
                    <option value="<?= $value ?>"<?= (string)($tenderSalesPotential['closing_probability'] ?? '') === (string)$value ? ' selected' : '' ?>><?= $value ?> %</option>
                <?php endforeach; ?>
            </select>
        </div>
    </div>
</section>
<script src="/assets/admin/lead-sales-potential.js?v=1" defer></script>
