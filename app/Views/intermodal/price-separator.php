<?php declare(strict_types=1);
/* Zwischenzeile der PDF-Tabelle (Nutzerauftrag 26.11.2026): Linie wie unter dem Tabellenkopf; nur bei Ausgabe „Tabelle“ sichtbar. */
?>
<div class="w-intermodal-price-separator" data-intermodal-separator data-intermodal-table-only>
    <input type="hidden" name="<?= e($base.'[prices]['.$row.'][separator]') ?>" value="1">
    <span class="w-intermodal-price-separator__label">Zwischenzeile (Linie im PDF)</span>
    <button type="button" class="uk-button uk-button-default uk-button-small" data-intermodal-remove-row aria-label="Zwischenzeile entfernen">Entfernen</button>
</div>
