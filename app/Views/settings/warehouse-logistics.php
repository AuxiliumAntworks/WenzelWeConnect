<?php page_start('Lagerlogistik'); ?>
<div class="w-actionbar"><div><h1 class="w-page-title">Lagerlogistik</h1><p class="w-card-subtitle">Auswahlwerte für den Lagerlogistik-Baustein zentral verwalten.</p></div></div>
<?php if(isset($_GET['saved'])): ?><div class="uk-alert-success" uk-alert>Lagerlogistik-Auswahlwerte wurden aktualisiert.</div><?php endif; ?>
<form method="post" class="w-form-panel"><?= csrf_field() ?><div class="uk-grid-small" uk-grid>
<div class="uk-width-1-2@m"><label>Lagerstandorte und Auftragsmail</label><textarea class="uk-textarea" data-editorjs="off" rows="8" name="locations" spellcheck="false"><?= e($locationsText) ?></textarea><div class="w-small w-muted">Format: <code>Standort | auftrag@domain.at | Anzeigename optional</code>.</div></div>
<div class="uk-width-1-2@m"><label>Inkludierte Services</label><textarea class="uk-textarea" data-editorjs="off" rows="10" name="services"><?= e(implode("\n",$services)) ?></textarea><div class="w-small w-muted">Ein Service pro Zeile.</div></div>
<div class="uk-width-1-1"><hr><h3 class="w-section-title">Dropdowns im Lagermodul</h3></div>
<div class="uk-width-1-1"><label>Modularten</label><textarea class="uk-textarea" data-editorjs="off" rows="9" name="module_types_text" spellcheck="false"><?= e($moduleTypesText) ?></textarea><div class="w-small w-muted">Format: <code>code | Bezeichnung | Hinweis</code>.</div></div>
<div class="uk-width-1-1"><label>Einheiten / Berechnung</label><textarea class="uk-textarea" data-editorjs="off" rows="14" name="unit_options_text" spellcheck="false"><?= e($unitOptionsText) ?></textarea><div class="w-small w-muted">Format: <code>modul_code | einheit_code | Bezeichnung</code>.</div></div>
<div class="uk-width-1-1"><label>Art der Lagerung</label><textarea class="uk-textarea" data-editorjs="off" rows="5" name="storage_types_text" spellcheck="false"><?= e($storageTypesText) ?></textarea><div class="w-small w-muted">Format: <code>Wert | Bezeichnung</code>.</div></div>
</div><button class="uk-button w-primary uk-margin-top"><span uk-icon="check"></span> Einstellungen speichern</button></form>
<?php page_end(); ?>
