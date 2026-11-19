<?php
declare(strict_types=1);
$textValue='';
$textError=false;
try {
    $textValue=array_key_exists('text',$bulkinessRow)
        ? (is_string($bulkinessRow['text'])?$bulkinessRow['text']:'')
        : \App\Services\OfferFreightBulkinessService::line(\App\Services\OfferFreightBulkinessService::normalize([$bulkinessRow],null)[0] ?? ['text'=>'']);
    \App\Services\OfferFreightBulkinessService::text($textValue);
} catch (\DomainException) {
    $textError=($bulkiness['error']??'')!=='' && $index!=='__index__';
    if (!array_key_exists('text',$bulkinessRow)) $textValue=trim((is_string($bulkinessRow['kg']??null)?$bulkinessRow['kg']:'').' kg je '.(is_string($bulkinessRow['unit']??null)?$bulkinessRow['unit']:''));
}
?>
<div class="wc-form-grid uk-margin-small-bottom" data-bulkiness-row>
    <div class="wc-field wc-form-grid__full">
        <label for="bulkiness-text-<?= e((string)$index) ?>">Freitext</label>
        <div class="uk-flex uk-flex-middle">
            <input type="text" class="uk-input uk-width-expand" id="bulkiness-text-<?= e((string)$index) ?>" name="bulkiness_rows[<?= e((string)$index) ?>][text]" value="<?= e($textValue) ?>" maxlength="500" required form="customerMatrixForm" aria-describedby="bulkiness-text-error-<?= e((string)$index) ?> bulkiness-help"<?= $textError?' aria-invalid="true"':'' ?>>
            <button type="button" class="uk-button uk-button-default wc-button--icon uk-margin-small-left" data-bulkiness-remove aria-label="Zeile entfernen" title="Zeile entfernen"><span uk-icon="trash" aria-hidden="true"></span></button>
        </div>
        <span id="bulkiness-text-error-<?= e((string)$index) ?>" class="wc-field__error uk-text-danger" data-bulkiness-field-error<?= $textError?'':' hidden' ?>>Bitte gültigen einzeiligen Freitext mit 1 bis 500 Zeichen eingeben.</span>
    </div>
</div>
