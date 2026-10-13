<?php
declare(strict_types=1);
?>
<div class="wc-form-grid">
    <div class="wc-field">
        <label for="matrix-import-sender">Absendeort / Standort für Zonenmodell</label>
        <input class="uk-input" id="matrix-import-sender" name="matrix_import_sender_location" value="<?= e($matrixImportSenderLocation) ?>" placeholder="z.B. STMK oder 8502 Premstätten">
        <div class="w-small w-muted">Der Absendeort ist Teil der Zonenmodell-Erkennung. Gleiche PLZ-Struktur mit anderem Absendeort wird als eigenes zentrales Zonenmodell geführt.</div>
    </div>
    <div class="wc-field">
        <label for="matrix-import-price-basis">Preisbasis der Importdaten</label>
        <select class="uk-select" id="matrix-import-price-basis" name="matrix_import_price_basis" required>
            <option value="">Bitte auswählen</option>
            <option value="FP">Palettenpreise</option>
            <option value="VP">Sendungspreise</option>
            <option value="PP">Paketpreise</option>
            <option value="GW">Gewichtsabhängige Frachtmatrix</option>
        </select>
        <div class="w-small w-muted">Gewichtsabhängige Frachtmatrix: Gesamtpreis je Sendung und Gewichtsstaffel, unverändert. Palettenpreise und Paketpreise bleiben unverändert. Paketpreise gelten je Paket und Gewichtsstaffel. Sendungspreise werden durch die jeweilige Palettenanzahl geteilt; bei Palettenstaffeln mit „bis“/„Komplett“ bleiben die Gesamtpreise unverändert. Die Vorschau zeigt die Importpreise.</div>
    </div>
</div>
