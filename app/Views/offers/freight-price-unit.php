<?php if (is_array($freightPriceUnit ?? null)): ?>
<div class="wc-field">
<label for="matrix_basis_price_unit">Preis der Matrix</label>
<select class="uk-select" name="matrix_basis_price_unit" id="matrix_basis_price_unit" form="customerMatrixForm">
<option value="">Keine Angabe</option>
<?php foreach ($freightPriceUnit['options'] as $code=>$label): ?>
<option value="<?= e($code) ?>"<?= selected($freightPriceUnit['selected'],$code) ?>><?= e($label) ?></option>
<?php endforeach ?>
</select>
<input type="hidden" name="matrix_basis_price_unit_revision" value="<?= e($freightPriceUnit['revision']) ?>" form="customerMatrixForm">
<input type="hidden" name="matrix_basis_price_unit_catalog_revision" value="<?= e($freightPriceUnit['catalogRevision']) ?>" form="customerMatrixForm">
</div>
<?php endif ?>
