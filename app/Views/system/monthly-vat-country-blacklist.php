<?php /** @var array $vatCountryPolicy */ ?>
<section class="w-form-section" data-vat-country-blacklist>
    <h3 class="w-section-title">Länder-Blacklist</h3>
    <p class="w-muted">Markierte Länder werden bei manuellen und automatischen Monatsprüfungen übersprungen. Maßgeblich ist das Länderkennzeichen der UID, ersatzweise das hinterlegte Unternehmensland. Die Zahl beim Land zeigt die Unternehmen mit UID und berücksichtigt die gespeicherte Einstellung „Nur aktive Unternehmen prüfen“.</p>
    <input type="hidden" name="vat_country_blacklist_present" value="1">
    <div class="w-actions uk-margin-small-bottom">
        <button type="button" class="uk-button uk-button-default uk-button-small" data-vat-select="non-eu">Nicht-EU-Länder auswählen</button>
        <button type="button" class="uk-button uk-button-default uk-button-small" data-vat-select="clear">Auswahl aufheben</button>
        <span class="w-small w-muted" data-vat-country-count aria-live="polite"><?= count($vatCountryPolicy['excluded']) ?> Länder ausgeschlossen</span>
    </div>
    <div class="w-small w-muted uk-margin-small-bottom">„Nicht-EU-Länder“ umfasst auch Großbritannien (GB) und Nordirland (XI). Einzelne Länder können anschließend wieder freigegeben werden. Änderungen werden mit „Speichern“ wirksam; bereits gespeicherte Prüfergebnisse bleiben erhalten.</div>
    <details>
        <summary class="uk-margin-small-bottom">Länder auswählen</summary>
        <div class="uk-grid-small uk-child-width-1-1 uk-child-width-1-2@s uk-child-width-1-3@m" uk-grid>
            <?php foreach ($vatCountryPolicy['options'] as $code => $label): ?>
                <label><input type="checkbox" class="uk-checkbox" name="vat_excluded_countries[]" value="<?= e($code) ?>" data-vat-eu="<?= in_array($code, $vatCountryPolicy['eu'], true) ? '1' : '0' ?>" <?= in_array($code, $vatCountryPolicy['excluded'], true) ? 'checked' : '' ?>> <?= e($label) ?> <span class="w-muted">· <?= (int)($vatCountryPolicy['counts'][$code] ?? 0) ?></span></label>
            <?php endforeach; ?>
        </div>
    </details>
</section>
<script src="/assets/admin/monthly-vat-country-blacklist.js?v=1" defer></script>
