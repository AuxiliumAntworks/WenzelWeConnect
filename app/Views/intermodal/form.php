<?php declare(strict_types=1);
$relations=\App\Services\IntermodalQuickEntryService::relations($intermodalData);
$variant=\App\Services\IntermodalRelationData::variant($intermodalData);
$pdfLayout=\App\Services\IntermodalRelationData::pdfLayout($intermodalData);
$equipment=is_array($equipment ?? null) ? $equipment : [];
$includedCatalog=is_array($includedCatalog ?? null) ? $includedCatalog : [];
$relationView=new \App\Views\ViewRenderer();
$relationDefaults=is_array($relationDefaults ?? null) ? $relationDefaults : [];
$newRelation=['sender_country'=>'AT','recipient_country'=>'AT','loading_type'=>'side','included_services'=>\App\Services\IntermodalIncludedServiceCatalog::defaults($includedCatalog),
    'load_securing'=>is_string($relationDefaults['load_securing'] ?? null) ? $relationDefaults['load_securing'] : '',
    'special_notes'=>is_string($relationDefaults['special_notes'] ?? null) ? $relationDefaults['special_notes'] : ''];
// Leerer Baustein ohne gespeicherte Relationen, Komplettladungsdaten oder Terminals: neue, vorbelegte Relation
// statt der Altdatenabbildung mit Standardtrailer.
$hasStoredRelation=isset($intermodalData['ftl_relations']) || isset($intermodalData['ftl'])
    || (int)($intermodalData['stops']['road_to_rail']['terminal_id'] ?? 0)>0 || (int)($intermodalData['stops']['rail_to_road']['terminal_id'] ?? 0)>0;
// Akkordeon: gespeicherte Relationen starten eingeklappt, eine neue (vorbelegte) Relation aufgeklappt.
$openRelations=!$relations || !$hasStoredRelation;
// „Mögliche Relationen im PDF“ (Nutzerauftrag 25.11.2026): neue Bausteine vorbelegt, gespeicherte ohne Wert aus.
// Neue Bausteine mit Direkt starten ausgeschaltet, mit Neutral eingeschaltet; von Hand änderbar (Nutzerauftrag 26.11.2026).
$catalogRelations=is_array($catalogRelations ?? null) ? $catalogRelations : [];
$catalogPdf=array_key_exists('catalog_relations_pdf',$intermodalData) ? !empty($intermodalData['catalog_relations_pdf']) : (!$hasStoredRelation && $variant==='neutral');
$catalogPageBreak=\App\Services\OfferFreightSpotService::relationPageBreak($intermodalData['catalog_relations_page_break'] ?? null);
$catalogSavedAt=trim((string)($intermodalData['catalog_relations_saved_at'] ?? ''));
if ($openRelations) { $relations=[$newRelation]; }
$assetVersion=static fn(string $file): string => substr(hash_file('sha256',__DIR__.'/../../../public/assets/admin/'.$file) ?: '',0,12);
$relationArgs=static fn(string $index,array $relation,bool $open=false): array => ['index'=>$index,'relation'=>$relation,'terminals'=>$terminalOptions,'equipment'=>$equipment,'includedCatalog'=>$includedCatalog,'open'=>$open,'neutral'=>$variant==='neutral'];
?>
<link rel="stylesheet" href="/assets/admin/intermodal-relations.css?v=<?= e($assetVersion('intermodal-relations.css')) ?>">
<div class="uk-width-1-1 wc-stack wc-stack--vertical" data-intermodal-form data-intermodal-variant="<?= e($variant) ?>" data-intermodal-pdf-layout-current="<?= e($pdfLayout) ?>" data-intermodal-default-load_securing="<?= e($newRelation['load_securing']) ?>" data-intermodal-default-special_notes="<?= e($newRelation['special_notes']) ?>">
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
            <?php /* Ausgabe im PDF (Nutzerauftrag 26.11.2026): nur bei Direkt sichtbar; bei Neutral bleibt der Wert gespeichert, gedruckt wird Detail. */ ?>
            <div class="wc-field w-intermodal-pdf-layout" role="radiogroup" aria-labelledby="intermodalPdfLayoutLabel" data-intermodal-direct-visible>
                <span class="uk-form-label wc-field__label" id="intermodalPdfLayoutLabel">Ausgabe im PDF</span>
                <div class="wc-form-grid">
                    <?php foreach (\App\Services\IntermodalRelationData::PDF_LAYOUTS as $code=>$label): ?><label class="wc-radio"><input class="wc-radio__control" type="radio" name="intermodal_pdf_layout" value="<?= e($code) ?>"<?= $pdfLayout===$code?' checked':'' ?> data-intermodal-pdf-layout><span class="wc-radio__text"><?= e($label) ?><small><?= $code==='table' ? 'Eine Tabelle für alle Relationen, für viele Relationen' : 'Bisherige Darstellung mit allen Angaben' ?></small></span></label><?php endforeach; ?>
                </div>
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
            <div class="js-spot-ftl-relations wc-accordion-list">
                <?php foreach (array_values($relations) as $i=>$relation): ?>
                <?= $relationView->render('intermodal/relation',$relationArgs((string)$i,is_array($relation)?$relation:[],$openRelations)) ?>
                <?php endforeach; ?>
            </div>
            <template class="js-spot-ftl-relation-template"><?= $relationView->render('intermodal/relation',$relationArgs('__FTL_INDEX__',$newRelation,true)) ?></template>
        </div>
    </section>
    <section class="wc-section" aria-labelledby="intermodalCatalogHeading" data-intermodal-catalog-relations>
        <header class="wc-section__header"><div class="wc-section__heading"><h3 class="wc-section__title" id="intermodalCatalogHeading">Mögliche Relationen</h3><p class="wc-section__subtitle">Aktive Relationen aus Einstellungen → Intermodal-Umschlagplätze; Übernahme beim Speichern des Bausteins</p></div></header>
        <div class="wc-section__body">
            <input type="hidden" name="intermodal_catalog_relations_present" value="1">
            <label class="wc-check"><input class="wc-check__control" type="checkbox" name="intermodal_catalog_relations_pdf" value="1"<?= $catalogPdf?' checked':'' ?> data-intermodal-catalog-pdf><span class="wc-check__text">Mögliche Relationen im PDF ausgeben</span></label>
            <?php /* Seitenumbruch wie je Relation (Nutzerauftrag 25.11.2026). */ ?>
            <div class="wc-form-grid w-intermodal-catalog__page-break">
                <div class="wc-field wc-form-grid__third">
                    <label for="intermodalCatalogPageBreak">Seitenumbruch im PDF</label>
                    <select class="uk-select" id="intermodalCatalogPageBreak" name="intermodal_catalog_relations_page_break">
                        <?php foreach (['none'=>'Kein Umbruch','before'=>'Vor „Mögliche Relationen“','after'=>'Nach „Mögliche Relationen“','both'=>'Vor und nach „Mögliche Relationen“'] as $code=>$label): ?><option value="<?= e($code) ?>"<?= selected($catalogPageBreak,$code) ?>><?= e($label) ?></option><?php endforeach; ?>
                    </select>
                </div>
            </div>
            <?php if ($catalogRelations): ?>
            <ul class="wc-intermodal-catalog-list">
                <?php foreach ($catalogRelations as $catalogRow): $catalogDetails=array_filter([str_replace("\n",' / ',\App\Services\IntermodalTerminalRelationCatalog::departuresText((string)$catalogRow['departures'])),trim((string)$catalogRow['transit_time'])]); ?>
                <li><strong><?= e(\App\Services\IntermodalTerminalRelationCatalog::label((string)$catalogRow['from'],(string)$catalogRow['to'],(bool)$catalogRow['vice_versa'])) ?></strong><?= $catalogRow['vice_versa'] ? ' vice versa' : '' ?><?php if ($catalogDetails): ?> <span class="w-muted">· <?= e(implode(' · ',$catalogDetails)) ?></span><?php endif; ?></li>
                <?php endforeach; ?>
            </ul>
            <?php else: ?>
            <p class="w-muted">Im Katalog sind keine aktiven Relationen gepflegt.</p>
            <?php endif; ?>
            <p class="wc-field__help"><?= $catalogSavedAt!=='' ? e('Im Angebot übernommen am '.date('d.m.Y H:i',strtotime($catalogSavedAt) ?: time()).'; beim nächsten Speichern wird der oben angezeigte aktuelle Stand übernommen.') : 'Wird beim Speichern des Bausteins übernommen.' ?></p>
        </div>
    </section>
    <?= \App\Services\SpotPriceRequestRenderer::formScript('intermodalFtlType') ?>
    <script src="/assets/admin/intermodal-relations.js?v=<?= e($assetVersion('intermodal-relations.js')) ?>"></script>
</div>
