<?php declare(strict_types=1); ?>
<div class="wc-form-grid uk-margin-small-bottom" data-bulkiness-row>
    <div class="wc-field">
        <label for="bulkiness-kg-<?= e((string)$index) ?>">kg je Einheit</label>
        <input class="uk-input" id="bulkiness-kg-<?= e((string)$index) ?>" name="bulkiness_rows[<?= e((string)$index) ?>][kg]" value="<?= e(is_string($bulkinessRow['kg']??null)?str_replace('.',',',$bulkinessRow['kg']):'') ?>" inputmode="decimal" pattern="[0-9]{1,7}([,.][0-9]{1,3})?" required form="customerMatrixForm">
    </div>
    <div class="wc-field">
        <label for="bulkiness-unit-<?= e((string)$index) ?>">Einheit</label>
        <div class="uk-flex uk-flex-middle">
        <select class="uk-select uk-width-expand" id="bulkiness-unit-<?= e((string)$index) ?>" name="bulkiness_rows[<?= e((string)$index) ?>][unit]" required form="customerMatrixForm">
            <option value="">Bitte auswählen</option>
            <option value="ldm"<?= ($bulkinessRow['unit']??'')==='ldm'?' selected':'' ?>>ldm</option>
            <option value="cbm"<?= ($bulkinessRow['unit']??'')==='cbm'?' selected':'' ?>>cbm</option>
        </select>
        <button type="button" class="uk-button uk-button-default wc-button--icon uk-margin-small-left" data-bulkiness-remove aria-label="Zeile entfernen" title="Zeile entfernen"><span uk-icon="trash" aria-hidden="true"></span></button>
        </div>
    </div>
</div>
