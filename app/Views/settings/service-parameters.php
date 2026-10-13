<?php
use App\Services\OfferServiceParameterTexts;
page_back_action('/system/settings/services', 'Zurück zu den Leistungen');
page_start('Leistungsparameter', 'Globale Auswahl- und Ausgabetexte für Zusatzleistungen.');
alert_saved();
?>
<?php if ($error !== ''): ?><div class="uk-alert-danger" role="alert"><?= e($error) ?></div><?php endif ?>
<form method="post" action="/system/settings/service-parameters">
<?= csrf_field() ?>
<input type="hidden" name="revision" value="<?= e($revision) ?>">
<p class="w-muted">Neue Leistungsübernahmen verwenden diese Texte. Bereits gespeicherte Angebotsleistungen behalten ihren Textstand. Preise, Prozentwerte und Mindestbeträge bleiben unverändert.</p>
<?php foreach ($defaults as $mode=>$default): ?>
<section class="wc-section uk-margin-bottom">
<div class="wc-section__header"><div class="wc-section__heading"><h2 class="wc-section__title"><?= e($default['label']) ?></h2></div></div>
<div class="wc-section__body"><div class="wc-form-grid">
<?php foreach (['label'=>'Bezeichnung in der Auswahl','text'=>'Ausgabetext'] as $field=>$label):
$value = $values[$mode][$field] ?? ''; $value = is_string($value) ? $value : ''; ?>
<div class="wc-field"><label for="parameter-<?= e($mode.'-'.$field) ?>"><?= e($label) ?></label>
<input class="uk-input" id="parameter-<?= e($mode.'-'.$field) ?>" name="parameters[<?= e($mode) ?>][<?= e($field) ?>]" value="<?= e($value) ?>" maxlength="240" required>
<?php if ($field === 'text'): ?><div class="w-small w-muted"><?= $mode === 'on_request' ? 'Ohne Betrag.' : 'Betrag: {betrag} · Beispiel: '.e(str_replace('{betrag}', '25,00', $value)) ?></div><?php endif ?>
</div>
<?php endforeach ?>
</div></div>
</section>
<?php endforeach ?>
<div class="w-actions uk-margin-top"><button type="submit" class="uk-button w-primary">Speichern</button></div>
</form>
<?php page_end(); ?>
