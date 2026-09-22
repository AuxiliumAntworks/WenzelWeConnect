<?php declare(strict_types=1);
use App\Services\LeadSalesPotentialService;
if(!($salesPotential['ready']??false))return;
$prefix=$prefix??'leadSales';
?>
<section class="wc-section uk-margin-top" aria-label="Verkaufschance"><div class="wc-section__body">
<h3 class="wc-section__title uk-margin-small-bottom">Verkaufschance</h3>
<input type="hidden" name="sales_potential_present" value="1">
<input type="hidden" name="sales_opportunity_present" value="1">
<div class="uk-margin-small-bottom"><label><input class="uk-checkbox" type="checkbox" name="is_sales_opportunity" value="1"<?= !empty($salesPotential['is_sales_opportunity'])?' checked':'' ?>> Als Verkaufschance kennzeichnen</label></div>
<div class="wc-form-grid">
<div class="wc-field"><label for="<?= e($prefix) ?>Amount">Erwarteter Umsatz (EUR)</label><input class="wc-input" id="<?= e($prefix) ?>Amount" name="expected_revenue" type="text" data-lead-revenue inputmode="decimal" value="<?= e($salesPotential['amount'] !== '' ? number_format((float)$salesPotential['amount'], 2, ',', '.') : '') ?>" placeholder="z. B. 25.000,00"></div>
<div class="wc-field"><label for="<?= e($prefix) ?>Period">Zeitraum</label><select class="wc-select" id="<?= e($prefix) ?>Period" name="expected_revenue_period"><?php foreach(LeadSalesPotentialService::PERIODS as $value=>$label): ?><option value="<?= e($value) ?>"<?= $salesPotential['period']===$value?' selected':'' ?>><?= e($label) ?></option><?php endforeach; ?></select></div>
<div class="wc-field"><label for="<?= e($prefix) ?>Probability">Abschlusswahrscheinlichkeit</label><select class="wc-select" id="<?= e($prefix) ?>Probability" name="closing_probability"><option value="">Nicht angegeben</option><?php foreach(LeadSalesPotentialService::PROBABILITIES as $value): ?><option value="<?= $value ?>"<?= (string)($salesPotential['closing_probability']??'')===(string)$value?' selected':'' ?>><?= $value ?> %</option><?php endforeach; ?></select></div>
</div>
<fieldset class="uk-fieldset uk-margin-top"><legend class="uk-form-label">Art der Angebote <span class="w-small w-muted">(Mehrfachauswahl möglich)</span></legend><div class="uk-flex uk-flex-wrap uk-margin-small-top" style="gap:12px 24px">
<?php foreach(LeadSalesPotentialService::OFFER_TYPES as $value=>$label): ?><label><input class="uk-checkbox" type="checkbox" name="offer_types[]" value="<?= e($value) ?>"<?= in_array($value,$salesPotential['types'],true)?' checked':'' ?>> <?= e($label) ?></label><?php endforeach; ?>
</div></fieldset>
</div></section>
<script src="/assets/admin/lead-sales-potential.js?v=1" defer></script>
