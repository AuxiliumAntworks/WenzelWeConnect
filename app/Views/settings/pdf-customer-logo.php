<?php
/** Included in the existing Design & PDF form and its selected design profile. */
?>
<h3 class="wc-card__title">Kundenlogo</h3>
<p class="w-small w-muted">Maximale Größe des Kundenlogos auf dem Angebotsdeckblatt. Das Seitenverhältnis bleibt erhalten; das Logo wird vollständig dargestellt.</p>
<div class="wc-form-grid">
    <?php foreach ([
        ['pdf_customer_logo_max_width_mm', 'Maximale Breite (mm)', '60', '100'],
        ['pdf_customer_logo_max_height_mm', 'Maximale Höhe (mm)', '18', '60'],
    ] as [$key, $label, $fallback, $maximum]): ?>
        <div class="wc-field">
            <label class="wc-field__label" for="design-parameter-<?= e($key) ?>"><?= e($label) ?></label>
            <div><input class="wc-input" id="design-parameter-<?= e($key) ?>" name="<?= e($key) ?>" type="text" inputmode="decimal" value="<?= e($offerValue($key, $fallback)) ?>"></div>
            <div data-design-source-container><small class="wc-field__help">1 bis <?= e($maximum) ?> mm; Komma und Punkt sind zulässig.</small></div>
        </div>
    <?php endforeach; ?>
</div>
