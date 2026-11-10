<?php declare(strict_types=1);
page_start('Intermodal-Einstellungen','Firmensperre und enthaltene Leistungen des Intermodal-Bausteins.');alert_saved();
?>
<div class="w-actionbar uk-margin-bottom"><h2 class="w-card-title">Intermodal</h2><div class="w-actions">
<a class="uk-button uk-button-default" href="/system/settings/intermodal-terminals">Terminals verwalten</a>
</div></div>
<?php if ($error!==''): ?><div class="uk-alert-danger" role="alert"><?= e($error) ?></div><?php endif; ?>
<?php $companyLockLifted=!empty($companyLockLifted); $canManageCompanyLock=!empty($canManageCompanyLock); ?>
<section id="company-lock" class="w-form-panel uk-margin-bottom" aria-labelledby="company-lock-title">
<h2 id="company-lock-title" class="w-section-title">Intermodal-Firmensperre</h2>
<form method="post">
<?= csrf_field() ?><input type="hidden" name="action" value="company_lock"><input type="hidden" name="company_lock_expected" value="<?= $companyLockLifted ? '1' : '0' ?>">
<div class="wc-form-grid">
<div class="wc-field"><label for="company-lock-lifted">Intermodal-Leistungen bei anbietenden Firmen</label>
<select id="company-lock-lifted" name="company_lock_lifted" class="uk-select" aria-describedby="company-lock-help"<?= $canManageCompanyLock ? '' : ' disabled' ?>>
<option value="0"<?= !$companyLockLifted ? ' selected' : '' ?>>Gesperrt – nur über Intermodal-Firma</option>
<option value="1"<?= $companyLockLifted ? ' selected' : '' ?>>Sperre aufgehoben – auch über andere Firmen</option>
</select></div>
<div class="wc-field"><label for="company-lock-scope">Geltungsbereich</label><output id="company-lock-scope" class="wc-field__value">Alle Mandanten und Angebote</output></div>
</div>
<p id="company-lock-help" class="w-small uk-margin-small-top">Sperre aufgehoben: Intermodal-Bausteine dürfen auch in Angeboten von Firmen ohne Intermodal-Leistungsregel angelegt, gespeichert, als PDF erzeugt und versendet werden. Die Angebotsprüfung meldet weiterhin „Falsches Unternehmen für Intermodal“. Standardleistungen bei Intermodal-Firmen bleiben gesperrt.</p>
<?php if ($canManageCompanyLock): ?>
<button class="uk-button w-primary" type="submit">Firmensperre speichern</button>
<?php else: ?>
<p class="w-small w-muted">Nur Sysadmins in ihrer eigenen Rollenansicht können diese globale Einstellung ändern.</p>
<?php endif; ?>
</form>
</section>
<?php $includedServices=is_array($includedServices ?? null) ? $includedServices : []; $includedRow=static function(string $index,array $row): string { ob_start(); ?>
<tr data-included-row>
<td data-label="Anzahl"><input type="hidden" name="included_services[<?= e($index) ?>][id]" value="<?= (int)($row['id'] ?? 0) ?>"><input class="uk-input uk-text-right" aria-label="Anzahl (Vorbelegung)" maxlength="20" name="included_services[<?= e($index) ?>][default_quantity]" value="<?= e((string)($row['default_quantity'] ?? '')) ?>"></td>
<td data-label="Bezeichnung"><input class="uk-input" aria-label="Bezeichnung" maxlength="190" name="included_services[<?= e($index) ?>][label]" value="<?= e((string)($row['label'] ?? '')) ?>"></td>
<td data-label="Standard"><label class="wc-check"><input class="wc-check__control" type="checkbox" name="included_services[<?= e($index) ?>][is_default]" value="1"<?= !empty($row['is_default'])?' checked':'' ?>><span class="wc-check__text">neuen Relationen vorbelegen</span></label></td>
<td data-label="Aktion"><button class="uk-button uk-button-default uk-button-small" type="button" data-included-remove>Entfernen</button></td>
</tr>
<?php return (string)ob_get_clean(); }; ?>
<link rel="stylesheet" href="/assets/admin/intermodal-relations.css?v=<?= e(substr(hash_file('sha256',__DIR__.'/../../../public/assets/admin/intermodal-relations.css') ?: '',0,12)) ?>">
<section id="included-services" class="w-form-panel uk-margin-bottom" aria-labelledby="included-services-title">
<h2 id="included-services-title" class="w-section-title">Enthaltene Leistungen</h2>
<p class="w-small">Katalog für den Intermodal-Baustein, gemeinsam für alle Mandanten. Markierte Einträge werden neuen Relationen vorbelegt; in Angeboten bleiben Anzahl und Text je Relation änderbar. Spätere Änderungen wirken nicht auf gespeicherte Angebote.</p>
<?php if (empty($includedServicesReady)): ?>
<div class="uk-alert-warning" role="alert">Für den Katalog fehlt das Datenbankupdate <code>483_intermodal_included_services.sql</code>.</div>
<?php else: ?>
<form method="post" data-included-services-form>
<?= csrf_field() ?><input type="hidden" name="action" value="included_services">
<div class="wc-table-wrap"><table class="wc-table wc-table--responsive w-intermodal-table">
<thead><tr><th scope="col" class="w-intermodal-table__quantity">Anzahl</th><th scope="col">Bezeichnung</th><th scope="col" class="w-intermodal-table__check">Standard</th><th scope="col" class="w-intermodal-table__action"><span class="uk-hidden-visually">Aktion</span></th></tr></thead>
<tbody data-included-rows><?php foreach (array_values($includedServices) as $i=>$row) { echo $includedRow((string)$i,$row); } ?></tbody>
</table></div>
<template data-included-template><?= $includedRow('__ROW__',[]) ?></template>
<p class="w-small w-muted" data-included-empty<?= $includedServices ? ' hidden' : '' ?>>Noch keine Leistungen erfasst.</p>
<div class="wc-actions uk-margin-small-top"><button class="uk-button uk-button-default" type="button" data-included-add><span uk-icon="plus"></span> Leistung hinzufügen</button><button class="uk-button w-primary" type="submit">Leistungen speichern</button></div>
</form>
<?php endif; ?>
</section>
<script src="/assets/admin/intermodal-included-services.js?v=<?= e(substr(hash_file('sha256',__DIR__.'/../../../public/assets/admin/intermodal-included-services.js') ?: '',0,12)) ?>" defer></script>
<?php page_end(); ?>
