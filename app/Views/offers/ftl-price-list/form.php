<?php declare(strict_types=1);
$ftlList = $blockData['ftl_price_list'] ?? ['loading_place'=>'', 'source'=>'', 'rows'=>[]];
$ftlCountries = \App\Services\FtlPriceListService::countries($countryOptions);
$ftlAsset = '/assets/admin/ftl-price-list.js';
$ftlVersion = substr(hash_file('sha256', dirname(__DIR__, 4).'/public'.$ftlAsset), 0, 16);
?>
<div class="uk-width-1-1" data-ftl-price-list data-countries="<?= e(json_encode($ftlCountries, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)) ?>">
    <section class="wc-section">
        <header class="wc-section__header"><div class="wc-section__heading"><h3 class="wc-section__title">Komplettladung-Preisliste</h3></div></header>
        <div class="wc-section__body">
            <input type="hidden" name="ftl_price_list_present" value="1">
            <input type="hidden" name="ftl_price_revision" value="<?= e($ftlPriceListRevision ?? \App\Services\FtlPriceListWriteService::revision($block)) ?>">
            <?php if (!empty($ftlPriceListError)): ?><div class="uk-alert-danger" role="alert"><?= e($ftlPriceListError) ?></div><?php endif; ?>
            <div class="wc-form-grid">
                <div class="wc-field"><label for="ftlLoadingPlace">Gemeinsamer Ladeort</label><input class="uk-input" id="ftlLoadingPlace" name="ftl_loading_place" maxlength="500" value="<?= e($ftlList['loading_place']) ?>"><div class="w-small w-muted">Gilt für alle Entladestellen dieser Preisliste.</div></div>
                <div class="wc-field"><label>Preisbasis</label><div class="wc-field__value">Verkaufspreis je Komplettladung · EUR</div><div class="w-small w-muted">Alternative Entladestellen, ohne Gesamtsumme.</div></div>
                <div class="wc-field wc-form-grid__full">
                    <label for="ftlPriceSource">Preisliste aus Excel</label>
                    <textarea class="uk-textarea" id="ftlPriceSource" name="ftl_price_source" data-editorjs="on" data-editor-preserve-lines="1" <?= \App\Services\EditorVariableCatalogService::attributes('offer-text') ?> rows="8" placeholder="SERBIEN&#10;Novi Sad | 1650 EUR&#10;Beograd | 1750 EUR"><?= e($ftlList['source']) ?></textarea>
                    <div class="w-small w-muted">Excel-Zellen kopieren und im Editor einfügen. Möglich sind Länderüberschriften mit Entladeort und Preis wie in der Liste oder drei Spalten: Land, Entladeort, Preis. Im Editor trennt | die Spalten. Maximal 500 Entladestellen. Für die Preisprüfung müssen Länder, Orte und Beträge konkret angegeben sein; Variablen vorher durch Werte ersetzen.</div>
                </div>
            </div>
            <div class="w-actions uk-margin-top"><button type="button" class="uk-button uk-button-default" data-ftl-preview>Importvorschau aktualisieren</button></div>
            <div class="uk-margin-small-top" role="status" aria-live="polite" data-ftl-feedback>Die Vorschau wird aus dem Editorinhalt berechnet. Gespeichert wird mit den vorhandenen Bausteinaktionen.</div>
            <div data-ftl-preview-output></div>
        </div>
    </section>
</div>
<script src="<?= e($ftlAsset.'?v='.$ftlVersion) ?>"></script>
