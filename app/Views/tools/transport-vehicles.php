<?php
$value = static fn(string $key): string => is_scalar($form[$key] ?? null) ? (string)$form[$key] : '';
\page_start('Transportverwaltung', 'Trailer und Anhänger für die Ladeplanung verwalten.');
?>
<link rel="stylesheet" href="/assets/admin/trailer-loading.css?v=4">
<div class="tl-tool">
<div class="w-actionbar"><h2 class="w-card-title">Fahrzeuge &amp; Laderäume</h2><a class="uk-button uk-button-default" href="/system/tools/trailer-loading">Zur Trailerauslastung</a></div>
<?php if ($error !== ''): ?><div class="uk-alert-danger" role="alert"><?= e($error) ?></div><?php endif; ?>
<?php if (($_GET['saved'] ?? '') === '1' && $error === ''): ?><div class="uk-alert-success" role="status">Fahrzeug gespeichert.</div><?php endif; ?>
<?php if (!$unavailable): ?>
<section class="uk-card uk-card-default uk-card-body w-card uk-margin-bottom">
<h3>Standard-Trailer für Komplettladung</h3>
<p>Vorbelegung für neue Relationen und weitere Frachtpositionen im Teil- und Komplettladung-Angebotsbaustein. Bereits gespeicherte Trailer bleiben erhalten.</p>
<?php if (($_GET['default_saved'] ?? '') === '1' && $error === ''): ?><div class="uk-alert-success" role="status">Standard-Trailer gespeichert.</div><?php endif; ?>
<form method="post" action="/system/tools/transport-vehicles">
<?= \csrf_field() ?><input type="hidden" name="action" value="save_default_trailer">
<label>Standard-Trailer<select class="uk-select" name="default_trailer_id">
<option value="0">Keine Auswahl – Standard-Planentrailer</option>
<?php foreach ($rows as $vehicle): if (!(int)$vehicle['is_active'] || $vehicle['vehicle_type'] !== 'trailer') { continue; } ?>
<option value="<?= (int)$vehicle['id'] ?>"<?= (int)($defaultTrailerId ?? 0) === (int)$vehicle['id'] ? ' selected' : '' ?>><?= e((string)$vehicle['name']) ?></option>
<?php endforeach; ?>
</select></label>
<div class="tl-actions"><button class="uk-button uk-button-primary" type="submit">Standard-Trailer speichern</button></div>
</form></section>
<section class="uk-card uk-card-default uk-card-body w-card">
<h3><?= (int)$value('id') > 0 ? 'Fahrzeug bearbeiten' : 'Fahrzeug anlegen' ?></h3>
<form method="post" action="/system/tools/transport-vehicles">
<?= \csrf_field() ?><input type="hidden" name="id" value="<?= e($value('id')) ?>">
<div class="tl-grid"><label>Bezeichnung<input class="uk-input" name="name" maxlength="150" required value="<?= e($value('name')) ?>" placeholder="z. B. Curtainsider 01"></label>
<label>Fahrzeugart<select class="uk-select" name="vehicle_type"><option value="trailer" <?= $value('vehicle_type') === 'trailer' ? 'selected' : '' ?>>Trailer</option><option value="anhanger" <?= $value('vehicle_type') === 'anhanger' ? 'selected' : '' ?>>Anhänger</option></select></label></div>
<?php $vehicleFields = $form; $vehiclePrefix = ''; require __DIR__.'/transport-fields.php'; ?>
<label>Hinweise<textarea data-editorjs="off" class="uk-textarea" name="notes" maxlength="2000" rows="2" placeholder="z. B. Einschränkungen durch Rungen oder Hebebühne"><?= e($value('notes')) ?></textarea></label>
<label class="tl-check"><input class="uk-checkbox" type="checkbox" name="is_active" value="1" <?= $value('is_active') === '1' ? 'checked' : '' ?>> Aktiv – im Rechner auswählbar</label>
<div class="tl-actions"><button class="uk-button uk-button-primary">Fahrzeug speichern</button><a class="uk-button uk-button-default" href="/system/tools/transport-vehicles">Neues Fahrzeug</a></div>
</form></section>
<section class="uk-card uk-card-default uk-card-body w-card uk-margin-top"><h3>Gespeicherte Fahrzeuge</h3>
<?php if (!$rows): ?><p>Noch keine Fahrzeuge angelegt. Die gespeicherten Maße stehen anschließend im Rechner zur Verfügung.</p><?php else: ?>
<div class="uk-overflow-auto"><table class="uk-table uk-table-divider uk-table-small"><thead><tr><th>Fahrzeug</th><th>Innenmaß L × B × H (cm)</th><th>Nutzlast (kg)</th><th>Öffnung B × H (cm)</th><th>Status</th><th>Aktion</th></tr></thead><tbody>
<?php foreach ($rows as $row): ?><tr><td><strong><?= e((string)$row['name']) ?></strong><br><?= $row['vehicle_type'] === 'trailer' ? 'Trailer' : 'Anhänger' ?></td><td><?= e($row['length_cm'].' × '.$row['width_cm'].' × '.$row['height_cm']) ?></td><td><?= e((string)$row['payload_kg']) ?></td><td>Heck: <?= e($row['rear_width_cm'].' × '.$row['rear_height_cm']) ?><br>Seite: <?= e($row['side_width_cm'].' × '.$row['side_height_cm']) ?></td><td><?= $row['is_active'] ? 'Aktiv' : 'Inaktiv' ?></td><td><a href="/system/tools/transport-vehicles?edit=<?= (int)$row['id'] ?>">Bearbeiten</a></td></tr><?php endforeach; ?>
</tbody></table></div><?php endif; ?></section>
<?php endif; ?></div><?php \page_end(); ?>
