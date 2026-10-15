<?php declare(strict_types=1);
// Shared scale import: LVS/SVS (08.10.2026), fuel (14.10.2026). Prose editors remain unchanged.
$isFuelImport = \App\Services\OfferBlockEditorRegistry::isFuelSurcharge($block ?? []);
$scaleImportId = $isFuelImport ? 'fuel' : 'insurance';
?>
<div class="uk-width-1-1" <?= $isFuelImport ? 'data-fuel-import' : 'data-insurance-import' ?> <?= $isFuelImport ? '' : ($isSvsBlock ? 'data-svs-standard' : 'data-lvs-standard') ?><?= ($svsProhibited || $lvsProhibited) ? ' hidden' : '' ?>>
    <div class="wc-stack wc-stack--vertical">
        <div>
            <label for="<?= e($scaleImportId) ?>ScaleHeaders">Überschriften der Staffel-Tabelle</label>
            <input class="uk-input" id="<?= e($scaleImportId) ?>ScaleHeaders" name="scale_headers_text" value="<?= e(implode(' | ', $scaleHeadersForEdit)) ?>" placeholder="<?= $isFuelImport ? 'Dieselpreise von | bis | Aufschlag' : 'Versicherungssumme | Prämie SP | Prämie LP' ?>">
            <div class="w-small w-muted">Die Spaltenüberschriften gelten für diesen Angebotsbaustein und werden im PDF übernommen.</div>
        </div>
        <div class="w-actions" data-insurance-import-controls hidden>
            <button type="button" class="uk-button uk-button-default" data-insurance-paste><span uk-icon="copy" aria-hidden="true"></span> Excel-Tabelle einfügen</button>
            <label class="wc-switch"><input type="checkbox" class="wc-switch__control" data-insurance-has-headers><span>Erste Excel-Zeile enthält Überschriften</span></label>
        </div>
        <div>
            <label for="<?= e($scaleImportId) ?>ScaleRows">Staffel-Zeilen</label>
            <textarea class="uk-textarea" id="<?= e($scaleImportId) ?>ScaleRows" data-editorjs="off" rows="6" name="scale_rows_text" placeholder="<?= $isFuelImport ? '1,925 € | 1,965 € | 0%' : '€ 2.500,00 | € 2,84 | € 5,69' ?>"><?= e(\App\Services\OfferBlockTextParser::rowsToText($scaleRowsForEdit)) ?></textarea>
            <div class="w-small w-muted">Eine Zeile je Staffel. Spalten mit | trennen: <?= $isFuelImport ? 'Dieselpreis von | bis | Zuschlag. Eine Schlusszeile „je weitere …“ bleibt als Hinweis erhalten.' : 'Bezeichnung | Wert | Hinweis.' ?> Leer speichern bedeutet: keine Staffel im PDF.</div>
        </div>
        <div class="w-small" role="status" aria-live="polite" data-insurance-import-status hidden></div>
        <section class="wc-section" data-insurance-import-preview hidden aria-label="Excel-Importvorschau">
            <header class="wc-section__header"><div class="wc-section__heading"><h3 class="wc-section__title">Excel-Importvorschau</h3></div></header>
            <div class="wc-section__body wc-stack wc-stack--vertical">
                <div class="wc-table-wrap"><table class="wc-table wc-table--responsive uk-table uk-table-small uk-table-divider" data-insurance-import-table></table></div>
                <div class="w-small w-muted">Die Übernahme ersetzt die bisherigen Staffel-Zeilen und Tabellenüberschriften im Formular.</div>
                <div class="w-actions">
                    <button type="button" class="uk-button w-primary" data-insurance-import-apply>Staffel übernehmen</button>
                    <button type="button" class="uk-button uk-button-default" data-insurance-import-cancel>Abbrechen</button>
                </div>
            </div>
        </section>
    </div>
</div>
<script src="/assets/admin/offer-insurance-import.js?v=<?= e(substr(hash_file('sha256', __DIR__.'/../../../public/assets/admin/offer-insurance-import.js'), 0, 12)) ?>" defer></script>

<?php if ($isFuelImport): ?>
<script src="/assets/admin/offer-fuel-import.js?v=<?= e(substr(hash_file('sha256', __DIR__.'/../../../public/assets/admin/offer-fuel-import.js'), 0, 12)) ?>" defer></script>
<?php endif; ?>
