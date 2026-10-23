<?php
$newParameter = isset($newParameter) && is_array($newParameter) ? $newParameter : [];
$newValue = static fn(string $field, string $fallback = ''): string => is_string($newParameter[$field] ?? null) ? $newParameter[$field] : $fallback;
?>
<section class="wc-section uk-margin-bottom" id="service-parameter-create">
<div class="wc-section__header"><div class="wc-section__heading"><h2 class="wc-section__title">Leistungsparameter anlegen</h2></div></div>
<div class="wc-section__body">
<div class="wc-form-grid">
<div class="wc-field"><label for="new-parameter-label">Bezeichnung in der Auswahl</label><input class="uk-input" id="new-parameter-label" name="new_parameter[label]" value="<?= e($newValue('label')) ?>" maxlength="180"></div>
<div class="wc-field"><label for="new-parameter-kind">Betragsart</label><select class="uk-select" id="new-parameter-kind" name="new_parameter[kind]"><option value="eur"<?= $newValue('kind', 'eur') === 'eur' ? ' selected' : '' ?>>Eurobetrag</option><option value="percent"<?= $newValue('kind') === 'percent' ? ' selected' : '' ?>>Prozentbetrag</option></select></div>
<div class="wc-field"><label for="new-parameter-unit">Einheit / Bezugsgröße</label><input class="uk-input" id="new-parameter-unit" name="new_parameter[unit]" value="<?= e($newValue('unit')) ?>" maxlength="180" placeholder="z. B. je Palette oder vom Warenwert"></div>
<div class="wc-field"><span>Beispielausgabe</span><output class="wc-field__value" for="new-parameter-kind new-parameter-unit" data-parameter-preview aria-live="polite"><?= e(($newValue('kind') === 'percent' ? '25,00 % ' : '€ 25,00 ').$newValue('unit')) ?></output></div>
</div>
<div class="w-actions uk-margin-top"><button type="submit" name="action" value="create" class="uk-button w-primary">Leistungsparameter anlegen</button></div>
</div>
</section>
<?php $parameterAssetVersion = substr(hash_file('sha256', dirname(__DIR__, 3).'/public/assets/admin/service-parameters.js'), 0, 16); ?>
<script src="/assets/admin/service-parameters.js?v=<?= $parameterAssetVersion ?>" defer></script>
