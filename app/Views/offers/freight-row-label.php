<?php declare(strict_types=1);
/** @var array $r @var int $rowIdForEdit */
$quantityLabel = (string)$r['row_label'];
$fromQuantity = \App\Services\OfferFreightRowLabelService::isFrom($quantityLabel);
$baseQuantityLabel = \App\Services\OfferFreightRowLabelService::withFrom($quantityLabel, false);
?>
<div class="w-matrix-row-title" data-freight-row-label>
    <input class="uk-input uk-form-small w-matrix-row-label-input" value="<?= e($quantityLabel) ?>" data-base-label="<?= e($baseQuantityLabel) ?>" title="<?= e($quantityLabel) ?>" readonly aria-readonly="true" aria-label="Zeilenbezeichnung aus der Tarifmatrix">
    <?php if (!\App\Services\OfferFreightRowLabelService::isLegacyWp($quantityLabel)): ?>
    <input type="hidden" name="offer_row_from[<?= $rowIdForEdit ?>]" value="0">
    <label class="wc-check w-matrix-row-from"><input class="uk-checkbox" type="checkbox" name="offer_row_from[<?= $rowIdForEdit ?>]" value="1"<?= $fromQuantity ? ' checked' : '' ?> aria-label="ab Menge: <?= e($baseQuantityLabel) ?>"> ab Menge</label>
    <?php endif; ?>
</div>
