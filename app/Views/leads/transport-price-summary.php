<?php
/** Read-only fields within the existing Lead-Details card. */
use App\Services\TransportPriceLeadService;
if (!$transportPrice) return;
$priceFields=[
    'Preis aus Transportpreisliste'=>TransportPriceLeadService::price($transportPrice['price_eur']),
    'Interne Auftragsnummer'=>(string)$transportPrice['internal_order_number'] !== '' ? (string)$transportPrice['internal_order_number'] : 'Nicht angegeben',
    'Zuletzt erfasst von'=>TransportPriceLeadService::actor($transportPrice),
    'Zuletzt erfasst am'=>TransportPriceLeadService::date($transportPrice['updated_at']),
];
?>
<div class="w-lead-master-subhead">Transportpreis und Auftrag</div>
<div class="wc-form-grid uk-margin-bottom" data-transport-price-summary>
    <?php foreach ($priceFields as $label=>$value): ?>
        <div class="wc-field"><strong><?= e($label) ?></strong><div class="wc-field__value uk-text-break"><?= e($value) ?></div></div>
    <?php endforeach; ?>
</div>
