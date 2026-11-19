<?php $view = new \App\Views\ViewRenderer(); ?>
<div class="uk-card uk-card-default uk-card-body uk-margin-small-top js-spot-ftl-relation w-spot-relation-card" data-rel-index="<?= e((string)$relationIndex) ?>">
    <?= $view->render('offers/spot/price-package-field', ['fieldPrefix'=>'spot_ftl_relations['.$relationIndex.']', 'row'=>$row]) ?>
    <div class="w-spot-relation-head"><div><div class="w-small w-muted">Komplettladung | <span class="js-spot-relation-title">Relation <?= is_numeric($relationIndex) ? (int)$relationIndex + 1 : '' ?></span></div></div><div class="w-actions"><button type="button" class="uk-button uk-button-default uk-button-small js-duplicate-ftl-relation" aria-label="Relation duplizieren" title="Relation duplizieren"><span uk-icon="copy" aria-hidden="true"></span></button><button type="button" class="uk-button uk-button-default uk-button-small js-remove-ftl-relation" aria-label="Relation entfernen" title="Relation entfernen"><span uk-icon="trash" aria-hidden="true"></span></button></div></div>
    <div class="uk-grid-small uk-margin-small-top" uk-grid>
        <?= \App\Services\SpotPriceRequestRenderer::stopsEditorHtml('spot_ftl_relations['.$relationIndex.']', 'sender', \App\Services\SpotPriceRequestService::relationStops($row, 'sender', true), true) ?>
        <?= \App\Services\SpotPriceRequestRenderer::stopsEditorHtml('spot_ftl_relations['.$relationIndex.']', 'recipient', \App\Services\SpotPriceRequestService::relationStops($row, 'recipient', true), true) ?>
        <div class="uk-width-1-1"><label>Beschreibung</label><input class="uk-input" name="spot_ftl_relations[<?= e((string)$relationIndex) ?>][description]" value="<?= e(preg_replace('/^Beladung:.*(?:\R|$)/mu', '', (string)($row['description'] ?? ''))) ?>"></div>
        <div class="uk-width-1-1"><div class="uk-grid-small uk-child-width-auto uk-flex-middle" uk-grid>
        <?php foreach (['adr'=>'ADR','b2c'=>'B2C','aviso'=>'Aviso','pallet_exchange'=>'Lademitteltausch','vice_versa'=>'vice versa'] as $flag => $label): ?>
            <label><input class="uk-checkbox" type="checkbox" name="spot_ftl_relations[<?= e((string)$relationIndex) ?>][<?= e($flag) ?>]" value="1"<?= checked(\App\Services\OfferFreightSpotService::boolValue($row[$flag] ?? '0')) ?>> <?= e($label) ?></label>
        <?php endforeach; ?>
        </div></div>
    </div>
    <div class="js-ftl-positions">
    <?php foreach (($row['positions'] ?? [[]]) as $positionIndex => $position): ?>
        <?= $view->render('offers/spot/ftl-position', compact('relationIndex','positionIndex','position') + ['defaultTrailerName'=>$defaultTrailerName ?? 'Standard-Planentrailer']) ?>
    <?php endforeach; ?>
    </div>
    <div class="uk-grid-small uk-margin-small-top" uk-grid>
        <div class="uk-width-1-4@m uk-margin-auto-left"><label>Mautkosten (EUR)</label><input class="uk-input uk-text-right js-ftl-toll" name="spot_ftl_relations[<?= e((string)$relationIndex) ?>][toll]" value="<?= e((string)($row['relation_toll'] ?? '')) ?>" placeholder="0,00"><label class="uk-display-block uk-margin-small-top"><input class="uk-checkbox js-ftl-toll-extra" type="checkbox" name="spot_ftl_relations[<?= e((string)$relationIndex) ?>][toll_extra]" value="1"<?= checked(\App\Services\OfferFreightSpotService::boolValue($row['relation_toll_extra'] ?? '0')) ?>> Maut extra ausweisen</label><div class="w-small w-muted">Eigene Zeile „zzgl. Mautkosten“ im PDF, nicht im Gesamtpreis enthalten.</div></div>
    </div>
    <button type="button" class="uk-button uk-button-default uk-button-small uk-margin-small-top js-add-ftl-position"><span uk-icon="plus"></span> Weitere Frachtposition hinzufügen</button>
    <?= $view->render('offers/spot/relation-page-break', ['fieldPrefix'=>'spot_ftl_relations['.$relationIndex.']', 'row'=>$row]) ?>
</div>
