<?php $loadingAi = \App\Services\OfferLoadingImportAiService::availability(); $loadingAiTenantClosed = !\App\Http\TenantAreaBoundary::opens('/system/offers/loading-import/extract'); $loadingAiConfigured = !$loadingAiTenantClosed && $loadingAi['configured']; ?>
<template id="spotLoadingImportTemplate">
    <dialog class="w-loading-import uk-card uk-card-default uk-card-body" aria-labelledby="spotLoadingImportTitle">
        <h3 id="spotLoadingImportTitle">Lademittel importieren</h3>
        <p class="w-small">Für freie Mailtexte „Mit KI erkennen“ wählen. Die lokale Erkennung erwartet eine Position pro Zeile: Menge × Länge × Breite × Höhe in cm, Gewicht in kg. Vorhandene Positionen bleiben erhalten. Gespeichert wird mit „Baustein speichern“.</p>
        <label class="uk-display-block">Text einfügen
            <textarea class="uk-textarea" rows="6" maxlength="20000" data-import-text placeholder="1x 120 x 80 x 190 cm, 230 kg&#10;2x 120 x 80 x 125 cm, 144 kg"></textarea>
        </label>
        <div class="w-actions uk-margin-small-top">
            <button type="button" class="uk-button uk-button-default" data-import-local>Lokal erkennen</button>
            <button type="button" class="uk-button w-primary" data-import-ai<?= $loadingAiConfigured ? '' : ' disabled' ?>>Mit KI erkennen</button>
        </div>
        <p class="w-small w-muted">Die KI erhält den eingefügten Text und den Lademittelkatalog. <?= $loadingAi['use_customer_addresses'] ? 'Zusätzlich werden die Adressen des Angebotskunden zur Zuordnung von Absender und Empfänger übergeben.' : 'Kundenadressen werden nicht übergeben.' ?> Bitte Vorschläge prüfen und bei Bedarf korrigieren. Fehlende Angaben bleiben offen.</p>
        <?php if ($loadingAiTenantClosed): ?><p class="w-small w-muted"><span uk-icon="icon: lock; ratio: 0.8"></span> Lademittelerkennung mit KI: Im aktuellen Mandanten noch nicht freigegeben.</p><?php elseif (!$loadingAiConfigured): ?><p class="w-small w-muted">Die Lademittelerkennung ist deaktiviert oder OpenAI ist noch nicht eingerichtet. Die Administration kann sie unter KI-Einstellungen aktivieren.</p><?php endif; ?>
        <div class="uk-grid-small uk-margin-small-top" uk-grid>
            <label class="uk-width-1-2@s">Gewicht im Text (lokale Erkennung)
                <select class="uk-select" data-import-weight><option value="position">Gesamtgewicht je Zeile</option><option value="unit">Gewicht je Lademittel</option></select>
            </label>
            <label class="uk-width-1-2@s">Lademittel für die lokale Erkennung
                <select class="uk-select" data-import-unit></select>
            </label>
        </div>
        <p class="w-small w-muted">Ohne Auswahl bleibt die Lademittelart offen und kann je Position ergänzt werden.</p>
        <p class="uk-alert-warning" data-import-weight-notice hidden>Die Relation verwendet derzeit ein Gesamtgewicht. Bei der Übernahme wird auf „Gewicht je Position“ umgestellt; die bisherigen Positionsgewichte bleiben erhalten.</p>
        <div data-import-feedback role="status" aria-live="polite" class="uk-margin-small-top"></div>
        <div data-import-addresses></div>
        <div class="uk-overflow-auto" data-import-preview></div>
        <div class="w-actions uk-margin-top">
            <button type="button" class="uk-button uk-button-default" data-import-cancel>Abbrechen</button>
            <button type="button" class="uk-button w-primary" data-import-apply disabled>Positionen übernehmen</button>
        </div>
    </dialog>
</template>
