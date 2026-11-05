<?php declare(strict_types=1);
$relations=\App\Services\IntermodalQuickEntryService::relations($intermodalData);
$variant=\App\Services\IntermodalRelationData::variant($intermodalData);
$equipment=is_array($equipment ?? null) ? $equipment : [];
$includedCatalog=is_array($includedCatalog ?? null) ? $includedCatalog : [];
$relationView=new \App\Views\ViewRenderer();
$newRelation=['sender_country'=>'AT','recipient_country'=>'AT','loading_type'=>'side','included_services'=>\App\Services\IntermodalIncludedServiceCatalog::defaults($includedCatalog)];
// Leerer Baustein ohne gespeicherte Relationen, Komplettladungsdaten oder Terminals: neue, vorbelegte Relation
// statt der Altdatenabbildung mit Standardtrailer.
$hasStoredRelation=isset($intermodalData['ftl_relations']) || isset($intermodalData['ftl'])
    || (int)($intermodalData['stops']['road_to_rail']['terminal_id'] ?? 0)>0 || (int)($intermodalData['stops']['rail_to_road']['terminal_id'] ?? 0)>0;
if (!$relations || !$hasStoredRelation) { $relations=[$newRelation]; }
$assetVersion=static fn(string $file): string => substr(hash_file('sha256',__DIR__.'/../../../public/assets/admin/'.$file) ?: '',0,12);
$relationArgs=static fn(string $index,array $relation): array => ['index'=>$index,'relation'=>$relation,'terminals'=>$terminalOptions,'equipment'=>$equipment,'includedCatalog'=>$includedCatalog];
?>
<link rel="stylesheet" href="/assets/admin/intermodal-relations.css?v=<?= e($assetVersion('intermodal-relations.css')) ?>">
<div class="uk-width-1-1 wc-stack wc-stack--vertical" data-intermodal-form data-intermodal-variant="<?= e($variant) ?>">
    <input type="hidden" name="intermodal_form_present" value="1">
    <input type="hidden" name="intermodal_ftl_quick_present" value="1">
    <input type="hidden" id="intermodalFtlType" value="ftl">
    <input type="hidden" id="spotOfferCustomerId" value="<?= (int)$customerId ?>">
    <section class="wc-section" aria-labelledby="intermodalVariantHeading">
        <header class="wc-section__header"><div class="wc-section__heading"><h3 class="wc-section__title" id="intermodalVariantHeading">Angebotsvariante</h3><p class="wc-section__subtitle">Gilt für alle Relationen dieses Bausteins</p></div></header>
        <div class="wc-section__body">
            <div class="wc-form-grid" role="radiogroup" aria-labelledby="intermodalVariantHeading">
                <label class="wc-radio"><input class="wc-radio__control" type="radio" name="intermodal_variant" value="direct"<?= $variant==='direct'?' checked':'' ?> data-intermodal-variant-choice><span class="wc-radio__text">Direkt<small>Mit Vorlauf und Nachlauf Straße</small></span></label>
                <label class="wc-radio"><input class="wc-radio__control" type="radio" name="intermodal_variant" value="neutral"<?= $variant==='neutral'?' checked':'' ?> data-intermodal-variant-choice><span class="wc-radio__text">Neutral<small>Terminal zu Terminal, ohne Vor- und Nachlauf</small></span></label>
            </div>
        </div>
    </section>
    <section class="wc-section js-spot-request-ftl" aria-labelledby="intermodalRelationsHeading">
        <header class="wc-section__header">
            <div class="wc-section__heading"><h3 class="wc-section__title" id="intermodalRelationsHeading">Komplettladung-Daten</h3><p class="wc-section__subtitle">Je Relation Terminals, Lademittel, Preise und enthaltene Leistungen</p></div>
            <button type="button" class="uk-button uk-button-default uk-button-small js-spot-ftl-add-relation"><span uk-icon="plus"></span> Komplettladung-Relation hinzufügen</button>
        </header>
        <div class="wc-section__body">
            <input type="hidden" name="spot_request_ftl_relations_marker" value="1">
            <div class="js-spot-ftl-relations wc-stack wc-stack--vertical">
                <?php foreach (array_values($relations) as $i=>$relation): ?>
                <?= $relationView->render('intermodal/relation',$relationArgs((string)$i,is_array($relation)?$relation:[])) ?>
                <?php endforeach; ?>
            </div>
            <template class="js-spot-ftl-relation-template"><?= $relationView->render('intermodal/relation',$relationArgs('__FTL_INDEX__',$newRelation)) ?></template>
        </div>
    </section>
    <?= \App\Services\SpotPriceRequestRenderer::formScript('intermodalFtlType') ?>
    <script src="/assets/admin/intermodal-relations.js?v=<?= e($assetVersion('intermodal-relations.js')) ?>"></script>
</div>
