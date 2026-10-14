<?php declare(strict_types=1); ?>
<h3 class="uk-heading-divider">Unternehmensdaten unten auf dem Deckblatt</h3>
<div class="wc-form-grid">
<?php foreach (\App\Services\OfferPdfCoverCompany::LINES as $index => $key): ?>
    <div class="wc-field wc-form-grid__full">
        <label for="cover-<?= e($key) ?>-<?= $pdfId ?>">Unternehmensdaten – Zeile <?= $index + 1 ?></label>
        <input class="uk-input" type="text" maxlength="250" id="cover-<?= e($key) ?>-<?= $pdfId ?>" name="cover[<?= e($key) ?>]" value="<?= e(is_string($values[$key] ?? '') ? ($values[$key] ?? '') : '') ?>">
    </div>
<?php endforeach; ?>
<?php foreach (\App\Services\OfferPdfCoverCompany::FIELDS as $key => [$label, $default, $min, $max]): ?>
    <div class="wc-field">
        <label for="cover-<?= e($key) ?>-<?= $pdfId ?>"><?= e($label) ?></label>
        <input class="uk-input" type="number" step="0.01" min="<?= $min ?>" max="<?= $max ?>" required id="cover-<?= e($key) ?>-<?= $pdfId ?>" name="cover[<?= e($key) ?>]" value="<?= e(is_scalar($values[$key] ?? $default) ? (string)($values[$key] ?? $default) : '') ?>">
    </div>
<?php endforeach; ?>
</div>
