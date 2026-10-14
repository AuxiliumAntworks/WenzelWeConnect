<?php declare(strict_types=1); $ftl=\App\Services\IntermodalFtlService::fields($intermodalData); ?>
<input type="hidden" name="intermodal_ftl_present" value="1">
<section class="wc-section" aria-labelledby="intermodalFtlHeading">
    <header class="wc-section__header"><div class="wc-section__heading"><h3 class="wc-section__title" id="intermodalFtlHeading">Komplettladung</h3><p class="wc-section__subtitle">Komplettladung mit Vorlauf Straße, Bahnabschnitt und Nachlauf Straße</p></div></header>
    <div class="wc-section__body wc-stack wc-stack--vertical">
        <div class="wc-form-grid">
            <div class="wc-field"><label for="intermodalTitle">Titel</label><input class="uk-input" id="intermodalTitle" name="intermodal_title" value="<?= e($intermodalData['title']) ?>"></div>
            <div class="wc-field"><label for="intermodalDescription">Kurzbeschreibung</label><input class="uk-input" id="intermodalDescription" name="intermodal_description" value="<?= e($intermodalData['description']) ?>"></div>
            <?php foreach (['quantity'=>'Anzahl','trailer'=>'Trailer','price'=>'Positionspreis'] as $field=>$label): ?>
            <div class="wc-field wc-form-grid__third"><label for="intermodal-ftl-<?= e($field) ?>"><?= e($label) ?></label><input class="uk-input" id="intermodal-ftl-<?= e($field) ?>" name="intermodal_ftl[<?= e($field) ?>]" value="<?= e($ftl[$field]) ?>"<?= $field==='trailer'?'':' inputmode="decimal"' ?><?= $field==='quantity'?' required':'' ?>></div>
            <?php endforeach; ?>
            <div class="wc-field"><label for="intermodal-ftl-loading">Beladung</label><select class="uk-select" id="intermodal-ftl-loading" name="intermodal_ftl[loading_type]" data-ftl-loading>
                <?php foreach (['define','side','rear','side_rear','crane','other'] as $code): ?><option value="<?= e($code) ?>"<?= selected($ftl['loading_type'],$code) ?>><?= e(\App\Services\FreightLoadingTypeService::label($code)) ?></option><?php endforeach; ?>
            </select></div>
            <div class="wc-field" data-ftl-loading-other<?= $ftl['loading_type']==='other'?'':' hidden' ?>><label for="intermodal-ftl-loading-other">Beladung – Beschreibung</label><input class="uk-input" id="intermodal-ftl-loading-other" name="intermodal_ftl[loading_type_other]" value="<?= e($ftl['loading_type_other']) ?>"></div>
            <div class="wc-field wc-form-grid__full"><label for="intermodal-ftl-description">Beschreibung der Ladung</label><textarea class="uk-textarea" id="intermodal-ftl-description" name="intermodal_ftl[description]" rows="2"><?= e($ftl['description']) ?></textarea></div>
            <?php foreach (['service_date_from'=>'Leistungszeitraum von','service_date_to'=>'Leistungszeitraum bis','transit_time'=>'Regellaufzeit'] as $field=>$label): ?>
            <div class="wc-field wc-form-grid__third"><label for="intermodal-ftl-<?= e($field) ?>"><?= e($label) ?></label><input class="uk-input" id="intermodal-ftl-<?= e($field) ?>" type="<?= $field==='transit_time'?'text':'date' ?>" name="intermodal_ftl[<?= e($field) ?>]" value="<?= e($ftl[$field]) ?>"></div>
            <?php endforeach; ?>
        </div>
        <div class="wc-form-grid">
            <?php foreach (['adr'=>'ADR','b2c'=>'B2C','aviso'=>'Aviso','pallet_exchange'=>'Lademitteltausch','show_unit_price_pdf'=>'Einzelpreis im PDF','show_total_price_pdf'=>'Gesamtpreis im PDF'] as $field=>$label): ?>
            <label class="wc-check"><input class="wc-check__control" type="checkbox" name="intermodal_ftl[<?= e($field) ?>]" value="1"<?= !empty($ftl[$field])?' checked':'' ?>><span class="wc-check__text"><?= e($label) ?></span></label>
            <?php endforeach; ?>
        </div>
        <div class="wc-field__value" data-ftl-total role="status" aria-live="polite"></div>
    </div>
</section>
