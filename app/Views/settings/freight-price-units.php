<?php
page_back_action('/system/settings/offers','Zurück zu den Einstellungen');
page_start('Preiseinheiten','Globale Bezeichnungen für die Preise der Angebotsmatrizen.');
alert_saved();
?>
<?php if ($error !== ''): ?><div class="uk-alert-danger" role="alert"><?= e($error) ?></div><?php endif ?>
<form method="post" action="/system/settings/freight-price-units" data-price-units-form novalidate>
<?= csrf_field() ?>
<input type="hidden" name="revision" value="<?= e($revision) ?>">
<section class="wc-section uk-margin-bottom">
<div class="wc-section__header"><div class="wc-section__heading"><h2 class="wc-section__title">Preiseinheiten</h2></div></div>
<div class="wc-section__body">
<?php
uasort($values, static fn($a,$b): int => (int)($a['order'] ?? 0) <=> (int)($b['order'] ?? 0));
foreach ($values as $code=>$row):
    if (!is_string($code) || !preg_match('/^[a-z][a-z0-9_]{0,60}$/D',$code) || !is_array($row)) continue;
    $label = is_string($row['label'] ?? null) ? $row['label'] : '';
    $order = is_scalar($row['order'] ?? null) ? (string)$row['order'] : '';
    $missing = trim($label) === '';
    $orderInvalid = filter_var($order,FILTER_VALIDATE_INT) === false || (int)$order < 0 || (int)$order > 9999;
?>
<div class="wc-form-grid uk-margin-bottom">
<div class="wc-field">
<label for="unit-<?= e($code) ?>">Bezeichnung</label>
<input class="uk-input" id="unit-<?= e($code) ?>" name="units[<?= e($code) ?>][label]" value="<?= e($label) ?>" maxlength="120" required<?= $missing && $error !== '' ? ' aria-invalid="true"' : '' ?> aria-describedby="unit-error-<?= e($code) ?>">
<span id="unit-error-<?= e($code) ?>" class="uk-text-danger w-small" data-unit-error<?= $missing && $error !== '' ? '' : ' hidden' ?>>Bitte eine Bezeichnung eingeben.</span>
</div>
<div class="wc-field">
<label for="unit-order-<?= e($code) ?>">Reihenfolge</label>
<input class="uk-input" id="unit-order-<?= e($code) ?>" type="number" name="units[<?= e($code) ?>][order]" value="<?= e($order) ?>" min="0" max="9999" required<?= $orderInvalid && $error !== '' ? ' aria-invalid="true"' : '' ?> aria-describedby="unit-order-error-<?= e($code) ?>">
<span id="unit-order-error-<?= e($code) ?>" class="uk-text-danger w-small" data-unit-error<?= $orderInvalid && $error !== '' ? '' : ' hidden' ?>>Bitte eine Reihenfolge zwischen 0 und 9999 eingeben.</span>
</div>
<div class="wc-field"><label><input class="uk-checkbox" type="checkbox" name="units[<?= e($code) ?>][active]" value="1"<?= !empty($row['active']) ? ' checked' : '' ?>> Aktiv</label></div>
</div>
<?php endforeach ?>
</div></section>
<section class="wc-section">
<div class="wc-section__header"><div class="wc-section__heading"><h2 class="wc-section__title">Neue Preiseinheit</h2></div></div>
<div class="wc-section__body"><div class="wc-form-grid"><div class="wc-field">
<label for="new-price-unit">Bezeichnung</label>
<input class="uk-input" id="new-price-unit" name="new_label" value="<?= e($newLabel) ?>" maxlength="120">
</div></div></div>
</section>
<p class="w-muted">Gespeicherte Angebote behalten ihre Preiseinheit. Matrixpreise werden nicht umgerechnet.</p>
<div class="w-actions uk-margin-top"><button class="uk-button w-primary" type="submit">Speichern</button></div>
</form>
<script src="/assets/admin/freight-price-units.js?v=<?= e(substr(hash_file('sha256',dirname(__DIR__,3).'/public/assets/admin/freight-price-units.js'),0,16)) ?>" defer></script>
<?php page_end(); ?>
