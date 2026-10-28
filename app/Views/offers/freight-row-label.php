<?php declare(strict_types=1);
/** @var array $r @var int $rowIdForEdit */
$originalQuantityLabel = (string)$r['row_label'];
$quantityLabel = \App\Services\OfferFreightLoadingUnits::rowLabel($originalQuantityLabel, $loadingUnits ?? [], (string)($selectedSet['tariff_basis'] ?? ''));
$originalBaseLabel = \App\Services\OfferFreightRowLabelService::baseLabel($originalQuantityLabel);
$fromQuantity = \App\Services\OfferFreightRowLabelService::isFrom($quantityLabel);
$untilQuantity = \App\Services\OfferFreightRowLabelService::isUntil($quantityLabel);
$baseQuantityLabel = \App\Services\OfferFreightRowLabelService::baseLabel($quantityLabel);
?>
<div class="w-matrix-row-title" data-freight-row-label>
    <input class="uk-input uk-form-small w-matrix-row-label-input" value="<?= e($quantityLabel) ?>" data-base-label="<?= e($baseQuantityLabel) ?>" data-original-base-label="<?= e($originalBaseLabel) ?>" data-tariff-basis="<?= e((string)($selectedSet['tariff_basis'] ?? '')) ?>" title="<?= e($quantityLabel) ?>" readonly aria-readonly="true" aria-label="Zeilenbezeichnung aus der Tarifmatrix">
    <?php if (!\App\Services\OfferFreightRowLabelService::isLegacyWp($quantityLabel) && !\App\Services\OfferFreightRowLabelService::isFullLoad($quantityLabel)): ?>
    <div class="w-actions">
    <input type="hidden" name="offer_row_from[<?= $rowIdForEdit ?>]" value="0">
    <label class="wc-check w-matrix-row-from"><input class="uk-checkbox" type="checkbox" data-quantity-prefix="ab" name="offer_row_from[<?= $rowIdForEdit ?>]" value="1"<?= $fromQuantity ? ' checked' : '' ?> aria-label="ab Menge: <?= e($baseQuantityLabel) ?>"> Ab</label>
    <input type="hidden" name="offer_row_until[<?= $rowIdForEdit ?>]" value="0">
    <label class="wc-check w-matrix-row-from"><input class="uk-checkbox" type="checkbox" data-quantity-prefix="bis" name="offer_row_until[<?= $rowIdForEdit ?>]" value="1"<?= $untilQuantity ? ' checked' : '' ?> aria-label="bis Menge: <?= e($baseQuantityLabel) ?>"> Bis</label>
    </div>
    <?php endif; ?>
</div>
