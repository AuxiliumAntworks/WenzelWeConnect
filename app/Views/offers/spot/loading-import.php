<template id="spotLoadingImportTemplate">
    <dialog class="w-loading-import uk-card uk-card-default uk-card-body" aria-labelledby="spotLoadingImportTitle">
        <h3 id="spotLoadingImportTitle">Lademittel importieren</h3>
        <p class="w-small">Eine Position pro Zeile: Menge × Länge × Breite × Höhe in cm, Gewicht in kg. Vorhandene Positionen bleiben erhalten. Gespeichert wird mit „Baustein speichern“.</p>
        <label class="uk-display-block">Text einfügen
            <textarea class="uk-textarea" rows="6" data-import-text placeholder="1x 120 x 80 x 190 cm, 230 kg&#10;2x 120 x 80 x 125 cm, 144 kg"></textarea>
        </label>
        <div class="uk-grid-small uk-margin-small-top" uk-grid>
            <label class="uk-width-1-2@s">Gewicht im Text
                <select class="uk-select" data-import-weight><option value="position">Gesamtgewicht je Zeile</option><option value="unit">Gewicht je Lademittel</option></select>
            </label>
            <label class="uk-width-1-2@s">Lademittel für die importierten Zeilen
                <select class="uk-select" data-import-unit></select>
            </label>
        </div>
        <p class="w-small w-muted">Ohne Auswahl bleibt die Lademittelart offen und kann je Position ergänzt werden.</p>
        <p class="uk-alert-warning" data-import-weight-notice hidden>Die Relation verwendet derzeit ein Gesamtgewicht. Bei der Übernahme wird auf „Gewicht je Position“ umgestellt; die bisherigen Positionsgewichte bleiben erhalten.</p>
        <div data-import-feedback role="status" aria-live="polite" class="uk-margin-small-top"></div>
        <div class="uk-overflow-auto" data-import-preview></div>
        <div class="w-actions uk-margin-top">
            <button type="button" class="uk-button uk-button-default" data-import-cancel>Abbrechen</button>
            <button type="button" class="uk-button w-primary" data-import-apply disabled>Positionen übernehmen</button>
        </div>
    </dialog>
</template>
