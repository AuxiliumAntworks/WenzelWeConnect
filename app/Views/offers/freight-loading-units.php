<?php declare(strict_types=1);
use App\Services\OfferFreightLoadingUnits as LoadingUnits;
$loadingUnits = LoadingUnits::selected($basisBlockData, $basisPalletTypes, $basisPalletCode, $basisPalletName);
$loadingOptions = array_column($basisPalletTypes, null, 'code');
foreach ($loadingUnits as $unit) $loadingOptions[$unit['code']] = $unit + ($loadingOptions[$unit['code']] ?? []);
$loadingOptions = array_replace(array_fill_keys(array_column($loadingUnits, 'code'), []), $loadingOptions);
$loadingCodes = array_column($loadingUnits, 'code');
$loadingDraft = $freightTexts['draft'] ?? [];
if (($loadingDraft[LoadingUnits::FIELD.'_present'] ?? '') === '1' && is_array($loadingDraft[LoadingUnits::FIELD] ?? [])) {
    $loadingCodes = array_values(array_filter($loadingDraft[LoadingUnits::FIELD] ?? [], 'is_string'));
}
?>
<div class="wc-field">
    <span class="wc-field__label" id="matrixLoadingUnitsLabel">Lademittel</span>
    <input type="hidden" name="matrix_basis_loading_units_present" value="1" form="customerMatrixForm">
    <input type="hidden" name="matrix_basis_loading_units_revision" value="<?= e(LoadingUnits::revision((int)$offerId, (int)$blockInstanceId, $basisBlockData)) ?>" data-current-revision="<?= e(LoadingUnits::revision((int)$offerId, (int)$blockInstanceId, $basisBlockData)) ?>" form="customerMatrixForm">
    <details class="wc-tag-picker" data-freight-loading-units>
        <summary class="wc-tag-picker__summary" aria-labelledby="matrixLoadingUnitsLabel">
            <span class="wc-tag-picker__selection"><span class="uk-text-truncate" data-loading-selection><?= e(LoadingUnits::labels($loadingUnits) ?: 'Manuell / unverändert') ?></span></span>
            <span class="wc-tag-picker__chevron" aria-hidden="true" uk-icon="chevron-down"></span>
        </summary>
        <div class="wc-tag-picker__panel">
            <div class="wc-tag-picker__panel-header"><span>Lademittel auswählen</span><button class="wc-tag-picker__clear" type="button" data-loading-clear>Auswahl löschen</button></div>
            <div class="wc-tag-picker__options" role="group" aria-labelledby="matrixLoadingUnitsLabel">
                <?php foreach ($loadingOptions as $item): $unit=LoadingUnits::unit($item); ?>
                <label class="wc-tag-picker__option uk-text-truncate" title="<?= e(LoadingUnits::scopeLabel([$unit])) ?>" uk-tooltip>
                    <input class="wc-check__control" type="checkbox" name="matrix_basis_loading_units[]" value="<?= e($unit['code']) ?>" form="customerMatrixForm"<?= in_array($unit['code'], $loadingCodes, true) ? ' checked' : '' ?> data-name="<?= e($unit['name']) ?>" data-short-label="<?= e($unit['short_label']) ?>" data-scope-label="<?= e(LoadingUnits::scopeLabel([$unit])) ?>" data-length="<?= e((string)($item['length_cm'] ?? '')) ?>" data-width="<?= e((string)($item['width_cm'] ?? '')) ?>">
                    <span class="wc-tag-picker__option-name"><?= e(LoadingUnits::scopeLabel([$unit])) ?></span>
                </label>
                <?php endforeach; ?>
            </div>
        </div>
    </details>
    <div hidden><select name="matrix_basis_pallet_type_code" id="matrix_basis_pallet_type_code" form="customerMatrixForm"><option value="">Manuell / unverändert</option>
        <?php foreach ($loadingOptions as $item): ?>
        <option value="<?= e($item['code']) ?>" data-name="<?= e($item['name']) ?>" data-length="<?= e((string)($item['length_cm'] ?? '')) ?>" data-width="<?= e((string)($item['width_cm'] ?? '')) ?>" data-scope-label="<?= e(LoadingUnits::scopeLabel([LoadingUnits::unit($item)])) ?>"<?= selected($basisPalletCode, $item['code']) ?>><?= e(LoadingUnits::scopeLabel([LoadingUnits::unit($item)])) ?></option>
        <?php endforeach; ?>
    </select></div>
</div>
