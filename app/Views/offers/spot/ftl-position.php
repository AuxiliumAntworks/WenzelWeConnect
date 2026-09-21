<?php
$prefix = 'spot_ftl_relations['.$relationIndex.'][positions]['.$positionIndex.']';
$loadingType = \App\Services\FreightLoadingTypeService::normalize((string)($position['loading_type'] ?? 'define'));
?>
<div class="uk-grid-small uk-margin-small-top js-ftl-position" uk-grid>
    <div class="uk-width-1-6@m"><label>Anzahl</label><input class="uk-input" name="<?= e($prefix) ?>[quantity]" value="<?= e((string)($position['quantity'] ?? '1')) ?>"></div>
    <div class="uk-width-1-3@m"><label>Trailer</label><input class="uk-input" name="<?= e($prefix) ?>[trailer]" value="<?= e((string)($position['trailer'] ?? $defaultTrailerName ?? 'Standard-Planentrailer')) ?>"></div>
    <div class="uk-width-1-4@m"><label>Beladung</label><select class="uk-select js-ftl-loading-type" name="<?= e($prefix) ?>[loading_type]">
    <?php foreach (['define','side','rear','side_rear','crane','other'] as $type): ?>
        <option value="<?= e($type) ?>"<?= selected($loadingType, $type) ?>><?= e(\App\Services\FreightLoadingTypeService::label($type)) ?></option>
    <?php endforeach; ?>
    </select></div>
    <div class="uk-width-1-4@m"><label>Positionspreis</label><input class="uk-input uk-text-right js-spot-unit-price" name="<?= e($prefix) ?>[price]" value="<?= e((string)($position['price'] ?? '')) ?>" placeholder="0,00"></div>
    <div class="uk-width-1-1 js-ftl-loading-other"<?= $loadingType === 'other' ? '' : ' hidden' ?>><label>Beladung – Beschreibung</label><input class="uk-input" name="<?= e($prefix) ?>[loading_type_other]" value="<?= e((string)($position['loading_type_other'] ?? '')) ?>"></div>
    <div class="uk-width-1-1"><button type="button" class="uk-button uk-button-default uk-button-small js-remove-ftl-position">Frachtposition entfernen</button></div>
</div>
