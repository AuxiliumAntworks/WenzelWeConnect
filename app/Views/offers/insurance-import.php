<?php declare(strict_types=1);
// User-approved plain table input (08.10.2026); prose editors remain unchanged.
?>
<div class="uk-width-1-1" data-insurance-import <?= $isSvsBlock ? 'data-svs-standard' : 'data-lvs-standard' ?><?= ($svsProhibited || $lvsProhibited) ? ' hidden' : '' ?>>
    <div class="wc-stack wc-stack--vertical">
        <div>
            <label for="insuranceScaleHeaders">Überschriften der Staffel-Tabelle</label>
            <input class="uk-input" id="insuranceScaleHeaders" name="scale_headers_text" value="<?= e(implode(' | ', $scaleHeadersForEdit)) ?>" placeholder="Versicherungssumme | Prämie SP | Prämie LP">
            <div class="w-small w-muted">Die Spaltenüberschriften gelten für diesen Angebotsbaustein und werden im PDF übernommen.</div>
        </div>
        <div class="w-actions" data-insurance-import-controls hidden>
            <button type="button" class="uk-button uk-button-default" data-insurance-paste><span uk-icon="copy" aria-hidden="true"></span> Excel-Tabelle einfügen</button>
            <label class="wc-switch"><input type="checkbox" class="wc-switch__control" data-insurance-has-headers><span>Erste Excel-Zeile enthält Überschriften</span></label>
        </div>
        <div>
            <label for="insuranceScaleRows">Staffel-Zeilen</label>
            <textarea class="uk-textarea" id="insuranceScaleRows" data-editorjs="off" rows="6" name="scale_rows_text" placeholder="€ 2.500,00 | € 2,84 | € 5,69"><?= e(\App\Services\OfferBlockTextParser::rowsToText($scaleRowsForEdit)) ?></textarea>
            <div class="w-small w-muted">Eine Zeile je Staffel. Spalten mit | trennen: Bezeichnung | Wert | Hinweis. Leer speichern bedeutet: keine Staffel im PDF.</div>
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
