<?php
use App\Services\OfferServiceParameterTexts;
page_back_action('/system/settings/services', 'Zurück zu den Leistungen');
page_start('Leistungsparameter', 'Globale Auswahl- und Ausgabetexte für Zusatzleistungen.');
alert_saved();
?>
<?php if ($error !== ''): ?><div class="uk-alert-danger" role="alert"><?= e($error) ?></div><?php endif ?>
<form method="post" action="/system/settings/service-parameters" data-service-parameter-create>
<?= csrf_field() ?>
<?php // Keep Enter in existing text fields bound to the original save action. ?>
<button type="submit" name="action" value="save" hidden tabindex="-1" aria-hidden="true"></button>
<input type="hidden" name="revision" value="<?= e($revision) ?>">
<?php require __DIR__.'/service-parameter-create.php'; ?>
<p class="w-muted">Neue Leistungsübernahmen verwenden diese Texte. Bereits gespeicherte Angebotsleistungen behalten ihren Textstand. Preise, Prozentwerte und Mindestbeträge bleiben unverändert.</p>
<?php
$sections = $defaults;
foreach ($values as $key=>$row) {
    if (\App\Services\OfferServiceCustomParameter::kind((string)$key) !== null) $sections[$key] = ['label'=>is_string($row['label'] ?? null) ? $row['label'] : 'Eigener Leistungsparameter'];
}
foreach ($sections as $mode=>$default):
$customKind = \App\Services\OfferServiceCustomParameter::kind((string)$mode);
?>
<section class="wc-section uk-margin-bottom">
<div class="wc-section__header"><div class="wc-section__heading"><h2 class="wc-section__title"><?= e($default['label']) ?></h2></div></div>
<div class="wc-section__body"><div class="wc-form-grid">
<?php foreach (($customKind !== null ? ['label'=>'Bezeichnung in der Auswahl','unit'=>'Einheit / Bezugsgröße'] : ['label'=>'Bezeichnung in der Auswahl','text'=>'Ausgabetext']) as $field=>$label):
$value = $values[$mode][$field] ?? ''; $value = is_string($value) ? $value : ''; ?>
<div class="wc-field"><label for="parameter-<?= e($mode.'-'.$field) ?>"><?= e($label) ?></label>
<input class="uk-input" id="parameter-<?= e($mode.'-'.$field) ?>" name="parameters[<?= e($mode) ?>][<?= e($field) ?>]" value="<?= e($value) ?>" maxlength="<?= $customKind !== null ? 180 : 240 ?>" required>
<?php if ($field === 'unit'): ?><div class="w-small w-muted"><?= e(($customKind === 'eur' ? 'Eurobetrag · € 25,00 ' : 'Prozentbetrag · 25,00 % ').$value) ?></div><?php endif ?>
<?php if ($field === 'text'): ?><div class="w-small w-muted"><?= $mode === 'on_request' ? 'Ohne Betrag.' : 'Betrag: {betrag} · Beispiel: '.e(str_replace('{betrag}', '25,00', $value)) ?></div><?php endif ?>
</div>
<?php endforeach ?>
</div></div>
</section>
<?php endforeach ?>
<div class="w-actions uk-margin-top"><button type="submit" name="action" value="save" class="uk-button w-primary">Speichern</button></div>
</form>
<?php page_end(); ?>
